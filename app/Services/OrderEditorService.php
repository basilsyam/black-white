<?php

namespace App\Services;

use App\Events\OrderWorkflowUpdated;
use App\Models\CouponReservation;
use App\Models\Order;
use App\Models\OrderInvoiceVersion;
use App\Models\OrderItem;
use App\Models\OrderNote;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\WholesaleSetting;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OrderEditorService
{
    public function __construct(
        private PricingService $pricing,
        private CouponService $coupons,
        private InventoryService $inventory,
        private OrderWorkflowService $workflow,
        private FinancialService $financials,
        private PromotionalOfferEngine $promotionalOffers,
        private TelegramOrderNotificationService $telegram,
    ) {}

    /**
     * Search active published products & variants for the order's audience (retail vs wholesale).
     *
     * @return array{items: array<int, array<string, mixed>>, has_more: bool, page: int}
     */
    public function searchProducts(Order $order, string $query, int $page = 1, int $perPage = 10): array
    {
        $audience = $order->customer_audience === 'wholesale' ? 'wholesale' : 'retail';
        $merchantUser = $audience === 'wholesale' && $order->wholesale_account_id
            ? User::find($order->wholesale_account_id)
            : null;
        if ($audience === 'wholesale' && ($merchantUser === null || $this->pricing->resolveAudience($merchantUser) !== 'wholesale')) {
            $audience = 'retail';
            $merchantUser = null;
        }

        $q = trim($query);
        $locale = in_array($order->language, ['ar', 'en', 'he'], true) ? $order->language : 'ar';

        $productsQuery = Product::query()
            ->with([
                'brand',
                'variants' => fn ($v) => $v->where('is_active', true)->orderBy('id'),
                'variants.offerAllocations.offer',
            ])
            ->where('publication_status', 'published')
            ->where(fn ($sub) => $sub->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->where('is_coming_soon', false)
            ->whereHas('variants', fn ($v) => $v->where('is_active', true));

        if ($q !== '') {
            $productsQuery->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereLike('internal_code', "%{$q}%")
                    ->orWhereHas('variants', fn ($vq) => $vq->where('is_active', true)->whereLike('sku', "%{$q}%"))
                    ->orWhereHas('brand', fn ($bq) => $bq->whereLike('name_ar', "%{$q}%")
                        ->orWhereLike('name_en', "%{$q}%")
                        ->orWhereLike('name_he', "%{$q}%"));
            });
        }

        $paginator = $productsQuery->orderBy('id')->paginate($perPage, ['*'], 'page', max(1, $page));
        $items = [];

        foreach ($paginator->items() as $product) {
            $variantList = [];
            foreach ($product->variants as $variant) {
                if ($audience === 'wholesale' && ($variant->wholesale_price_agorot === null || $variant->wholesale_price_agorot <= 0)) {
                    continue;
                }
                $quoted = $this->pricing->quoteLine($variant, $merchantUser, 1);
                $variantList[] = [
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'label' => $variant->localized('label', $locale),
                    'stock_quantity' => (int) $variant->stock_quantity,
                    'original_unit_price_agorot' => (int) $quoted['original_unit_price_agorot'],
                    'unit_price_agorot' => (int) $quoted['final_unit_price_agorot'],
                    'unit_price_formatted' => Money::fromAgorot((int) $quoted['final_unit_price_agorot']),
                    'has_offer' => $quoted['applied_offer_id'] !== null,
                ];
            }

            if ($variantList === []) {
                continue;
            }

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->localized('name', $locale),
                'brand' => $product->brand?->localized('name', $locale),
                'product_type' => $product->product_type,
                'variants' => $variantList,
            ];
        }

        return [
            'items' => $items,
            'has_more' => $paginator->hasMorePages(),
            'page' => $paginator->currentPage(),
        ];
    }

    /**
     * Compute a server-authoritative Before & After comparison without persisting any changes.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function preview(User $actor, Order $order, array $payload): array
    {
        Gate::forUser($actor)->authorize('orders.view');

        try {
            DB::transaction(function () use ($actor, $order, $payload): never {
                $result = $this->executeEdit($actor, $order, $payload, true);
                throw new OrderEditPreviewRollback($result);
            }, 1);
        } catch (OrderEditPreviewRollback $rollback) {
            return $rollback->preview;
        }

        throw new RuntimeException('Preview transaction did not return expected preview payload.');
    }

    /**
     * Apply and persist an advanced order/invoice edit transactionally.
     *
     * @param  array<string, mixed>  $payload
     * @return array{order: Order, invoice_version: OrderInvoiceVersion, preview: array<string, mixed>}
     */
    public function apply(User $actor, Order $order, array $payload): array
    {
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('order.editor.reason_required')]);
        }

        return DB::transaction(fn () => $this->executeEdit($actor, $order, $payload, false), 3);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function executeEdit(User $actor, Order $order, array $payload, bool $isPreview): array
    {
        /** @var Order $locked */
        $locked = Order::whereKey($order->id)
            ->with(['items', 'deliveryRegion', 'couponReservations', 'promotionalOfferReservations'])
            ->lockForUpdate()
            ->firstOrFail();

        $idempotencyKey = isset($payload['idempotency_key']) ? trim((string) $payload['idempotency_key']) : null;
        if (! $isPreview && $idempotencyKey !== null && $idempotencyKey !== '') {
            $existingVersion = OrderInvoiceVersion::query()
                ->where('order_id', $locked->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existingVersion !== null) {
                return [
                    'order' => $locked->fresh(['items', 'deliveryRegion', 'histories.actor', 'invoiceVersions.actor', 'notes.author']),
                    'invoice_version' => $existingVersion,
                    'preview' => [
                        'before' => $existingVersion->before_snapshot,
                        'after' => $existingVersion->after_snapshot,
                        'financial_diff_agorot' => $existingVersion->financial_diff_agorot,
                        'inventory_changes' => $existingVersion->inventory_changes ?? [],
                        'offer_gift_changes' => $existingVersion->offer_gift_changes ?? [],
                    ],
                ];
            }
        }

        if (isset($payload['version']) && (int) $locked->version !== (int) $payload['version']) {
            throw new ConflictHttpException(__('order.editor.concurrent_conflict'));
        }

        $semantics = $this->workflow->semanticsFor($locked->status);
        if (in_array($semantics, ['canceled', 'no_agreement'], true)) {
            throw ValidationException::withMessages(['status' => __('order.workflow.cannot_edit_canceled')]);
        }

        $isPostFulfillment = $semantics === 'delivered';
        $isConfirmedOrDelivered = in_array($semantics, ['confirmed', 'delivered'], true);

        if ($isPostFulfillment) {
            Gate::forUser($actor)->authorize('orders.edit_after_fulfillment');
        }

        $linesInput = $payload['lines'] ?? [];
        if ($linesInput === []) {
            throw ValidationException::withMessages(['lines' => __('order.workflow.at_least_one_line')]);
        }

        $requestedIds = array_map(fn (array $line) => (int) $line['variant_id'], $linesInput);
        if (count($requestedIds) !== count(array_unique($requestedIds))) {
            throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
        }

        $beforeSnapshot = $this->captureSnapshot($locked);
        $previousStatus = $locked->status;

        $allOrderItems = $locked->items()->orderBy('id')->lockForUpdate()->get();
        $existingStandard = $allOrderItems->where('line_type', 'standard')->keyBy('variant_id');
        $existingGifts = $allOrderItems->where('line_type', 'gift')->values();

        // Check authorization for structural line edits
        $lineStructureChanged = $this->didLineStructureChange($existingStandard, $linesInput);
        if ($lineStructureChanged) {
            Gate::forUser($actor)->authorize('orders.edit_lines');
        }

        $giftActions = $payload['gift_actions'] ?? [];
        if ($giftActions !== []) {
            Gate::forUser($actor)->authorize('orders.manage_gifts');
        }

        $removeCoupon = (bool) ($payload['remove_coupon'] ?? false);
        $manualDiscountInput = $payload['manual_discount'] ?? null;
        $manualDiscountAgorot = $locked->manual_discount_agorot;
        $manualDiscountReason = $locked->manual_discount_reason;
        $discountChanged = false;

        if ($manualDiscountInput !== null && $manualDiscountInput !== '') {
            $parsedDiscount = Money::toAgorot((string) $manualDiscountInput);
            if ($parsedDiscount < 0) {
                throw ValidationException::withMessages(['manual_discount' => __('order.editor.negative_not_allowed')]);
            }
            if ($parsedDiscount !== (int) $locked->manual_discount_agorot) {
                Gate::forUser($actor)->authorize('orders.edit_discounts');
                $manualDiscountAgorot = $parsedDiscount;
                $manualDiscountReason = trim((string) ($payload['manual_discount_reason'] ?? ''));
                if ($manualDiscountAgorot > 0 && $manualDiscountReason === '') {
                    throw ValidationException::withMessages(['manual_discount_reason' => __('order.editor.discount_reason_required')]);
                }
                if ($manualDiscountAgorot === 0) {
                    $manualDiscountReason = null;
                }
                $discountChanged = true;
            }
        }

        if ($removeCoupon) {
            Gate::forUser($actor)->authorize('orders.edit_discounts');
        }

        $deliveryFeeInput = $payload['delivery_fee'] ?? null;
        $newDeliveryFee = (int) $locked->delivery_fee_agorot;
        $deliveryOverridden = (bool) $locked->delivery_fee_overridden;
        $deliveryOverrideReason = $locked->delivery_fee_override_reason;
        $resetDeliveryFee = (bool) ($payload['reset_delivery_fee'] ?? false);

        if ($resetDeliveryFee) {
            Gate::forUser($actor)->authorize('orders.edit_delivery_fee');
            $regionFee = (int) ($locked->deliveryRegion?->delivery_fee_agorot ?? ($locked->delivery_region_snapshot['fee_agorot'] ?? $locked->delivery_fee_agorot));
            $newDeliveryFee = $regionFee;
            $deliveryOverridden = false;
            $deliveryOverrideReason = null;
        } elseif ($deliveryFeeInput !== null && $deliveryFeeInput !== '') {
            $parsedFee = Money::toAgorot((string) $deliveryFeeInput);
            if ($parsedFee < 0) {
                throw ValidationException::withMessages(['delivery_fee' => __('order.editor.negative_not_allowed')]);
            }
            if ($parsedFee !== (int) $locked->delivery_fee_agorot) {
                Gate::forUser($actor)->authorize('orders.edit_delivery_fee');
                $deliveryOverrideReason = trim((string) ($payload['delivery_fee_override_reason'] ?? ''));
                if ($deliveryOverrideReason === '') {
                    throw ValidationException::withMessages(['delivery_fee_override_reason' => __('order.editor.delivery_reason_required')]);
                }
                $newDeliveryFee = $parsedFee;
                $deliveryOverridden = true;
            }
        }

        $giftVariantIds = collect($giftActions)->pluck('variant_id')->filter()->map(fn ($id) => (int) $id);
        $allVariantIds = $allOrderItems->pluck('variant_id')->filter()->map(fn ($id) => (int) $id)
            ->merge($requestedIds)
            ->merge($giftVariantIds)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $variants = ProductVariant::withTrashed()
            ->with(['product', 'offerAllocations.offer'])
            ->whereIn('id', $allVariantIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $merchantUser = ($locked->customer_audience === 'wholesale' && $locked->wholesale_account_id)
            ? User::find($locked->wholesale_account_id)
            : null;
        if ($locked->customer_audience === 'wholesale' && ($merchantUser === null || $this->pricing->resolveAudience($merchantUser) !== 'wholesale')) {
            $merchantUser = null;
        }

        $inventoryChanges = [];
        $offerGiftChanges = [];
        $warnings = [];
        $restorationQuantities = $payload['restoration_quantities'] ?? [];
        $discrepancyReasons = $payload['discrepancy_reasons'] ?? [];

        // 1. Handle removed standard lines
        $targetVariantIds = collect($requestedIds);
        foreach ($existingStandard as $oldVariantId => $oldItem) {
            if ($targetVariantIds->contains($oldVariantId)) {
                continue;
            }

            if ($isPostFulfillment && $oldItem->confirmed_quantity > 0) {
                // Post-fulfillment: never auto-restore stock for already delivered goods before physical receipt.
                $inventoryChanges[] = [
                    'type' => 'awaiting_physical_return',
                    'sku' => $oldItem->sku,
                    'variant_id' => $oldVariantId,
                    'quantity_delta' => 0,
                    'unreturned_delivered_qty' => (int) $oldItem->confirmed_quantity,
                ];
                $warnings[] = __('order.editor.post_fulfillment_return_warning', ['product' => $oldItem->product_name]);
            } elseif (! $isPostFulfillment && $isConfirmedOrDelivered && $oldItem->confirmed_quantity > 0) {
                $restored = $this->restoreLineDelta(
                    $actor,
                    $locked,
                    $oldItem,
                    $variants->get($oldVariantId),
                    $oldItem->confirmed_quantity,
                    $restorationQuantities,
                    $discrepancyReasons,
                    'order_decrease_restoration'
                );
                if ($restored > 0) {
                    $inventoryChanges[] = [
                        'type' => 'restored',
                        'sku' => $oldItem->sku,
                        'variant_id' => $oldVariantId,
                        'quantity_delta' => $restored,
                    ];
                }
            }

            $oldItem->delete();
        }

        // Validate dynamic retail perfume purchase limits BEFORE mutating any lines.
        // Only enforced when at least one retail perfume line is newly added or increased,
        // so price-only edits on historical orders (even after an offer expires) are never blocked.
        if ($locked->customer_audience !== 'wholesale') {
            $hasNewOrIncreasedPerfume = false;
            $retailPerfumeRawLines = [];
            foreach ($linesInput as $lineInput) {
                $vid = (int) $lineInput['variant_id'];
                $newQty = max(1, (int) $lineInput['quantity']);
                $variant = $variants->get($vid);
                if ($variant === null || $variant->product === null || $variant->product->product_type !== 'perfume') {
                    continue;
                }
                $existingLine = $existingStandard->get($vid);
                if ($existingLine === null || $newQty > $existingLine->quantity) {
                    $hasNewOrIncreasedPerfume = true;
                }
                $retailPerfumeRawLines[] = [
                    'variant_id' => $vid,
                    'variant' => $variant,
                    'product_type' => $variant->product->product_type,
                    'product_name' => $variant->product->localized('name', $locked->language),
                    'variant_name' => $variant->localized('label', $locked->language),
                    'size_identity' => $variant->size_identity ?: (string) $vid,
                    'quantity' => $newQty,
                ];
            }

            if ($hasNewOrIncreasedPerfume && $retailPerfumeRawLines !== []) {
                $limitViolations = $this->coupons->evaluateRetailPerfumeLimits(
                    $retailPerfumeRawLines,
                    [],
                    'retail',
                    now(),
                    false
                );
                if ($limitViolations !== []) {
                    $errors = [];
                    foreach ($limitViolations as $violation) {
                        $errors['lines.'.$violation['variant_id']] = $violation['message'];
                    }
                    throw ValidationException::withMessages($errors);
                }
            }
        }

        // 2. Handle added or updated standard lines
        foreach ($linesInput as $lineInput) {
            $vid = (int) $lineInput['variant_id'];
            $newQty = max(1, (int) $lineInput['quantity']);
            $priceMode = $lineInput['price_mode'] ?? 'keep_historical';
            /** @var ProductVariant|null $variant */
            $variant = $variants->get($vid);

            if ($variant === null || $variant->product === null) {
                throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
            }

            $existing = $existingStandard->get($vid);
            $isNewOrIncreased = $existing === null || $newQty > $existing->quantity;

            if ($isNewOrIncreased) {
                if ($variant->trashed() || ! $variant->is_active || ! $variant->product->isPublishedNow() || $variant->product->is_coming_soon) {
                    throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
                }
                if ($locked->customer_audience === 'wholesale' && ($variant->wholesale_price_agorot === null || $variant->wholesale_price_agorot <= 0)) {
                    throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
                }
                // Pre-confirmation orders still validate stock availability
                if (! $isConfirmedOrDelivered && $variant->stock_quantity < $newQty) {
                    throw ValidationException::withMessages([
                        "lines.{$vid}" => __('order.workflow.insufficient_stock', [
                            'product' => $variant->product->localized('name', $locked->language),
                            'variant' => $variant->localized('label', $locked->language),
                            'requested' => $newQty,
                            'available' => $variant->stock_quantity,
                        ]),
                    ]);
                }
            }

            $manualAgorot = null;
            $manualReason = null;
            if ($priceMode === 'manual') {
                Gate::forUser($actor)->authorize('orders.override_price');
                $manualReason = trim((string) ($lineInput['manual_price_reason'] ?? ''));
                if ($manualReason === '') {
                    throw ValidationException::withMessages(['lines' => __('order.workflow.manual_price_reason_required')]);
                }
                $manualAgorot = Money::toAgorot((string) $lineInput['manual_price']);
                if ($manualAgorot <= 0) {
                    throw ValidationException::withMessages(['lines' => __('order.editor.zero_paid_price_forbidden')]);
                }
            }

            $oldConfirmedQty = $existing ? (int) $existing->confirmed_quantity : 0;
            $newConfirmedQty = $oldConfirmedQty;

            if ($isConfirmedOrDelivered) {
                $delta = $newQty - $oldConfirmedQty;
                if ($delta > 0) {
                    if ($variant->trashed() || $variant->stock_quantity < $delta) {
                        throw ValidationException::withMessages([
                            "lines.{$vid}" => __('order.workflow.insufficient_stock', [
                                'product' => $variant->product->localized('name', $locked->language),
                                'variant' => $variant->localized('label', $locked->language),
                                'requested' => $delta,
                                'available' => $variant->stock_quantity,
                            ]),
                        ]);
                    }
                    $this->inventory->deductForOrder(
                        $actor,
                        $variant,
                        $delta,
                        "Order {$locked->order_number} edit (+{$delta})",
                        "order:{$locked->id}:edit:v{$locked->version}:inc:{$vid}",
                        $locked->id,
                        $existing?->id,
                        'order_increase_deduction'
                    );
                    $newConfirmedQty = $oldConfirmedQty + $delta;
                    $inventoryChanges[] = [
                        'type' => 'deducted',
                        'sku' => $variant->sku,
                        'variant_id' => $vid,
                        'quantity_delta' => -$delta,
                    ];
                } elseif ($delta < 0) {
                    if ($isPostFulfillment) {
                        // Never auto-restore delivered stock on edit; only record awaiting physical return.
                        $inventoryChanges[] = [
                            'type' => 'awaiting_physical_return',
                            'sku' => $variant->sku,
                            'variant_id' => $vid,
                            'quantity_delta' => 0,
                            'unreturned_delivered_qty' => abs($delta),
                        ];
                        $warnings[] = __('order.editor.post_fulfillment_return_warning', [
                            'product' => $variant->product->localized('name', $locked->language),
                        ]);
                    } else {
                        $restored = $this->restoreLineDelta(
                            $actor,
                            $locked,
                            $existing,
                            $variant,
                            abs($delta),
                            $restorationQuantities,
                            $discrepancyReasons,
                            'order_decrease_restoration'
                        );
                        $newConfirmedQty = $oldConfirmedQty - $restored;
                        if ($restored > 0) {
                            $inventoryChanges[] = [
                                'type' => 'restored',
                                'sku' => $variant->sku,
                                'variant_id' => $vid,
                                'quantity_delta' => $restored,
                            ];
                        }
                    }
                }
            } else {
                $newConfirmedQty = 0;
            }

            $currentQuoted = $this->pricing->quoteLine($variant, $merchantUser, $newQty, null, $manualAgorot);

            if ($existing !== null) {
                $origUnit = $priceMode === 'use_current' ? $currentQuoted['original_unit_price_agorot'] : $existing->original_unit_price_agorot;
                $promoUnit = $priceMode === 'use_current' ? $currentQuoted['promotional_unit_price_agorot'] : $existing->promotional_unit_price_agorot;
                $finalUnit = match ($priceMode) {
                    'manual' => $manualAgorot,
                    'use_current' => $currentQuoted['final_unit_price_agorot'],
                    default => $existing->is_manual_price ? $existing->final_unit_price_agorot : $existing->promotional_unit_price_agorot,
                };
                $isManual = $priceMode === 'manual' ? true : ($priceMode === 'use_current' ? false : $existing->is_manual_price);
                $lineSubtotal = Money::multiply($finalUnit, $newQty);

                $existing->update([
                    'quantity' => $newQty,
                    'confirmed_quantity' => $newConfirmedQty,
                    'original_unit_price_agorot' => $origUnit,
                    'promotional_unit_price_agorot' => $promoUnit,
                    'final_unit_price_agorot' => $finalUnit,
                    'offer_id' => $priceMode === 'keep_historical' ? $existing->offer_id : ($isManual ? null : $currentQuoted['applied_offer_id']),
                    'offer_snapshot' => $priceMode === 'keep_historical' ? $existing->offer_snapshot
                        : ($isManual || $currentQuoted['applied_offer_id'] === null ? null : [
                            'offer_id' => $currentQuoted['applied_offer_id'],
                            'name' => $currentQuoted['offer_name'],
                            'version' => $currentQuoted['offer_version'],
                            'collection_type' => $currentQuoted['offer_collection_type'],
                        ]),
                    'is_manual_price' => $isManual,
                    'previous_unit_price_agorot' => $priceMode === 'manual' && $finalUnit !== (int) $existing->final_unit_price_agorot
                        ? $existing->final_unit_price_agorot
                        : $existing->previous_unit_price_agorot,
                    'manual_price_reason' => $priceMode === 'manual' ? $manualReason : ($isManual ? $existing->manual_price_reason : null),
                    'manual_price_by' => $priceMode === 'manual' ? $actor->id : ($isManual ? $existing->manual_price_by : null),
                    'manual_price_at' => $priceMode === 'manual' ? now() : ($isManual ? $existing->manual_price_at : null),
                    'line_subtotal_agorot' => $lineSubtotal,
                    'coupon_id' => $isManual ? null : $existing->coupon_id,
                    'coupon_snapshot' => $isManual ? null : $existing->coupon_snapshot,
                    'coupon_discount_agorot' => $isManual ? 0 : $existing->coupon_discount_agorot,
                    'final_line_total_agorot' => $isManual ? $lineSubtotal : max(0, $lineSubtotal - $existing->coupon_discount_agorot),
                ]);
            } else {
                $lineSubtotal = $currentQuoted['line_subtotal_agorot'];
                OrderItem::create([
                    'order_id' => $locked->id,
                    'line_type' => 'standard',
                    'product_id' => $variant->product_id,
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'product_type' => $variant->product->product_type,
                    'product_name' => $variant->product->localized('name', $locked->language),
                    'variant_name' => $variant->localized('label', $locked->language),
                    'quantity' => $newQty,
                    'confirmed_quantity' => $newConfirmedQty,
                    'original_unit_price_agorot' => $currentQuoted['original_unit_price_agorot'],
                    'promotional_unit_price_agorot' => $currentQuoted['promotional_unit_price_agorot'],
                    'final_unit_price_agorot' => $currentQuoted['final_unit_price_agorot'],
                    'is_manual_price' => $manualAgorot !== null,
                    'previous_unit_price_agorot' => $manualAgorot !== null ? $currentQuoted['promotional_unit_price_agorot'] : null,
                    'manual_price_reason' => $manualReason,
                    'manual_price_by' => $manualAgorot !== null ? $actor->id : null,
                    'manual_price_at' => $manualAgorot !== null ? now() : null,
                    'line_subtotal_agorot' => $lineSubtotal,
                    'offer_id' => $manualAgorot !== null ? null : $currentQuoted['applied_offer_id'],
                    'coupon_discount_agorot' => 0,
                    'final_line_total_agorot' => $lineSubtotal,
                    'currency' => 'ILS',
                ]);
            }
        }

        // 3. Reconcile historical promotional offers & gifts (unless explicit retain exception is specified)
        $retainedGiftOfferIds = collect($giftActions)
            ->where('action', 'retain_exception')
            ->pluck('gift_item_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $giftSnapshotBefore = $existingGifts->keyBy('id');

        $promoImpacts = $this->promotionalOffers->reconcileOrderAfterLineEdit(
            $locked,
            $actor,
            $isConfirmedOrDelivered && ! $isPostFulfillment,
            $variants,
            $restorationQuantities,
            $discrepancyReasons
        );

        foreach ($promoImpacts as $impact) {
            $offerGiftChanges[] = $impact;
            if (($impact['status'] ?? '') === 'removed') {
                $warnings[] = __('order.editor.offer_removed_warning', ['offer' => $impact['offer_name'] ?? '']);
            }
        }

        // Apply authorized gift actions (remove / swap / retain_exception / grant_exception)
        if ($giftActions !== []) {
            $giftChanges = $this->applyGiftActions(
                $actor,
                $locked,
                $giftActions,
                $giftSnapshotBefore,
                $variants,
                $isConfirmedOrDelivered,
                $isPostFulfillment,
                $restorationQuantities,
                $discrepancyReasons,
                $inventoryChanges
            );
            $offerGiftChanges = array_merge($offerGiftChanges, $giftChanges);
        }

        // Handle explicit coupon removal
        if ($removeCoupon) {
            $this->releaseOrderCoupons($locked, $actor);
            $offerGiftChanges[] = ['type' => 'coupon_removed', 'reason' => $payload['reason'] ?? ''];
        }

        // 4. Recalculate merchandise, coupons, manual discount, and final total
        $freshStandardItems = $locked->items()->where('line_type', 'standard')->get();
        $originalMerchandise = $freshStandardItems->sum(fn (OrderItem $i) => (int) $i->original_unit_price_agorot * (int) $i->quantity);
        $unitOfferSubtotal = $freshStandardItems->sum(fn (OrderItem $i) => (int) $i->promotional_unit_price_agorot * (int) $i->quantity);
        $offerDiscount = max(0, $originalMerchandise - $unitOfferSubtotal);

        [$merchCouponDiscount, $deliveryDiscount] = $removeCoupon
            ? [0, 0]
            : $this->coupons->recalculateReserved(
                $locked,
                $actor,
                $locked->phone_normalized,
                $newDeliveryFee,
                $locked->delivery_region_snapshot['identifier'] ?? ($locked->deliveryRegion?->identifier ?? '')
            );

        $merchandiseAfterPromoAndCoupons = (int) $locked->items()->where('line_type', 'standard')->sum('final_line_total_agorot');
        if ($manualDiscountAgorot > $merchandiseAfterPromoAndCoupons) {
            throw ValidationException::withMessages([
                'manual_discount' => __('order.editor.discount_exceeds_merchandise'),
            ]);
        }

        // Wholesale minimum order validation
        if ($locked->customer_audience === 'wholesale') {
            $setting = WholesaleSetting::current();
            $minAgorot = $setting->effectiveMinimumAgorot();
            $qualifyingWholesale = max(0, $merchandiseAfterPromoAndCoupons - $manualDiscountAgorot);
            if ($minAgorot > 0 && $qualifyingWholesale < $minAgorot) {
                $warnings[] = __('f18.minimum.below_error', [
                    'minimum' => Money::fromAgorot($minAgorot),
                    'remaining' => Money::fromAgorot($minAgorot - $qualifyingWholesale),
                ]);
            }
        }

        $netDelivery = max(0, $newDeliveryFee - $deliveryDiscount);
        $finalTotal = max(0, $merchandiseAfterPromoAndCoupons - $manualDiscountAgorot) + $netDelivery;
        $needsFinancialReview = $locked->requires_financial_review || ((int) $locked->paid_amount_agorot > $finalTotal);
        $newVersion = (int) $locked->version + 1;

        $locked->update([
            'original_merchandise_agorot' => $originalMerchandise,
            'offer_discount_agorot' => $offerDiscount,
            'merchandise_coupon_discount_agorot' => $merchCouponDiscount,
            'manual_discount_agorot' => $manualDiscountAgorot,
            'manual_discount_reason' => $manualDiscountReason,
            'delivery_fee_agorot' => $newDeliveryFee,
            'delivery_fee_overridden' => $deliveryOverridden,
            'delivery_fee_override_reason' => $deliveryOverrideReason,
            'delivery_coupon_discount_agorot' => $deliveryDiscount,
            'final_total_agorot' => $finalTotal,
            'requires_financial_review' => $needsFinancialReview,
            'financial_review_reason' => ((int) $locked->paid_amount_agorot > $finalTotal)
                ? ($locked->financial_review_reason ?? 'Order edit reduced total below paid amount')
                : $locked->financial_review_reason,
            'responsible_employee_id' => $actor->id,
            'last_edited_at' => now(),
            'last_edited_by' => $actor->id,
            'version' => $newVersion,
        ]);

        $this->financials->syncOrderFinancials($locked, $actor);
        $locked->refresh()->load(['items', 'deliveryRegion', 'couponReservations', 'promotionalOfferReservations']);
        $afterSnapshot = $this->captureSnapshot($locked);
        $lineDiffs = $this->computeLineDiffs($beforeSnapshot, $afterSnapshot, $inventoryChanges);
        $financialDiff = $finalTotal - (int) $beforeSnapshot['final_total_agorot'];

        $previewPayload = [
            'before' => $beforeSnapshot,
            'after' => $afterSnapshot,
            'line_diffs' => $lineDiffs,
            'financial_diff_agorot' => $financialDiff,
            'inventory_changes' => $inventoryChanges,
            'offer_gift_changes' => $offerGiftChanges,
            'warnings' => $warnings,
            'is_post_fulfillment' => $isPostFulfillment,
            'new_version_number' => $newVersion,
        ];

        if ($isPreview) {
            return $previewPayload;
        }

        $reason = trim((string) ($payload['reason'] ?? ''));
        $internalNote = isset($payload['internal_note']) ? trim((string) $payload['internal_note']) : null;
        if ($internalNote === '') {
            $internalNote = null;
        }

        $invoiceVersion = OrderInvoiceVersion::create([
            'order_id' => $locked->id,
            'version_number' => $newVersion,
            'actor_id' => $actor->id,
            'is_post_fulfillment' => $isPostFulfillment,
            'reason' => $reason,
            'internal_note' => $internalNote,
            'status_before' => $previousStatus,
            'status_after' => $locked->status,
            'previous_total_agorot' => (int) $beforeSnapshot['final_total_agorot'],
            'new_total_agorot' => $finalTotal,
            'financial_diff_agorot' => $financialDiff,
            'before_snapshot' => $beforeSnapshot,
            'after_snapshot' => $afterSnapshot,
            'inventory_changes' => $inventoryChanges,
            'offer_gift_changes' => $offerGiftChanges,
            'idempotency_key' => ($idempotencyKey !== null && $idempotencyKey !== '') ? $idempotencyKey : null,
            'created_at' => now(),
        ]);

        if ($internalNote !== null) {
            OrderNote::create([
                'order_id' => $locked->id,
                'author_id' => $actor->id,
                'note' => $internalNote,
            ]);
        }

        $this->workflow->recordHistory($locked, $actor, $locked->status, $isPostFulfillment ? 'post_fulfillment_invoice_corrected' : 'order_invoice_edited', [
            'invoice_version_id' => $invoiceVersion->id,
            'version_number' => $newVersion,
            'previous_total_agorot' => (int) $beforeSnapshot['final_total_agorot'],
            'new_total_agorot' => $finalTotal,
            'financial_diff_agorot' => $financialDiff,
            'inventory_changes' => $inventoryChanges,
            'offer_gift_changes' => $offerGiftChanges,
        ], $reason, $newVersion);

        $orderId = $locked->id;
        $invoiceVersionId = $invoiceVersion->id;
        $actorId = $actor->id;

        app(LoyaltyPointsService::class)->syncAfterOrderEdit($locked, $actor);

        DB::afterCommit(function () use ($orderId, $invoiceVersionId, $actorId): void {
            OrderWorkflowUpdated::dispatch($orderId, 'order_modified', $actorId);
            $this->telegram->enqueueOrderEdit($orderId, $invoiceVersionId);
        });

        return [
            'order' => $locked->fresh(['items', 'deliveryRegion', 'histories.actor', 'invoiceVersions.actor', 'notes.author', 'inventoryMovements.variant']),
            'invoice_version' => $invoiceVersion,
            'preview' => $previewPayload,
        ];
    }

    /**
     * @param  Collection<int, OrderItem>  $existingStandard
     * @param  array<int, array<string, mixed>>  $linesInput
     */
    private function didLineStructureChange(Collection $existingStandard, array $linesInput): bool
    {
        if ($existingStandard->count() !== count($linesInput)) {
            return true;
        }

        foreach ($linesInput as $line) {
            $vid = (int) $line['variant_id'];
            $qty = max(1, (int) $line['quantity']);
            $existing = $existingStandard->get($vid);
            if ($existing === null || (int) $existing->quantity !== $qty) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $giftActions
     * @param  Collection<int, OrderItem>  $giftSnapshotBefore
     * @param  Collection<int, ProductVariant>  $variants
     * @param  array<int, array<string, mixed>>  $inventoryChanges
     * @return array<int, array<string, mixed>>
     */
    private function applyGiftActions(
        User $actor,
        Order $order,
        array $giftActions,
        Collection $giftSnapshotBefore,
        Collection $variants,
        bool $isConfirmedOrDelivered,
        bool $isPostFulfillment,
        array $restorationQuantities,
        array $discrepancyReasons,
        array &$inventoryChanges
    ): array {
        $changes = [];

        foreach ($giftActions as $action) {
            $op = (string) ($action['action'] ?? '');
            $giftReason = trim((string) ($action['reason'] ?? ''));

            if ($op === 'remove' && ! empty($action['gift_item_id'])) {
                $item = OrderItem::where('order_id', $order->id)->where('line_type', 'gift')->find((int) $action['gift_item_id']);
                if ($item !== null) {
                    if (! $isPostFulfillment && $isConfirmedOrDelivered && $item->confirmed_quantity > 0) {
                        $variant = $variants->get($item->variant_id);
                        $restored = $this->restoreLineDelta($actor, $order, $item, $variant, $item->confirmed_quantity, $restorationQuantities, $discrepancyReasons, 'order_decrease_restoration');
                        if ($restored > 0) {
                            $inventoryChanges[] = ['type' => 'restored', 'sku' => $item->sku, 'variant_id' => $item->variant_id, 'quantity_delta' => $restored];
                        }
                    }
                    $changes[] = ['type' => 'gift_removed', 'sku' => $item->sku, 'reason' => $giftReason];
                    $item->delete();
                }
            } elseif ($op === 'retain_exception' && ! empty($action['gift_item_id'])) {
                if ($giftReason === '') {
                    throw ValidationException::withMessages(['gift_actions' => __('order.editor.gift_reason_required')]);
                }
                $existing = OrderItem::where('order_id', $order->id)->where('line_type', 'gift')->find((int) $action['gift_item_id']);
                $before = $giftSnapshotBefore->get((int) $action['gift_item_id']);

                if ($existing !== null) {
                    $existing->update([
                        'gift_exception_type' => 'retained_exception',
                        'gift_exception_reason' => $giftReason,
                        'gift_exception_by' => $actor->id,
                    ]);
                    $changes[] = ['type' => 'gift_retained_exception', 'sku' => $existing->sku, 'reason' => $giftReason];
                } elseif ($before !== null) {
                    // Re-create the gift removed by automatic reconciliation as a documented admin exception.
                    $variant = $variants->get($before->variant_id);
                    $qty = (int) $before->quantity;
                    $confirmedQty = 0;
                    if ($isConfirmedOrDelivered && $variant !== null) {
                        if ($variant->stock_quantity < $qty) {
                            throw ValidationException::withMessages(['gift_actions' => __('order.workflow.insufficient_stock', [
                                'product' => $before->product_name,
                                'variant' => $before->variant_name,
                                'requested' => $qty,
                                'available' => $variant->stock_quantity,
                            ])]);
                        }
                        if (! $isPostFulfillment || (int) $before->confirmed_quantity === 0) {
                            $this->inventory->deductForOrder(
                                $actor,
                                $variant,
                                $qty,
                                "Order {$order->order_number} retained gift exception",
                                "order:{$order->id}:edit:v{$order->version}:gift-retain:{$variant->id}",
                                $order->id,
                                null,
                                'order_increase_deduction'
                            );
                            $inventoryChanges[] = ['type' => 'deducted', 'sku' => $variant->sku, 'variant_id' => $variant->id, 'quantity_delta' => -$qty];
                        }
                        $confirmedQty = $qty;
                    }
                    OrderItem::create([
                        'order_id' => $order->id,
                        'line_type' => 'gift',
                        'product_id' => $before->product_id,
                        'variant_id' => $before->variant_id,
                        'sku' => $before->sku,
                        'product_type' => $before->product_type,
                        'product_name' => $before->product_name,
                        'variant_name' => $before->variant_name,
                        'quantity' => $qty,
                        'confirmed_quantity' => $confirmedQty,
                        'original_unit_price_agorot' => $before->original_unit_price_agorot,
                        'promotional_unit_price_agorot' => 0,
                        'final_unit_price_agorot' => 0,
                        'line_subtotal_agorot' => 0,
                        'promotional_offer_id' => $before->promotional_offer_id,
                        'promotional_offer_snapshot' => $before->promotional_offer_snapshot,
                        'gift_exception_type' => 'retained_exception',
                        'gift_exception_reason' => $giftReason,
                        'gift_exception_by' => $actor->id,
                        'final_line_total_agorot' => 0,
                        'currency' => 'ILS',
                    ]);
                    $changes[] = ['type' => 'gift_retained_exception', 'sku' => $before->sku, 'reason' => $giftReason];
                }
            } elseif (in_array($op, ['swap', 'grant_exception'], true) && ! empty($action['variant_id'])) {
                if ($giftReason === '') {
                    throw ValidationException::withMessages(['gift_actions' => __('order.editor.gift_reason_required')]);
                }
                $newVariant = $variants->get((int) $action['variant_id']);
                if ($newVariant === null || $newVariant->trashed() || ! $newVariant->is_active || ! $newVariant->product?->isPublishedNow()) {
                    throw ValidationException::withMessages(['gift_actions' => __('order.workflow.invalid_variant')]);
                }
                $qty = max(1, (int) ($action['quantity'] ?? 1));
                if ($newVariant->stock_quantity < $qty) {
                    throw ValidationException::withMessages(['gift_actions' => __('order.workflow.insufficient_stock', [
                        'product' => $newVariant->product->localized('name', $order->language),
                        'variant' => $newVariant->localized('label', $order->language),
                        'requested' => $qty,
                        'available' => $newVariant->stock_quantity,
                    ])]);
                }

                if ($op === 'swap' && ! empty($action['gift_item_id'])) {
                    $oldGift = OrderItem::where('order_id', $order->id)->where('line_type', 'gift')->find((int) $action['gift_item_id']);
                    if ($oldGift !== null) {
                        if (! $isPostFulfillment && $isConfirmedOrDelivered && $oldGift->confirmed_quantity > 0) {
                            $oldVar = $variants->get($oldGift->variant_id);
                            $restored = $this->restoreLineDelta($actor, $order, $oldGift, $oldVar, $oldGift->confirmed_quantity, $restorationQuantities, $discrepancyReasons, 'order_decrease_restoration');
                            if ($restored > 0) {
                                $inventoryChanges[] = ['type' => 'restored', 'sku' => $oldGift->sku, 'variant_id' => $oldGift->variant_id, 'quantity_delta' => $restored];
                            }
                        }
                        $oldGift->delete();
                    }
                }

                $confirmedQty = 0;
                if ($isConfirmedOrDelivered) {
                    $this->inventory->deductForOrder(
                        $actor,
                        $newVariant,
                        $qty,
                        "Order {$order->order_number} {$op} gift",
                        "order:{$order->id}:edit:v{$order->version}:gift-{$op}:{$newVariant->id}",
                        $order->id,
                        null,
                        'order_increase_deduction'
                    );
                    $confirmedQty = $qty;
                    $inventoryChanges[] = ['type' => 'deducted', 'sku' => $newVariant->sku, 'variant_id' => $newVariant->id, 'quantity_delta' => -$qty];
                }

                $retailOrWholesaleBase = $order->customer_audience === 'wholesale' && $newVariant->wholesale_price_agorot
                    ? (int) $newVariant->wholesale_price_agorot
                    : (int) $newVariant->retail_price_agorot;

                OrderItem::create([
                    'order_id' => $order->id,
                    'line_type' => 'gift',
                    'product_id' => $newVariant->product_id,
                    'variant_id' => $newVariant->id,
                    'sku' => $newVariant->sku,
                    'product_type' => $newVariant->product->product_type,
                    'product_name' => $newVariant->product->localized('name', $order->language),
                    'variant_name' => $newVariant->localized('label', $order->language),
                    'quantity' => $qty,
                    'confirmed_quantity' => $confirmedQty,
                    'original_unit_price_agorot' => $retailOrWholesaleBase,
                    'promotional_unit_price_agorot' => 0,
                    'final_unit_price_agorot' => 0,
                    'line_subtotal_agorot' => 0,
                    'gift_exception_type' => $op === 'grant_exception' ? 'manual_gift' : 'swapped_gift',
                    'gift_exception_reason' => $giftReason,
                    'gift_exception_by' => $actor->id,
                    'final_line_total_agorot' => 0,
                    'currency' => 'ILS',
                ]);
                $changes[] = ['type' => "gift_{$op}", 'sku' => $newVariant->sku, 'quantity' => $qty, 'reason' => $giftReason];
            }
        }

        return $changes;
    }

    private function releaseOrderCoupons(Order $order, User $actor): void
    {
        $reservations = CouponReservation::query()
            ->where('order_reference', $order->order_number)
            ->whereIn('state', ['reserved', 'consumed'])
            ->lockForUpdate()
            ->get();

        foreach ($reservations as $res) {
            $res->update([
                'state' => 'released',
                'released_at' => now(),
                'consumed_at' => null,
            ]);
        }

        $order->items()->where('line_type', 'standard')->update([
            'coupon_id' => null,
            'coupon_snapshot' => null,
            'coupon_discount_agorot' => 0,
        ]);

        foreach ($order->items()->where('line_type', 'standard')->get() as $item) {
            $item->update(['final_line_total_agorot' => $item->line_subtotal_agorot]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function captureSnapshot(Order $order): array
    {
        $order->loadMissing(['items', 'couponReservations', 'promotionalOfferReservations']);
        $paid = (int) $order->paid_amount_agorot;
        $refunded = (int) $order->refunded_amount_agorot;
        $netPaid = max(0, $paid - $refunded);
        $total = (int) $order->final_total_agorot;

        return [
            'version' => (int) $order->version,
            'status' => $order->status,
            'items' => $order->items->sortBy('id')->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'variant_id' => (int) $i->variant_id,
                'sku' => $i->sku,
                'product_name' => $i->product_name,
                'variant_name' => $i->variant_name,
                'line_type' => $i->line_type ?? 'standard',
                'is_gift' => $i->isGift(),
                'quantity' => (int) $i->quantity,
                'confirmed_quantity' => (int) $i->confirmed_quantity,
                'original_unit_price_agorot' => (int) $i->original_unit_price_agorot,
                'promotional_unit_price_agorot' => (int) $i->promotional_unit_price_agorot,
                'final_unit_price_agorot' => (int) $i->final_unit_price_agorot,
                'is_manual_price' => (bool) $i->is_manual_price,
                'manual_price_reason' => $i->manual_price_reason,
                'coupon_discount_agorot' => (int) $i->coupon_discount_agorot,
                'promotional_offer_discount_agorot' => (int) $i->promotional_offer_discount_agorot,
                'final_line_total_agorot' => (int) $i->final_line_total_agorot,
                'gift_exception_type' => $i->gift_exception_type,
                'gift_exception_reason' => $i->gift_exception_reason,
            ])->values()->all(),
            'active_coupon_codes' => $order->couponReservations
                ->whereIn('state', ['reserved', 'consumed'])
                ->pluck('coupon_code')
                ->values()
                ->all(),
            'original_merchandise_agorot' => (int) $order->original_merchandise_agorot,
            'offer_discount_agorot' => (int) $order->offer_discount_agorot,
            'promotional_offer_discount_agorot' => (int) $order->promotional_offer_discount_agorot,
            'merchandise_coupon_discount_agorot' => (int) $order->merchandise_coupon_discount_agorot,
            'manual_discount_agorot' => (int) $order->manual_discount_agorot,
            'manual_discount_reason' => $order->manual_discount_reason,
            'delivery_fee_agorot' => (int) $order->delivery_fee_agorot,
            'delivery_fee_overridden' => (bool) $order->delivery_fee_overridden,
            'delivery_fee_override_reason' => $order->delivery_fee_override_reason,
            'delivery_coupon_discount_agorot' => (int) $order->delivery_coupon_discount_agorot,
            'final_total_agorot' => $total,
            'paid_amount_agorot' => $paid,
            'refunded_amount_agorot' => $refunded,
            'net_paid_agorot' => $netPaid,
            'outstanding_agorot' => max(0, $total - $netPaid),
            'excess_agorot' => max(0, $netPaid - $total),
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<int, array<string, mixed>>  $inventoryChanges
     * @return array<int, array<string, mixed>>
     */
    private function computeLineDiffs(array $before, array $after, array $inventoryChanges): array
    {
        $beforeByKey = collect($before['items'])->keyBy(fn (array $i) => $i['line_type'].':'.$i['variant_id']);
        $afterByKey = collect($after['items'])->keyBy(fn (array $i) => $i['line_type'].':'.$i['variant_id']);
        $invByVariant = collect($inventoryChanges)->groupBy('variant_id');
        $diffs = [];

        foreach ($afterByKey as $key => $newItem) {
            $oldItem = $beforeByKey->get($key);
            $inv = $invByVariant->get($newItem['variant_id'], collect())->sum('quantity_delta');
            if ($oldItem === null) {
                $diffs[] = [
                    'status' => $newItem['is_gift'] ? 'gift_added' : 'added',
                    'sku' => $newItem['sku'],
                    'product_name' => $newItem['product_name'],
                    'variant_name' => $newItem['variant_name'],
                    'is_gift' => $newItem['is_gift'],
                    'old_qty' => 0,
                    'new_qty' => $newItem['quantity'],
                    'old_unit_agorot' => 0,
                    'new_unit_agorot' => $newItem['final_unit_price_agorot'],
                    'old_total_agorot' => 0,
                    'new_total_agorot' => $newItem['final_line_total_agorot'],
                    'stock_delta' => $inv,
                ];

                continue;
            }

            $status = 'unchanged';
            if ($newItem['final_unit_price_agorot'] > $oldItem['final_unit_price_agorot']) {
                $status = 'price_increased';
            } elseif ($newItem['final_unit_price_agorot'] < $oldItem['final_unit_price_agorot']) {
                $status = 'price_decreased';
            } elseif ($newItem['quantity'] !== $oldItem['quantity']) {
                $status = 'qty_changed';
            } elseif ($newItem['gift_exception_type'] !== $oldItem['gift_exception_type']) {
                $status = 'gift_exception';
            }

            $diffs[] = [
                'status' => $status,
                'sku' => $newItem['sku'],
                'product_name' => $newItem['product_name'],
                'variant_name' => $newItem['variant_name'],
                'is_gift' => $newItem['is_gift'],
                'old_qty' => $oldItem['quantity'],
                'new_qty' => $newItem['quantity'],
                'old_unit_agorot' => $oldItem['final_unit_price_agorot'],
                'new_unit_agorot' => $newItem['final_unit_price_agorot'],
                'old_total_agorot' => $oldItem['final_line_total_agorot'],
                'new_total_agorot' => $newItem['final_line_total_agorot'],
                'stock_delta' => $inv,
            ];
        }

        foreach ($beforeByKey as $key => $oldItem) {
            if ($afterByKey->has($key)) {
                continue;
            }
            $inv = $invByVariant->get($oldItem['variant_id'], collect())->sum('quantity_delta');
            $diffs[] = [
                'status' => $oldItem['is_gift'] ? 'gift_removed' : 'removed',
                'sku' => $oldItem['sku'],
                'product_name' => $oldItem['product_name'],
                'variant_name' => $oldItem['variant_name'],
                'is_gift' => $oldItem['is_gift'],
                'old_qty' => $oldItem['quantity'],
                'new_qty' => 0,
                'old_unit_agorot' => $oldItem['final_unit_price_agorot'],
                'new_unit_agorot' => 0,
                'old_total_agorot' => $oldItem['final_line_total_agorot'],
                'new_total_agorot' => 0,
                'stock_delta' => $inv,
            ];
        }

        return $diffs;
    }

    private function restoreLineDelta(
        User $actor,
        Order $order,
        OrderItem $item,
        ?ProductVariant $variant,
        int $suggestedRestore,
        array $restorationQuantities,
        array $discrepancyReasons,
        string $movementType
    ): int {
        $key = $item->id;
        $actualRestore = array_key_exists($key, $restorationQuantities)
            ? (int) $restorationQuantities[$key]
            : $suggestedRestore;

        if ($actualRestore < 0 || $actualRestore > $suggestedRestore) {
            throw ValidationException::withMessages([
                "restoration_quantities.{$key}" => __('order.workflow.invalid_restoration_quantity', [
                    'max' => $suggestedRestore,
                ]),
            ]);
        }

        if ($actualRestore !== $suggestedRestore) {
            Gate::forUser($actor)->authorize('stock.review_returns');
            $diffReason = trim((string) ($discrepancyReasons[$key] ?? ''));
            if ($diffReason === '') {
                throw ValidationException::withMessages([
                    "discrepancy_reasons.{$key}" => __('order.workflow.discrepancy_reason_required'),
                ]);
            }
        }

        if ($actualRestore > 0 && $variant !== null) {
            $reason = $actualRestore === $suggestedRestore
                ? "Order {$order->order_number} edit restoration"
                : "Order {$order->order_number} edit partial restoration ({$discrepancyReasons[$key]})";

            $this->inventory->restoreForOrder(
                $actor,
                $variant,
                $actualRestore,
                $reason,
                "order:{$order->id}:edit-restore:v{$order->version}:item:{$item->id}",
                $order->id,
                $item->id,
                $movementType
            );
        }

        return $actualRestore;
    }
}

final class OrderEditPreviewRollback extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $preview
     */
    public function __construct(public readonly array $preview)
    {
        parent::__construct('Preview rollback');
    }
}
