<?php

namespace App\Services;

use App\Events\OrderSubmitted;
use App\Events\OrderWorkflowUpdated;
use App\Models\DeliveryRegion;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\OrderIdempotency;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderManagementService
{
    public function __construct(
        private PricingService $pricing,
        private CouponService $coupons,
        private InventoryService $inventory,
        private OrderWorkflowService $workflow,
        private OrderService $orders,
        private FinancialService $financials,
        private PromotionalOfferEngine $promotionalOffers,
    ) {}

    public function createManualOrder(User $actor, array $data): Order
    {
        Gate::forUser($actor)->authorize('orders.create_manual');

        $phone = PhoneNumber::normalizeWithCallingCode(
            $data['country_calling_code'] ?? '+970',
            $data['phone'],
            $data['phone_region'] ?? null
        );
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('order.invalid_phone')]);
        }

        $wholesaleUser = null;
        if (! empty($data['wholesale_account_id'])) {
            $candidate = User::find((int) $data['wholesale_account_id']);
            if ($candidate === null || $this->pricing->resolveAudience($candidate) !== 'wholesale') {
                throw ValidationException::withMessages([
                    'wholesale_account_id' => __('order.workflow.invalid_wholesale_account'),
                ]);
            }
            $wholesaleUser = $candidate;
        }

        $confirmNow = (bool) ($data['confirm_now'] ?? false);
        if ($confirmNow) {
            Gate::forUser($actor)->authorize('orders.confirm');
        }

        $hasManualPrices = collect($data['lines'])->contains(fn (array $l) => isset($l['manual_price']) && $l['manual_price'] !== '' && $l['manual_price'] !== null);
        if ($hasManualPrices) {
            Gate::forUser($actor)->authorize('orders.override_price');
        }

        $variantsRequested = array_map(fn ($line) => (int) $line['variant_id'], $data['lines']);
        if (count($variantsRequested) !== count(array_unique($variantsRequested))) {
            throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
        }
        $payload = $data;
        unset($payload['idempotency_key']);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $key = $data['idempotency_key'] ?? $hash;
        $scope = hash('sha256', 'manual-order:'.$actor->id);

        return DB::transaction(function () use ($actor, $data, $phone, $wholesaleUser, $confirmNow, $hash, $key, $scope) {
            DB::table('order_idempotency')->insertOrIgnore([
                'scope_hash' => $scope, 'idempotency_key' => $key, 'payload_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $attempt = OrderIdempotency::where('scope_hash', $scope)->where('idempotency_key', $key)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals($attempt->payload_hash, $hash), 409, __('accounts.conflict'));
            if ($attempt->order_id !== null) {
                return $attempt->order()->with(['items', 'deliveryRegion'])->firstOrFail();
            }
            $region = DeliveryRegion::where('identifier', $data['delivery_region_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            $audience = $this->pricing->resolveAudience($wholesaleUser);
            $codes = array_values(array_unique(array_filter(array_map('trim', $data['codes'] ?? []))));
            $language = in_array($data['language'] ?? 'ar', ['ar', 'en', 'he'], true) ? $data['language'] : 'ar';

            $variantIds = collect($data['lines'])->pluck('variant_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            $variants = ProductVariant::with(['product', 'offerAllocations.offer'])
                ->whereIn('id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $quotedLines = [];
            $lineOverrides = [];
            foreach ($data['lines'] as $line) {
                $vid = (int) $line['variant_id'];
                $qty = max(1, (int) $line['quantity']);
                $variant = $variants->get($vid);
                if ($variant === null || ! $variant->is_active || ! $variant->product?->isPublishedNow()
                    || $variant->product->is_coming_soon || $variant->stock_quantity < $qty) {
                    throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
                }

                $manualAgorot = null;
                $manualReason = null;
                if (isset($line['manual_price']) && $line['manual_price'] !== '' && $line['manual_price'] !== null) {
                    $manualAgorot = Money::toAgorot((string) $line['manual_price']);
                    $manualReason = trim((string) ($line['manual_price_reason'] ?? ''));
                    if ($manualReason === '') {
                        throw ValidationException::withMessages(['lines' => __('order.workflow.manual_price_reason_required')]);
                    }
                }

                $quoted = $this->pricing->quoteLine($variant, $wholesaleUser, $qty, null, $manualAgorot);
                $quotedLines[] = $quoted;
                $lineOverrides[$vid] = [
                    'variant' => $variant,
                    'manual' => $manualAgorot !== null,
                    'reason' => $manualReason,
                    'agorot' => $manualAgorot,
                ];
            }

            $couponQuote = $codes !== []
                ? $this->coupons->quote(
                    array_map(fn ($q) => [
                        'variant_id' => $q['variant_id'], 'quantity' => $q['quantity'],
                        'manual_override_agorot' => $lineOverrides[$q['variant_id']]['agorot'],
                    ], $quotedLines),
                    $codes,
                    $wholesaleUser,
                    $phone,
                    $region->delivery_fee_agorot,
                    $region->identifier
                )
                : [
                    'merchandise_discount_agorot' => 0,
                    'delivery_discount_agorot' => 0,
                    'applied' => [],
                    'fingerprint' => hash('sha256', 'manual'),
                ];

            $originalMerchandise = collect($quotedLines)->sum(fn ($q) => $q['original_unit_price_agorot'] * $q['quantity']);
            $merchandiseAfterOffers = collect($quotedLines)->sum(fn ($q) => $q['line_subtotal_agorot']);
            $offerDiscount = max(0, $originalMerchandise - $merchandiseAfterOffers);
            $merchCouponDiscount = (int) ($couponQuote['merchandise_discount_agorot'] ?? 0);
            $deliveryCouponDiscount = (int) ($couponQuote['delivery_discount_agorot'] ?? 0);
            $finalTotal = max(0, $merchandiseAfterOffers - $merchCouponDiscount) + max(0, $region->delivery_fee_agorot - $deliveryCouponDiscount);

            $order = Order::create([
                'order_number' => 'BW-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'wholesale_account_id' => $audience === 'wholesale' ? $wholesaleUser?->id : null,
                'customer_audience' => $audience,
                'customer_name' => $data['full_name'],
                'phone_normalized' => $phone,
                'phone_display' => $phone,
                'delivery_region_id' => $region->id,
                'delivery_region_snapshot' => [
                    'identifier' => $region->identifier,
                    'name_ar' => $region->name_ar,
                    'name_en' => $region->name_en,
                    'name_he' => $region->name_he,
                    'fee_agorot' => $region->delivery_fee_agorot,
                ],
                'governorate' => $data['governorate'],
                'street' => $data['street'],
                'building_identifier' => $data['building_identifier'],
                'additional_address' => $data['additional_address'] ?? null,
                'delivery_instructions' => $data['delivery_instructions'] ?? null,
                'customer_notes' => $data['customer_notes'] ?? null,
                'language' => $language,
                'source' => $data['source'],
                'status' => 'new',
                'version' => 1,
                'financial_version' => 1,
                'responsible_employee_id' => $actor->id,
                'payment_status' => 'unpaid',
                'original_merchandise_agorot' => $originalMerchandise,
                'offer_discount_agorot' => $offerDiscount,
                'merchandise_coupon_discount_agorot' => $merchCouponDiscount,
                'delivery_fee_agorot' => $region->delivery_fee_agorot,
                'delivery_coupon_discount_agorot' => $deliveryCouponDiscount,
                'final_total_agorot' => $finalTotal,
                'currency' => 'ILS',
                'accepted_quote_fingerprint' => $couponQuote['fingerprint'] ?? hash('sha256', 'manual'),
                'submitted_at' => now(),
            ]);

            foreach ($quotedLines as $qLine) {
                $meta = $lineOverrides[$qLine['variant_id']];
                /** @var ProductVariant $variant */
                $variant = $meta['variant'];
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $variant->product_id,
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'product_type' => $variant->product->product_type,
                    'product_name' => $variant->product->localized('name', $language),
                    'variant_name' => $variant->localized('label', $language),
                    'quantity' => $qLine['quantity'],
                    'confirmed_quantity' => 0,
                    'original_unit_price_agorot' => $qLine['original_unit_price_agorot'],
                    'promotional_unit_price_agorot' => $qLine['promotional_unit_price_agorot'],
                    'final_unit_price_agorot' => $qLine['final_unit_price_agorot'],
                    'is_manual_price' => $meta['manual'],
                    'previous_unit_price_agorot' => $meta['manual'] ? $qLine['promotional_unit_price_agorot'] : null,
                    'manual_price_reason' => $meta['reason'],
                    'manual_price_by' => $meta['manual'] ? $actor->id : null,
                    'manual_price_at' => $meta['manual'] ? now() : null,
                    'line_subtotal_agorot' => $qLine['line_subtotal_agorot'],
                    'offer_id' => $qLine['applied_offer_id'],
                    'coupon_discount_agorot' => 0,
                    'final_line_total_agorot' => $qLine['line_subtotal_agorot'],
                    'currency' => 'ILS',
                ]);
            }

            $this->coupons->applyOrderAllocations($order, $couponQuote['applied']);

            if ($codes !== [] && ! empty($couponQuote['applied'])) {
                $appliedCodes = collect($couponQuote['applied'])->pluck('code')->all();
                if ($appliedCodes !== []) {
                    $this->coupons->reserve($appliedCodes, $order->order_number, $couponQuote, $wholesaleUser, $phone);
                }
            }

            $this->workflow->recordHistory($order, $actor, 'new', 'manual_order_created', [
                'source' => $data['source'],
                'audience' => $audience,
                'final_total_agorot' => $finalTotal,
            ], $data['employee_note'] ?? null, 1);

            app(OrderInvoiceService::class)->issueForOrder($order);

            if (! empty($data['send_initial_receipt'])) {
                NotificationOutbox::create([
                    'order_id' => $order->id,
                    'purpose' => 'initial_whatsapp_receipt',
                    'state' => 'pending',
                    'payload' => ['order_number' => $order->order_number, 'language' => $language, 'total_agorot' => $finalTotal],
                ]);
                DB::afterCommit(fn () => OrderSubmitted::dispatch($order->id));
            }

            if ($confirmNow) {
                $order = $this->workflow->confirm($actor, $order, $order->version);
            }
            $attempt->update(['order_id' => $order->id, 'state' => 'completed', 'completed_at' => now()]);

            return $order->fresh(['items', 'deliveryRegion']);
        }, 3);
    }

    public function updateCustomerDetails(User $actor, Order $order, array $data, int $expectedVersion): Order
    {
        Gate::forUser($actor)->authorize('orders.edit_customer');

        $phone = PhoneNumber::normalizeWithCallingCode(
            $data['country_calling_code'] ?? '+970',
            $data['phone'],
            $data['phone_region'] ?? null
        );
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('order.invalid_phone')]);
        }

        return DB::transaction(function () use ($actor, $order, $data, $phone, $expectedVersion) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->workflow->assertVersion($locked, $expectedVersion);

            $region = DeliveryRegion::where('identifier', $data['delivery_region_id'])->lockForUpdate()->firstOrFail();
            $regionChanged = $region->id !== $locked->delivery_region_id;

            $previous = [
                'customer_name' => $locked->customer_name,
                'phone_normalized' => $locked->phone_normalized,
                'delivery_region_id' => $locked->delivery_region_id,
                'delivery_fee_agorot' => $locked->delivery_fee_agorot,
                'governorate' => $locked->governorate,
                'street' => $locked->street,
                'building_identifier' => $locked->building_identifier,
            ];

            $newDeliveryFee = $regionChanged ? $region->delivery_fee_agorot : $locked->delivery_fee_agorot;
            [$merchandiseDiscount, $newDeliveryDiscount] = $this->coupons->recalculateReserved(
                $locked, $actor, $phone, $newDeliveryFee, $region->identifier
            );
            $merchNet = $locked->items()->sum('final_line_total_agorot');
            $newFinalTotal = $merchNet + max(0, $newDeliveryFee - $newDeliveryDiscount);
            $needsFinancialReview = $locked->requires_financial_review || ($locked->paid_amount_agorot > $newFinalTotal);
            $newVersion = $locked->version + 1;

            $locked->update([
                'customer_name' => $data['customer_name'],
                'phone_normalized' => $phone,
                'phone_display' => $phone,
                'delivery_region_id' => $region->id,
                'delivery_region_snapshot' => $regionChanged ? [
                    'identifier' => $region->identifier,
                    'name_ar' => $region->name_ar,
                    'name_en' => $region->name_en,
                    'name_he' => $region->name_he,
                    'fee_agorot' => $region->delivery_fee_agorot,
                ] : $locked->delivery_region_snapshot,
                'governorate' => $data['governorate'],
                'street' => $data['street'],
                'building_identifier' => $data['building_identifier'],
                'additional_address' => $data['additional_address'] ?? null,
                'delivery_instructions' => $data['delivery_instructions'] ?? null,
                'delivery_fee_agorot' => $newDeliveryFee,
                'delivery_coupon_discount_agorot' => $newDeliveryDiscount,
                'merchandise_coupon_discount_agorot' => $merchandiseDiscount,
                'final_total_agorot' => $newFinalTotal,
                'requires_financial_review' => $needsFinancialReview,
                'responsible_employee_id' => $actor->id,
                'version' => $newVersion,
            ]);

            $this->workflow->recordHistory($locked, $actor, $locked->status, 'customer_details_updated', [
                'previous' => $previous,
                'new' => [
                    'customer_name' => $locked->customer_name,
                    'phone_normalized' => $locked->phone_normalized,
                    'delivery_region_id' => $locked->delivery_region_id,
                    'delivery_fee_agorot' => $newDeliveryFee,
                    'final_total_agorot' => $newFinalTotal,
                ],
            ], $data['reason'] ?? null, $newVersion);

            $this->financials->syncOrderFinancials($locked, $actor);

            DB::afterCommit(fn () => OrderWorkflowUpdated::dispatch($locked->id, 'order_modified', $actor->id));

            return $locked->fresh(['items', 'deliveryRegion', 'histories.actor']);
        });
    }

    /**
     * Edit order items (add, remove, quantity change, variant swap, price mode/manual override).
     *
     * @param  array<int, array<string, mixed>>  $linesInput
     */
    public function updateLines(
        User $actor,
        Order $order,
        array $linesInput,
        int $expectedVersion,
        array $restorationQuantities = [],
        array $discrepancyReasons = [],
        ?string $reason = null
    ): Order {
        Gate::forUser($actor)->authorize('orders.edit_lines');

        if ($linesInput === []) {
            throw ValidationException::withMessages(['lines' => __('order.workflow.at_least_one_line')]);
        }
        $requestedIds = array_map(fn ($line) => (int) $line['variant_id'], $linesInput);
        if (count($requestedIds) !== count(array_unique($requestedIds))) {
            throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
        }

        return DB::transaction(function () use ($actor, $order, $linesInput, $expectedVersion, $restorationQuantities, $discrepancyReasons, $reason) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->workflow->assertVersion($locked, $expectedVersion);

            $semantics = $this->workflow->semanticsFor($locked->status);
            if (in_array($semantics, ['canceled', 'no_agreement'], true)) {
                throw ValidationException::withMessages(['status' => __('order.workflow.cannot_edit_canceled')]);
            }

            $isConfirmed = in_array($semantics, ['confirmed', 'delivered'], true);
            $allOrderItems = $locked->items()->orderBy('id')->lockForUpdate()->get();
            $existingItems = $allOrderItems->where('line_type', 'standard')->keyBy('variant_id');

            $targetVariantIds = collect($linesInput)->pluck('variant_id')->map(fn ($id) => (int) $id);
            $allVariantIds = $allOrderItems->pluck('variant_id')->filter()->map(fn ($id) => (int) $id)
                ->merge($targetVariantIds)->unique()->sort()->values()->all();

            $variants = ProductVariant::withTrashed()
                ->with(['product', 'offerAllocations.offer'])
                ->whereIn('id', $allVariantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $merchantUser = $locked->wholesale_account_id ? User::find($locked->wholesale_account_id) : null;
            $auditChanges = [];

            // 1. Handle removed lines
            foreach ($existingItems as $oldVariantId => $oldItem) {
                if ($targetVariantIds->contains($oldVariantId)) {
                    continue;
                }

                if ($isConfirmed && $oldItem->confirmed_quantity > 0) {
                    $this->restoreLineDelta(
                        $actor,
                        $locked,
                        $oldItem,
                        $variants->get($oldVariantId),
                        $oldItem->confirmed_quantity,
                        $restorationQuantities,
                        $discrepancyReasons,
                        'order_decrease_restoration'
                    );
                }

                $auditChanges[] = ['action' => 'removed', 'sku' => $oldItem->sku, 'old_qty' => $oldItem->quantity];
                $oldItem->delete();
            }

            // 2. Handle added or updated lines
            foreach ($linesInput as $lineInput) {
                $vid = (int) $lineInput['variant_id'];
                $newQty = max(1, (int) $lineInput['quantity']);
                $priceMode = $lineInput['price_mode'] ?? 'keep_historical';
                $variant = $variants->get($vid);

                if ($variant === null || $variant->product === null) {
                    throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
                }

                $existing = $existingItems->get($vid);
                if (($existing === null || $newQty > $existing->quantity)
                    && ($variant->trashed() || ! $variant->is_active || ! $variant->product->isPublishedNow()
                        || $variant->product->is_coming_soon)) {
                    throw ValidationException::withMessages(['lines' => __('order.workflow.invalid_variant')]);
                }
                $oldConfirmedQty = $existing ? $existing->confirmed_quantity : 0;

                if ($priceMode === 'manual') {
                    Gate::forUser($actor)->authorize('orders.override_price');
                    $manualReason = trim((string) ($lineInput['manual_price_reason'] ?? ''));
                    if ($manualReason === '') {
                        throw ValidationException::withMessages(['lines' => __('order.workflow.manual_price_reason_required')]);
                    }
                    $manualAgorot = Money::toAgorot((string) $lineInput['manual_price']);
                } else {
                    $manualAgorot = null;
                    $manualReason = null;
                }

                if ($isConfirmed) {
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
                            "Order {$locked->order_number} quantity increase (+{$delta})",
                            "order:{$locked->id}:edit:v{$locked->version}:inc:{$vid}",
                            $locked->id,
                            $existing?->id,
                            'order_increase_deduction'
                        );
                        $newConfirmedQty = $oldConfirmedQty + $delta;
                    } elseif ($delta < 0) {
                        $suggestedRestore = abs($delta);
                        $restored = $this->restoreLineDelta(
                            $actor,
                            $locked,
                            $existing,
                            $variant,
                            $suggestedRestore,
                            $restorationQuantities,
                            $discrepancyReasons,
                            'order_decrease_restoration'
                        );
                        $newConfirmedQty = $oldConfirmedQty - $restored;
                    } else {
                        $newConfirmedQty = $oldConfirmedQty;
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
                        default => $existing->is_manual_price
                            ? $existing->final_unit_price_agorot
                            : $existing->promotional_unit_price_agorot,
                    };
                    $isManual = $priceMode === 'manual' ? true : ($priceMode === 'use_current' ? false : $existing->is_manual_price);
                    $lineSubtotal = Money::multiply($finalUnit, $newQty);

                    $existing->update([
                        'quantity' => $newQty,
                        'confirmed_quantity' => $newConfirmedQty,
                        'original_unit_price_agorot' => $origUnit,
                        'promotional_unit_price_agorot' => $promoUnit,
                        'final_unit_price_agorot' => $finalUnit,
                        'offer_id' => $priceMode === 'keep_historical' ? $existing->offer_id : $currentQuoted['applied_offer_id'],
                        'offer_snapshot' => $priceMode === 'keep_historical' ? $existing->offer_snapshot
                            : ($currentQuoted['applied_offer_id'] === null ? null : [
                                'offer_id' => $currentQuoted['applied_offer_id'],
                                'name' => $currentQuoted['offer_name'],
                                'version' => $currentQuoted['offer_version'],
                                'collection_type' => $currentQuoted['offer_collection_type'],
                            ]),
                        'is_manual_price' => $isManual,
                        'previous_unit_price_agorot' => $priceMode === 'manual' ? $existing->final_unit_price_agorot : $existing->previous_unit_price_agorot,
                        'manual_price_reason' => $priceMode === 'manual' ? $manualReason : ($isManual ? $existing->manual_price_reason : null),
                        'manual_price_by' => $priceMode === 'manual' ? $actor->id : ($isManual ? $existing->manual_price_by : null),
                        'manual_price_at' => $priceMode === 'manual' ? now() : ($isManual ? $existing->manual_price_at : null),
                        'line_subtotal_agorot' => $lineSubtotal,
                        'coupon_id' => $isManual ? null : $existing->coupon_id,
                        'coupon_snapshot' => $isManual ? null : $existing->coupon_snapshot,
                        'coupon_discount_agorot' => $isManual ? 0 : $existing->coupon_discount_agorot,
                        'final_line_total_agorot' => $isManual ? $lineSubtotal : max(0, $lineSubtotal - $existing->coupon_discount_agorot),
                    ]);

                    $auditChanges[] = ['action' => 'updated', 'sku' => $existing->sku, 'qty' => $newQty, 'price_mode' => $priceMode];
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
                        'offer_id' => $currentQuoted['applied_offer_id'],
                        'coupon_discount_agorot' => 0,
                        'final_line_total_agorot' => $lineSubtotal,
                        'currency' => 'ILS',
                    ]);
                    $auditChanges[] = ['action' => 'added', 'sku' => $variant->sku, 'qty' => $newQty];
                }

            }

            // 3. Reconcile historical promotional offers & gifts, then recalculate totals & coupons
            $offerImpacts = $this->promotionalOffers->reconcileOrderAfterLineEdit(
                $locked,
                $actor,
                $isConfirmed,
                $variants,
                $restorationQuantities,
                $discrepancyReasons
            );

            $freshStandardItems = $locked->items()->where('line_type', 'standard')->get();
            $originalMerchandise = $freshStandardItems->sum(fn (OrderItem $i) => $i->original_unit_price_agorot * $i->quantity);
            $unitOfferSubtotal = $freshStandardItems->sum(fn (OrderItem $i) => $i->promotional_unit_price_agorot * $i->quantity);
            $offerDiscount = max(0, $originalMerchandise - $unitOfferSubtotal);

            [$merchCouponDiscount, $deliveryDiscount] = $this->coupons->recalculateReserved(
                $locked, $actor, $locked->phone_normalized, $locked->delivery_fee_agorot, $locked->delivery_region_snapshot['identifier']
            );
            $finalTotal = $locked->items()->where('line_type', 'standard')->sum('final_line_total_agorot') + $locked->delivery_fee_agorot - $deliveryDiscount;
            $needsFinancialReview = $locked->requires_financial_review || ($locked->paid_amount_agorot > $finalTotal);
            $newVersion = $locked->version + 1;

            $locked->update([
                'original_merchandise_agorot' => $originalMerchandise,
                'offer_discount_agorot' => $offerDiscount,
                'merchandise_coupon_discount_agorot' => $merchCouponDiscount,
                'delivery_coupon_discount_agorot' => $deliveryDiscount,
                'final_total_agorot' => $finalTotal,
                'requires_financial_review' => $needsFinancialReview,
                'financial_review_reason' => ($locked->paid_amount_agorot > $finalTotal)
                    ? ($locked->financial_review_reason ?? 'Order edit reduced total below paid amount')
                    : $locked->financial_review_reason,
                'responsible_employee_id' => $actor->id,
                'version' => $newVersion,
            ]);

            $this->workflow->recordHistory($locked, $actor, $locked->status, 'order_lines_updated', [
                'changes' => $auditChanges,
                'promotional_offer_impacts' => $offerImpacts,
                'final_total_agorot' => $finalTotal,
                'financial_review_flagged' => $needsFinancialReview,
            ], $reason, $newVersion);

            $this->financials->syncOrderFinancials($locked, $actor);

            DB::afterCommit(fn () => OrderWorkflowUpdated::dispatch($locked->id, 'order_modified', $actor->id));

            return $locked->fresh(['items', 'histories.actor', 'inventoryMovements']);
        });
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
