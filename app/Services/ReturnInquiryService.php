<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturnAudit;
use App\Models\OrderReturnInquiry;
use App\Models\OrderReturnInquiryItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReturnInquiryService
{
    public function __construct(
        private InventoryService $inventory,
        private RefundService $refunds,
    ) {}

    public function record(User $actor, Order $order, array $data): OrderReturnInquiry
    {
        Gate::forUser($actor)->authorize('orders.change_tracking');

        return DB::transaction(function () use ($actor, $order, $data) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $reasonCategory = $this->resolveReasonCategory($data['request_type'], $data['reason_category'] ?? null);
            $unopenedConfirmed = array_key_exists('unopened_confirmed', $data)
                ? (bool) $data['unopened_confirmed']
                : null;

            $payloadHash = hash('sha256', json_encode([
                $data['request_type'],
                $reasonCategory,
                trim((string) $data['description']),
                $data['reported_at'],
                $data['items'],
                $unopenedConfirmed,
            ], JSON_THROW_ON_ERROR));

            $existing = $locked->returnInquiries()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw new ConflictHttpException(__('c01.inquiry_conflict'));
                }

                return $existing;
            }

            $selected = collect($data['items'])
                ->map(fn ($qty) => (int) $qty)
                ->filter(fn (int $qty) => $qty > 0);

            if ($selected->isEmpty()) {
                throw ValidationException::withMessages(['items' => __('c01.select_item')]);
            }

            $orderItems = $locked->items()->whereIn('id', $selected->keys())->get()->keyBy('id');
            foreach ($selected as $itemId => $quantity) {
                $item = $orderItems->get((int) $itemId);
                if (! $item || $quantity > $item->quantity) {
                    throw ValidationException::withMessages(['items' => __('c01.invalid_quantity')]);
                }

                if ($reasonCategory === 'change_of_mind' && $this->itemHasOfferOrClearance($item)) {
                    throw ValidationException::withMessages([
                        'items' => __('promotional_offers.returns.offer_change_of_mind_blocked', [
                            'product' => $item->product_name,
                        ]),
                    ]);
                }
            }

            if ($reasonCategory === 'change_of_mind' && $unopenedConfirmed === false) {
                throw ValidationException::withMessages([
                    'unopened_confirmed' => __('promotional_offers.returns.unopened_required'),
                ]);
            }

            $reportedAt = CarbonImmutable::parse($data['reported_at'], 'Asia/Hebron')->utc();
            if ($reportedAt->greaterThan(now()->addMinute()) || ($locked->submitted_at && $reportedAt->lessThan($locked->submitted_at->subMinute()))) {
                throw ValidationException::withMessages(['reported_at' => __('c01.invalid_report_time')]);
            }

            $shippingBearer = in_array($reasonCategory, ['defect', 'store_error'], true) ? 'store' : 'customer';
            $giftEvaluation = $this->evaluateGiftImpact($locked, $orderItems, $selected, $data['request_type'], $reasonCategory);

            $inquiry = $locked->returnInquiries()->create([
                'idempotency_key' => $data['idempotency_key'],
                'payload_hash' => $payloadHash,
                'request_type' => $data['request_type'],
                'reason_category' => $reasonCategory,
                'status' => 'pending',
                'description' => trim((string) $data['description']),
                'unopened_confirmed' => (bool) ($unopenedConfirmed ?? false),
                'shipping_bearer' => $shippingBearer,
                'gift_return_required' => $giftEvaluation['gift_return_required'],
                'gift_requires_manual_review' => $giftEvaluation['gift_requires_manual_review'],
                'gift_handling_note' => $giftEvaluation['gift_handling_note'],
                'reported_at' => $reportedAt,
                'recorded_at' => now(),
                'recorded_by' => $actor->id,
            ]);

            foreach ($selected as $itemId => $quantity) {
                $inquiry->items()->create(['order_item_id' => (int) $itemId, 'quantity' => $quantity]);
            }

            OrderReturnAudit::create([
                'inquiry_id' => $inquiry->id,
                'actor_id' => $actor->id,
                'action' => 'inquiry_recorded',
                'details' => [
                    'request_type' => $data['request_type'],
                    'reason_category' => $reasonCategory,
                    'shipping_bearer' => $shippingBearer,
                    'gift_return_required' => $giftEvaluation['gift_return_required'],
                    'gift_requires_manual_review' => $giftEvaluation['gift_requires_manual_review'],
                    'items' => $selected->all(),
                ],
                'reason' => trim((string) $data['description']),
                'created_at' => now(),
            ]);

            return $inquiry->load('items.orderItem');
        }, 3);
    }

    public function decide(User $actor, OrderReturnInquiry $inquiry, array $data): OrderReturnInquiry
    {
        Gate::forUser($actor)->authorize('orders.change_tracking');
        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['reason' => __('c01.reason_required')]);
        }

        return DB::transaction(function () use ($inquiry, $actor, $data) {
            $order = Order::whereKey($inquiry->order_id)->lockForUpdate()->firstOrFail();
            $locked = OrderReturnInquiry::whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new ConflictHttpException(__('c01.already_decided'));
            }
            if ($data['decision'] === 'approved') {
                $approved = DB::table('order_return_inquiry_items as lines')
                    ->join('order_return_inquiries as cases', 'cases.id', '=', 'lines.inquiry_id')
                    ->where('cases.order_id', $order->id)->where('cases.status', 'approved')
                    ->selectRaw('lines.order_item_id, SUM(lines.quantity) as quantity')
                    ->groupBy('lines.order_item_id')->pluck('quantity', 'order_item_id');
                foreach ($locked->items as $line) {
                    $purchased = $order->items()->whereKey($line->order_item_id)->value('quantity');
                    if ($purchased === null || (int) $approved->get($line->order_item_id, 0) + $line->quantity > (int) $purchased) {
                        throw ValidationException::withMessages(['decision' => __('c01.approved_quantity_exceeded')]);
                    }
                }
            }
            $locked->update([
                'status' => $data['decision'],
                'decision_reason' => trim((string) $data['reason']),
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);

            OrderReturnAudit::create([
                'inquiry_id' => $locked->id,
                'actor_id' => $actor->id,
                'action' => 'inquiry_decided',
                'details' => ['decision' => $data['decision']],
                'reason' => trim((string) $data['reason']),
                'created_at' => now(),
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function receiveAndInspect(User $actor, OrderReturnInquiry $inquiry, array $data): OrderReturnInquiry
    {
        Gate::forUser($actor)->authorize('stock.review_returns');

        $reason = trim((string) ($data['inspection_notes'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages([
                'inspection_notes' => __('promotional_offers.returns.inspection_notes_required'),
            ]);
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            throw ValidationException::withMessages(['idempotency_key' => __('order.workflow.idempotency_required')]);
        }

        $payloadHash = hash('sha256', json_encode([
            'received_at' => $data['received_at'],
            'notes' => $reason,
            'items' => $data['items'],
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $inquiry, $data, $reason, $idempotencyKey, $payloadHash) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($inquiry->order_id)->lockForUpdate()->firstOrFail();
            /** @var OrderReturnInquiry $locked */
            $locked = OrderReturnInquiry::whereKey($inquiry->id)->lockForUpdate()->firstOrFail();

            if ($locked->inspection_idempotency_key !== null && $locked->inspection_idempotency_key === $idempotencyKey) {
                if (! hash_equals((string) $locked->inspection_payload_hash, $payloadHash)) {
                    throw new ConflictHttpException(__('promotional_offers.returns.inspection_conflict'));
                }

                return $locked->load('items.orderItem');
            }

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages([
                    'inquiry' => __('promotional_offers.returns.must_be_approved'),
                ]);
            }

            $lines = $locked->items()->with('orderItem')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $variantIds = $lines->map(fn (OrderReturnInquiryItem $l) => $l->orderItem?->variant_id)
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all();

            if ($variantIds !== []) {
                ProductVariant::withTrashed()
                    ->whereIn('id', $variantIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            $totalInspectedNow = 0;
            $auditItems = [];

            foreach ($data['items'] as $lineId => $entry) {
                /** @var OrderReturnInquiryItem|null $line */
                $line = $lines->get((int) $lineId);
                if ($line === null) {
                    continue;
                }

                $resalable = max(0, (int) ($entry['resalable_quantity'] ?? 0));
                $damaged = max(0, (int) ($entry['damaged_quantity'] ?? 0));
                $batchTotal = $resalable + $damaged;

                if ($batchTotal === 0) {
                    continue;
                }

                $remaining = max(0, $line->quantity - $line->received_quantity);
                if ($batchTotal > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => __('promotional_offers.returns.received_exceeds_remaining', [
                            'product' => $line->orderItem?->product_name ?? '#'.$line->id,
                            'remaining' => $remaining,
                        ]),
                    ]);
                }

                $totalInspectedNow += $batchTotal;

                if ($resalable > 0 && $line->orderItem?->variant_id) {
                    $variant = ProductVariant::withTrashed()->findOrFail($line->orderItem->variant_id);
                    $this->inventory->restoreForOrder(
                        $actor,
                        $variant,
                        $resalable,
                        "Return inquiry #{$locked->id} inspection (resalable): {$reason}",
                        "return_inquiry:{$locked->id}:inspect:{$idempotencyKey}:item:{$line->id}",
                        $lockedOrder->id,
                        $line->order_item_id,
                        'order_restoration',
                    );
                }

                $newResalable = $line->resalable_quantity + $resalable;
                $newDamaged = $line->damaged_quantity + $damaged;
                $disposition = match (true) {
                    $newResalable > 0 && $newDamaged > 0 => 'mixed',
                    $newResalable > 0 => 'resalable',
                    default => 'damaged_defective',
                };

                $line->update([
                    'received_quantity' => $line->received_quantity + $batchTotal,
                    'resalable_quantity' => $newResalable,
                    'damaged_quantity' => $newDamaged,
                    'inspection_disposition' => $disposition,
                    'inspection_notes' => trim((string) ($entry['notes'] ?? $reason)),
                ]);

                $auditItems[] = [
                    'inquiry_item_id' => $line->id,
                    'order_item_id' => $line->order_item_id,
                    'resalable_added' => $resalable,
                    'damaged_excluded' => $damaged,
                    'disposition' => $disposition,
                ];
            }

            if ($totalInspectedNow === 0) {
                throw ValidationException::withMessages([
                    'items' => __('promotional_offers.returns.inspect_at_least_one'),
                ]);
            }

            $receivedAt = CarbonImmutable::parse($data['received_at'], 'Asia/Hebron')->utc();
            $locked->update([
                'received_at' => $locked->received_at ?? $receivedAt,
                'received_by' => $locked->received_by ?? $actor->id,
                'inspected_at' => now(),
                'inspected_by' => $actor->id,
                'inspection_notes' => $reason,
                'inspection_idempotency_key' => $idempotencyKey,
                'inspection_payload_hash' => $payloadHash,
            ]);

            OrderReturnAudit::create([
                'inquiry_id' => $locked->id,
                'actor_id' => $actor->id,
                'action' => 'received_and_inspected',
                'details' => [
                    'received_at' => $receivedAt->toIso8601String(),
                    'items' => $auditItems,
                ],
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return $locked->fresh('items.orderItem');
        }, 3);
    }

    public function fulfillReplacement(
        User $actor,
        OrderReturnInquiry $inquiry,
        OrderReturnInquiryItem $line,
        array $data
    ): OrderReturnInquiryItem {
        Gate::forUser($actor)->authorize('orders.edit_lines');

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            throw ValidationException::withMessages(['idempotency_key' => __('order.workflow.idempotency_required')]);
        }

        $notes = trim((string) ($data['notes'] ?? ''));
        if ($notes === '') {
            throw ValidationException::withMessages(['notes' => __('c01.reason_required')]);
        }

        return DB::transaction(function () use ($actor, $inquiry, $line, $data, $idempotencyKey, $notes) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($inquiry->order_id)->lockForUpdate()->firstOrFail();
            /** @var OrderReturnInquiry $lockedInquiry */
            $lockedInquiry = OrderReturnInquiry::whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            /** @var OrderReturnInquiryItem $lockedLine */
            $lockedLine = OrderReturnInquiryItem::whereKey($line->id)
                ->where('inquiry_id', $lockedInquiry->id)
                ->with('orderItem')
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedLine->replacement_idempotency_key === $idempotencyKey && $lockedLine->replacement_status === 'fulfilled') {
                return $lockedLine;
            }

            if ($lockedLine->replacement_status === 'fulfilled') {
                throw new ConflictHttpException(__('promotional_offers.returns.replacement_already_fulfilled'));
            }

            if ($lockedInquiry->status !== 'approved' || ! in_array($lockedInquiry->request_type, ['exchange', 'defect', 'error'], true)) {
                throw ValidationException::withMessages([
                    'replacement' => __('promotional_offers.returns.replacement_not_allowed'),
                ]);
            }

            $qty = max(1, (int) ($data['quantity'] ?? $lockedLine->quantity));
            if ($qty > $lockedLine->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => __('c01.invalid_quantity'),
                ]);
            }

            $targetVariantId = (int) ($data['replacement_variant_id'] ?? $lockedLine->orderItem?->variant_id);
            /** @var ProductVariant $variant */
            $variant = ProductVariant::query()->whereKey($targetVariantId)->lockForUpdate()->firstOrFail();

            if ($variant->stock_quantity < $qty) {
                $lockedLine->update([
                    'replacement_variant_id' => $variant->id,
                    'replacement_quantity' => $qty,
                    'replacement_status' => 'awaiting_customer_agreement',
                    'replacement_notes' => $notes,
                ]);

                OrderReturnAudit::create([
                    'inquiry_id' => $lockedInquiry->id,
                    'actor_id' => $actor->id,
                    'action' => 'replacement_awaiting_agreement',
                    'details' => [
                        'inquiry_item_id' => $lockedLine->id,
                        'variant_id' => $variant->id,
                        'requested_quantity' => $qty,
                        'available_stock' => $variant->stock_quantity,
                    ],
                    'reason' => $notes,
                    'created_at' => now(),
                ]);

                return $lockedLine->fresh();
            }

            $this->inventory->deductForOrder(
                $actor,
                $variant,
                $qty,
                "Return inquiry #{$lockedInquiry->id} replacement: {$notes}",
                "return_inquiry:{$lockedInquiry->id}:replace:{$idempotencyKey}:item:{$lockedLine->id}",
                $lockedOrder->id,
                $lockedLine->order_item_id,
                'order_replacement_deduction',
            );

            $lockedLine->update([
                'replacement_variant_id' => $variant->id,
                'replacement_quantity' => $qty,
                'replacement_status' => 'fulfilled',
                'replacement_notes' => $notes,
                'replacement_fulfilled_at' => now(),
                'replacement_fulfilled_by' => $actor->id,
                'replacement_idempotency_key' => $idempotencyKey,
            ]);

            OrderReturnAudit::create([
                'inquiry_id' => $lockedInquiry->id,
                'actor_id' => $actor->id,
                'action' => 'replacement_fulfilled',
                'details' => [
                    'inquiry_item_id' => $lockedLine->id,
                    'variant_id' => $variant->id,
                    'quantity' => $qty,
                ],
                'reason' => $notes,
                'created_at' => now(),
            ]);

            return $lockedLine->fresh();
        }, 3);
    }

    public function escalateRefund(User $actor, OrderReturnInquiry $inquiry, array $data): OrderReturnInquiry
    {
        Gate::forUser($actor)->authorize('refunds.request');

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('financial.reason_required')]);
        }

        if ($inquiry->status !== 'approved') {
            throw ValidationException::withMessages([
                'inquiry' => __('promotional_offers.returns.must_be_approved'),
            ]);
        }

        if ($inquiry->refund_review_id !== null) {
            throw new ConflictHttpException(__('financial.duplicate_active_refund_review'));
        }

        $amountAgorot = Money::toAgorot((string) $data['agreed_refund_amount']);
        $review = $this->refunds->requestReview($actor, $inquiry->order, [
            'requested_amount' => (string) $data['agreed_refund_amount'],
            'reason' => $reason,
        ]);

        $inquiry->update([
            'agreed_refund_amount_agorot' => $amountAgorot,
            'refund_review_id' => $review->id,
        ]);

        OrderReturnAudit::create([
            'inquiry_id' => $inquiry->id,
            'actor_id' => $actor->id,
            'action' => 'refund_escalated',
            'details' => [
                'refund_review_id' => $review->id,
                'agreed_refund_amount_agorot' => $amountAgorot,
            ],
            'reason' => $reason,
            'created_at' => now(),
        ]);

        return $inquiry->fresh('refundReview');
    }

    private function resolveReasonCategory(string $requestType, ?string $explicit): string
    {
        if (is_string($explicit) && in_array($explicit, ['change_of_mind', 'defect', 'store_error'], true)) {
            return $explicit;
        }

        return match ($requestType) {
            'error' => 'store_error',
            default => 'defect',
        };
    }

    private function itemHasOfferOrClearance(OrderItem $item): bool
    {
        return $item->offer_id !== null
            || $item->offer_snapshot !== null
            || $item->promotional_offer_id !== null
            || $item->promotional_offer_snapshot !== null;
    }

    /**
     * Evaluate gift retention/return against the original order's promotional_offers_snapshot ONLY.
     *
     * @param  Collection<int, OrderItem>  $selectedOrderItems
     * @param  Collection<int|string, int>  $selectedQuantities
     * @return array{gift_return_required:bool, gift_requires_manual_review:bool, gift_handling_note:?string}
     */
    private function evaluateGiftImpact(
        Order $order,
        Collection $selectedOrderItems,
        Collection $selectedQuantities,
        string $requestType,
        string $reasonCategory
    ): array {
        $giftItemsOnOrder = $order->items()->where('line_type', 'gift')->get();
        if ($giftItemsOnOrder->isEmpty()) {
            return [
                'gift_return_required' => false,
                'gift_requires_manual_review' => false,
                'gift_handling_note' => null,
            ];
        }

        $selectedGiftCount = $selectedOrderItems->filter(fn (OrderItem $i) => $i->isGift())->count();
        $selectedStandardCount = $selectedOrderItems->filter(fn (OrderItem $i) => ! $i->isGift())->count();

        if (in_array($requestType, ['exchange', 'defect', 'error'], true) && $reasonCategory !== 'change_of_mind') {
            if ($selectedGiftCount > 0 && $selectedStandardCount === 0) {
                return [
                    'gift_return_required' => false,
                    'gift_requires_manual_review' => false,
                    'gift_handling_note' => __('promotional_offers.returns.gift_exchange_alone'),
                ];
            }

            if ($requestType === 'exchange') {
                return [
                    'gift_return_required' => false,
                    'gift_requires_manual_review' => false,
                    'gift_handling_note' => __('promotional_offers.returns.gift_kept_on_exchange'),
                ];
            }
        }

        $snapshots = is_array($order->promotional_offers_snapshot) ? $order->promotional_offers_snapshot : [];
        if ($snapshots === []) {
            return [
                'gift_return_required' => false,
                'gift_requires_manual_review' => true,
                'gift_handling_note' => __('promotional_offers.returns.gift_manual_review_needed'),
            ];
        }

        $priorApproved = DB::table('order_return_inquiry_items as lines')
            ->join('order_return_inquiries as cases', 'cases.id', '=', 'lines.inquiry_id')
            ->where('cases.order_id', $order->id)
            ->where('cases.status', 'approved')
            ->selectRaw('lines.order_item_id, SUM(lines.quantity) as quantity')
            ->groupBy('lines.order_item_id')
            ->pluck('quantity', 'order_item_id');

        $standardItems = $order->items()->where('line_type', 'standard')->get();

        foreach ($snapshots as $snap) {
            $offerId = (int) ($snap['offer_id'] ?? 0);
            $giftQtyOnOffer = (int) ($snap['gift_quantity'] ?? 0);
            if ($giftQtyOnOffer <= 0) {
                continue;
            }

            $offerGifts = $giftItemsOnOrder->where('promotional_offer_id', $offerId);
            if ($offerGifts->isEmpty()) {
                continue;
            }

            $keptGiftUnits = 0;
            foreach ($offerGifts as $giftLine) {
                $returningGift = (int) $selectedQuantities->get($giftLine->id, 0) + (int) $priorApproved->get($giftLine->id, 0);
                $keptGiftUnits += max(0, $giftLine->quantity - $returningGift);
            }

            if ($keptGiftUnits === 0) {
                continue;
            }

            if (($snap['offer_type'] ?? '') === 'spend_threshold_gift' && ! empty($snap['rule_config']['spend_threshold_agorot'])) {
                $remainingNet = 0;
                foreach ($standardItems as $stdLine) {
                    $returned = (int) $selectedQuantities->get($stdLine->id, 0) + (int) $priorApproved->get($stdLine->id, 0);
                    $remQty = max(0, $stdLine->quantity - $returned);
                    $unitNet = $stdLine->quantity > 0 ? intdiv((int) $stdLine->final_line_total_agorot, $stdLine->quantity) : 0;
                    $remainingNet += $remQty * $unitNet;
                }
                $remainingNet = max(0, $remainingNet - (int) $order->merchandise_coupon_discount_agorot);
                $threshold = (int) $snap['rule_config']['spend_threshold_agorot'];
                if ($remainingNet < $threshold) {
                    return [
                        'gift_return_required' => true,
                        'gift_requires_manual_review' => false,
                        'gift_handling_note' => __('promotional_offers.returns.gift_must_be_returned'),
                    ];
                }

                continue;
            }

            if (($snap['offer_type'] ?? '') !== 'buy_x_get_y_gift'
                || empty($snap['rule_config']['buy_quantity'])
                || empty($snap['rule_config']['gift_quantity'])
                || empty($snap['qualifying_items'])) {
                return [
                    'gift_return_required' => false,
                    'gift_requires_manual_review' => true,
                    'gift_handling_note' => __('promotional_offers.returns.gift_manual_review_needed'),
                ];
            }

            $qualifyingVariantIds = collect($snap['qualifying_items'])->pluck('variant_id')->map(fn ($id) => (int) $id)->all();
            $remainingQualifyingUnits = 0;

            foreach ($standardItems as $stdLine) {
                if (! in_array((int) $stdLine->variant_id, $qualifyingVariantIds, true)) {
                    continue;
                }
                $returned = (int) $selectedQuantities->get($stdLine->id, 0) + (int) $priorApproved->get($stdLine->id, 0);
                $remainingQualifyingUnits += max(0, $stdLine->quantity - $returned);
            }

            $buyQty = max(1, (int) $snap['rule_config']['buy_quantity']);
            $giftPerApp = max(1, (int) $snap['rule_config']['gift_quantity']);
            $allowedGiftUnits = intdiv($remainingQualifyingUnits, $buyQty) * $giftPerApp;

            if ($keptGiftUnits > $allowedGiftUnits) {
                return [
                    'gift_return_required' => true,
                    'gift_requires_manual_review' => false,
                    'gift_handling_note' => __('promotional_offers.returns.gift_must_be_returned'),
                ];
            }
        }

        return [
            'gift_return_required' => false,
            'gift_requires_manual_review' => false,
            'gift_handling_note' => __('promotional_offers.returns.gift_kept_condition_met'),
        ];
    }
}
