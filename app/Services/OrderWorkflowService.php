<?php

namespace App\Services;

use App\Events\OrderWorkflowUpdated;
use App\Models\CouponReservation;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderItem;
use App\Models\OrderNote;
use App\Models\OrderStatus;
use App\Models\OrderWorkflowOperation;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OrderWorkflowService
{
    public function __construct(
        private InventoryService $inventory,
        private CouponService $coupons,
        private OrderStatusService $statuses,
        private FinancialService $financials,
        private PromotionalOfferEngine $promotionalOffers,
    ) {}

    public function confirm(
        User $actor,
        Order $order,
        int $expectedVersion,
        ?string $idempotencyKey = null,
        ?string $note = null
    ): Order {
        Gate::forUser($actor)->authorize('orders.confirm');

        $payloadHash = hash('sha256', json_encode(['op' => 'confirm', 'order_id' => $order->id, 'note' => $note], JSON_THROW_ON_ERROR));

        return $this->runIdempotent($order->id, 'confirm', $idempotencyKey, $payloadHash, $actor, function () use ($actor, $order, $expectedVersion, $note) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertVersion($locked, $expectedVersion);

            $currentSemantics = $this->semanticsFor($locked->status);
            if (in_array($currentSemantics, ['canceled', 'no_agreement'], true)) {
                throw ValidationException::withMessages([
                    'status' => __('order.workflow.use_reconfirm_after_cancel'),
                ]);
            }

            if ($currentSemantics === 'confirmed' || $currentSemantics === 'delivered') {
                throw ValidationException::withMessages([
                    'status' => __('order.workflow.already_confirmed'),
                ]);
            }

            $items = $locked->items()->orderBy('id')->lockForUpdate()->get();
            $variants = $this->lockVariantsForItems($items);

            $this->validateStockAvailability($items, $variants, fn (OrderItem $item) => max(0, $item->quantity - $item->confirmed_quantity));

            foreach ($items as $item) {
                $needed = max(0, $item->quantity - $item->confirmed_quantity);
                if ($needed <= 0) {
                    continue;
                }
                $variant = $variants->get($item->variant_id);
                $this->inventory->deductForOrder(
                    $actor,
                    $variant,
                    $needed,
                    "Order {$locked->order_number} confirmation",
                    "order:{$locked->id}:confirm:v{$locked->version}:item:{$item->id}",
                    $locked->id,
                    $item->id,
                    'order_deduction'
                );
                $item->update(['confirmed_quantity' => $item->confirmed_quantity + $needed]);
            }

            $previousStatus = $locked->status;
            $newVersion = $locked->version + 1;
            $locked->update([
                'status' => 'confirmed',
                'version' => $newVersion,
                'responsible_employee_id' => $actor->id,
                'confirmed_by' => $actor->id,
                'confirmed_at' => $locked->confirmed_at ?? now(),
            ]);

            $this->recordHistory($locked, $actor, 'confirmed', 'order_confirmed', [
                'from_status' => $previousStatus,
                'to_status' => 'confirmed',
            ], $note, $newVersion, "confirm:{$locked->id}:v{$newVersion}");

            if ($note !== null && trim($note) !== '') {
                OrderNote::create(['order_id' => $locked->id, 'author_id' => $actor->id, 'note' => trim($note)]);
            }

            app(LoyaltyPointsService::class)->evaluateOrderForAward($locked, $actor);

            DB::afterCommit(fn () => OrderWorkflowUpdated::dispatch($locked->id, 'order_confirmed', $actor->id));

            return $locked->fresh(['items', 'histories.actor', 'notes.author']);
        });
    }

    public function transitionStatus(
        User $actor,
        Order $order,
        string $targetCode,
        int $expectedVersion,
        ?string $reason = null,
        array $restorationQuantities = [],
        array $discrepancyReasons = [],
        ?string $idempotencyKey = null
    ): Order {
        $targetStatus = OrderStatus::where('code', $targetCode)->whereNull('deleted_at')->first();
        if ($targetStatus === null) {
            throw ValidationException::withMessages(['status' => __('order.workflow.invalid_status')]);
        }

        if ($targetStatus->fulfillment_semantics === 'canceled' || $targetStatus->fulfillment_semantics === 'no_agreement') {
            return $this->cancel($actor, $order, (string) $reason, $expectedVersion, $targetCode, $restorationQuantities, $discrepancyReasons, $idempotencyKey);
        }

        $currentSemantics = $this->semanticsFor($order->status);
        if (in_array($currentSemantics, ['pending', 'follow_up'], true) && $targetStatus->fulfillment_semantics === 'confirmed') {
            $confirmed = $this->confirm($actor, $order, $expectedVersion, $idempotencyKey, $reason);
            if ($targetCode !== 'confirmed') {
                return $this->transitionStatus($actor, $confirmed, $targetCode, $confirmed->version, $reason);
            }

            return $confirmed;
        }

        Gate::forUser($actor)->authorize('orders.change_tracking');

        if (in_array($currentSemantics, ['canceled', 'no_agreement'], true)) {
            Gate::forUser($actor)->authorize('orders.reverse_status');
            if ($targetStatus->fulfillment_semantics === 'confirmed') {
                return $this->reconfirm($actor, $order, (string) $reason, $expectedVersion, $idempotencyKey);
            }
        }

        $payloadHash = hash('sha256', json_encode(['op' => 'transition', 'target' => $targetCode, 'reason' => $reason], JSON_THROW_ON_ERROR));

        return $this->runIdempotent($order->id, "transition:{$targetCode}", $idempotencyKey, $payloadHash, $actor, function () use ($actor, $order, $targetStatus, $expectedVersion, $reason, $currentSemantics) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertVersion($locked, $expectedVersion);

            if ($targetStatus->fulfillment_semantics === 'delivered') {
                if (! in_array($currentSemantics, ['confirmed', 'delivered'], true)) {
                    throw ValidationException::withMessages(['status' => __('order.workflow.must_confirm_before_delivery')]);
                }

                $unconfirmedLine = $locked->items()->whereColumn('confirmed_quantity', '<', 'quantity')->exists();
                if ($unconfirmedLine) {
                    throw ValidationException::withMessages(['status' => __('order.workflow.must_confirm_before_delivery')]);
                }
            }

            $previousStatus = $locked->status;
            $newVersion = $locked->version + 1;

            $updates = [
                'status' => $targetStatus->code,
                'version' => $newVersion,
                'responsible_employee_id' => $actor->id,
            ];

            if ($targetStatus->fulfillment_semantics === 'delivered' && $locked->delivered_at === null) {
                $updates['delivered_at'] = now();
            }

            $locked->update($updates);

            if ($targetStatus->fulfillment_semantics === 'delivered') {
                $this->evaluateCouponsForOrder($locked, true, $actor);
                $this->promotionalOffers->consumeForOrder($locked, $locked->payment_status === 'paid', true, $actor);
            } elseif ($currentSemantics === 'delivered' && $targetStatus->fulfillment_semantics !== 'delivered') {
                Gate::forUser($actor)->authorize('orders.reverse_status');
                $this->returnCouponsToReserved($locked, $actor);
                $this->promotionalOffers->returnToReservedForOrder($locked, $actor);
            }

            $this->recordHistory($locked, $actor, $targetStatus->code, 'status_changed', [
                'from_status' => $previousStatus,
                'to_status' => $targetStatus->code,
            ], $reason, $newVersion);

            if (in_array($targetStatus->fulfillment_semantics, ['confirmed', 'delivered'], true)) {
                app(LoyaltyPointsService::class)->evaluateOrderForAward($locked, $actor);
            }

            DB::afterCommit(fn () => OrderWorkflowUpdated::dispatch($locked->id, 'status_changed', $actor->id, ['status' => $targetStatus->code]));

            return $locked->fresh(['items', 'histories.actor']);
        });
    }

    public function cancel(
        User $actor,
        Order $order,
        string $reason,
        int $expectedVersion,
        string $targetCode = 'canceled',
        array $restorationQuantities = [],
        array $discrepancyReasons = [],
        ?string $idempotencyKey = null
    ): Order {
        Gate::forUser($actor)->authorize('orders.cancel');

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('order.workflow.reason_required')]);
        }

        if (! in_array($targetCode, ['canceled', 'no_agreement'], true)) {
            $statusModel = OrderStatus::where('code', $targetCode)->first();
            if ($statusModel === null || ! in_array($statusModel->fulfillment_semantics, ['canceled', 'no_agreement'], true)) {
                throw ValidationException::withMessages(['status' => __('order.workflow.invalid_status')]);
            }
        }

        $payloadHash = hash('sha256', json_encode([
            'op' => 'cancel',
            'target' => $targetCode,
            'reason' => trim($reason),
            'restoration' => $restorationQuantities,
        ], JSON_THROW_ON_ERROR));

        return $this->runIdempotent($order->id, 'cancel', $idempotencyKey, $payloadHash, $actor, function () use ($actor, $order, $reason, $expectedVersion, $targetCode, $restorationQuantities, $discrepancyReasons) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertVersion($locked, $expectedVersion);

            $currentSemantics = $this->semanticsFor($locked->status);
            if (in_array($currentSemantics, ['canceled', 'no_agreement'], true)) {
                throw ValidationException::withMessages(['status' => __('order.workflow.already_canceled')]);
            }

            $items = $locked->items()->orderBy('id')->lockForUpdate()->get();
            $variants = $this->lockVariantsForItems($items);

            $hasConfirmedStock = $items->contains(fn (OrderItem $i) => $i->confirmed_quantity > 0);
            if ($hasConfirmedStock && array_key_exists('has_review', $restorationQuantities) === false && $restorationQuantities === []) {
                // Default to full restoration when caller passes empty array? No: if any item has confirmed_quantity > 0, restore confirmed_quantity unless overridden.
            }

            $restorationSummary = [];
            foreach ($items as $item) {
                $deducted = $item->confirmed_quantity;
                if ($deducted <= 0) {
                    continue;
                }

                $actualRestore = array_key_exists($item->id, $restorationQuantities)
                    ? (int) $restorationQuantities[$item->id]
                    : $deducted;

                if ($actualRestore < 0 || $actualRestore > $deducted) {
                    throw ValidationException::withMessages([
                        "restoration_quantities.{$item->id}" => __('order.workflow.invalid_restoration_quantity', [
                            'max' => $deducted,
                        ]),
                    ]);
                }

                if ($actualRestore !== $deducted) {
                    Gate::forUser($actor)->authorize('stock.review_returns');
                    $diffReason = trim((string) ($discrepancyReasons[$item->id] ?? ''));
                    if ($diffReason === '') {
                        throw ValidationException::withMessages([
                            "discrepancy_reasons.{$item->id}" => __('order.workflow.discrepancy_reason_required'),
                        ]);
                    }
                }

                if ($actualRestore > 0) {
                    $variant = $variants->get($item->variant_id);
                    $moveReason = $actualRestore === $deducted
                        ? "Order {$locked->order_number} {$targetCode}: {$reason}"
                        : "Order {$locked->order_number} {$targetCode} partial return ({$discrepancyReasons[$item->id]})";

                    $this->inventory->restoreForOrder(
                        $actor,
                        $variant,
                        $actualRestore,
                        $moveReason,
                        "order:{$locked->id}:cancel:v{$locked->version}:item:{$item->id}",
                        $locked->id,
                        $item->id,
                        'order_cancellation_restoration'
                    );
                }

                $item->update(['confirmed_quantity' => $deducted - $actualRestore]);
                $restorationSummary[] = [
                    'item_id' => $item->id,
                    'suggested' => $deducted,
                    'restored' => $actualRestore,
                    'remaining_unreturned' => $deducted - $actualRestore,
                ];
            }

            $reservations = CouponReservation::where('order_reference', $locked->order_number)
                ->whereIn('state', ['reserved', 'consumed'])
                ->get();

            foreach ($reservations as $reservation) {
                if ($reservation->state === 'consumed') {
                    $reservation = $this->coupons->returnToReserved($reservation, $actor);
                }
                $this->coupons->release($reservation, "Order {$targetCode}: {$reason}", $actor);
            }

            $this->promotionalOffers->releaseForOrder($locked, "Order {$targetCode}: {$reason}", $actor);

            $previousStatus = $locked->status;
            $newVersion = $locked->version + 1;
            $needsFinancialReview = $locked->paid_amount_agorot > 0 || $locked->requires_financial_review;

            $locked->update([
                'status' => $targetCode,
                'version' => $newVersion,
                'responsible_employee_id' => $actor->id,
                'canceled_by' => $actor->id,
                'canceled_at' => now(),
                'cancellation_reason' => trim($reason),
                'requires_financial_review' => $needsFinancialReview,
                'financial_review_reason' => $locked->paid_amount_agorot > 0
                    ? ($locked->financial_review_reason ?? "Canceled with paid amount: {$reason}")
                    : $locked->financial_review_reason,
            ]);

            $this->recordHistory($locked, $actor, $targetCode, 'order_canceled', [
                'from_status' => $previousStatus,
                'to_status' => $targetCode,
                'restoration' => $restorationSummary,
                'financial_review_flagged' => $needsFinancialReview,
            ], $reason, $newVersion, "cancel:{$locked->id}:v{$newVersion}");

            $this->financials->syncOrderFinancials($locked, $actor);
            app(LoyaltyPointsService::class)->reverseForCancellation($locked, $actor, $reason);

            DB::afterCommit(fn () => OrderWorkflowUpdated::dispatch($locked->id, 'order_canceled', $actor->id, ['status' => $targetCode]));

            return $locked->fresh(['items', 'histories.actor', 'inventoryMovements']);
        });
    }

    public function reconfirm(
        User $actor,
        Order $order,
        string $reason,
        int $expectedVersion,
        ?string $idempotencyKey = null,
        bool $dropReleasedCoupons = false
    ): Order {
        Gate::forUser($actor)->authorize('orders.reverse_status');
        Gate::forUser($actor)->authorize('orders.confirm');

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('order.workflow.reason_required')]);
        }

        $payloadHash = hash('sha256', json_encode(['op' => 'reconfirm', 'reason' => trim($reason), 'drop_released_coupons' => $dropReleasedCoupons], JSON_THROW_ON_ERROR));

        return $this->runIdempotent($order->id, 'reconfirm', $idempotencyKey, $payloadHash, $actor, function () use ($actor, $order, $reason, $expectedVersion, $dropReleasedCoupons) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertVersion($locked, $expectedVersion);

            $currentSemantics = $this->semanticsFor($locked->status);
            if (! in_array($currentSemantics, ['canceled', 'no_agreement'], true)) {
                throw ValidationException::withMessages(['status' => __('order.workflow.not_canceled')]);
            }

            $previousTotal = $locked->final_total_agorot;
            $hasReleasedPromos = ! empty($locked->promotional_offers_snapshot);
            if ($locked->merchandise_coupon_discount_agorot + $locked->delivery_coupon_discount_agorot > 0 || $hasReleasedPromos) {
                if (! $dropReleasedCoupons) {
                    throw ValidationException::withMessages(['status' => __('corrections.review_reconfirmation')]);
                }
                Gate::forUser($actor)->authorize('orders.edit_lines');
                if ($hasReleasedPromos) {
                    $locked->items()->where('line_type', 'gift')->delete();
                    foreach ($locked->items()->where('line_type', 'standard')->get() as $sItem) {
                        $baseSub = $sItem->final_unit_price_agorot * $sItem->quantity;
                        $sItem->update([
                            'promotional_offer_id' => null,
                            'promotional_offer_discount_agorot' => 0,
                            'promotional_offer_snapshot' => null,
                            'line_subtotal_agorot' => $baseSub,
                            'final_line_total_agorot' => max(0, $baseSub - $sItem->coupon_discount_agorot),
                        ]);
                    }
                    $locked->update([
                        'promotional_offer_discount_agorot' => 0,
                        'promotional_offers_snapshot' => null,
                    ]);
                }
                [$merchandise, $delivery] = $this->coupons->recalculateReserved(
                    $locked, $actor, $locked->phone_normalized, $locked->delivery_fee_agorot, $locked->delivery_region_snapshot['identifier']
                );
                $locked->update([
                    'merchandise_coupon_discount_agorot' => $merchandise,
                    'delivery_coupon_discount_agorot' => $delivery,
                    'final_total_agorot' => $locked->items()->sum('final_line_total_agorot') + $locked->delivery_fee_agorot - $delivery,
                ]);
            }
            $items = $locked->items()->orderBy('id')->lockForUpdate()->get();
            $variants = $this->lockVariantsForItems($items);

            $this->validateStockAvailability($items, $variants, fn (OrderItem $item) => max(0, $item->quantity - $item->confirmed_quantity));

            $deductedSummary = [];
            foreach ($items as $item) {
                $needed = max(0, $item->quantity - $item->confirmed_quantity);
                if ($needed > 0) {
                    $variant = $variants->get($item->variant_id);
                    $this->inventory->deductForOrder(
                        $actor,
                        $variant,
                        $needed,
                        "Order {$locked->order_number} reconfirmation: {$reason}",
                        "order:{$locked->id}:reconfirm:v{$locked->version}:item:{$item->id}",
                        $locked->id,
                        $item->id,
                        'order_reconfirmation_deduction'
                    );
                    $item->update(['confirmed_quantity' => $item->confirmed_quantity + $needed]);
                }
                $deductedSummary[] = ['item_id' => $item->id, 'deducted' => $needed, 'confirmed_quantity' => $item->confirmed_quantity];
            }

            $previousStatus = $locked->status;
            $newVersion = $locked->version + 1;
            $locked->update([
                'status' => 'confirmed',
                'version' => $newVersion,
                'responsible_employee_id' => $actor->id,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);

            $this->recordHistory($locked, $actor, 'confirmed', 'order_reconfirmed', [
                'from_status' => $previousStatus,
                'to_status' => 'confirmed',
                'deductions' => $deductedSummary,
                'previous_total_agorot' => $previousTotal,
                'new_total_agorot' => $locked->final_total_agorot,
            ], $reason, $newVersion, "reconfirm:{$locked->id}:v{$newVersion}");

            $this->financials->syncOrderFinancials($locked, $actor);
            DB::afterCommit(fn () => OrderWorkflowUpdated::dispatch($locked->id, 'order_reconfirmed', $actor->id));

            return $locked->fresh(['items', 'histories.actor']);
        });
    }

    public function recordContact(
        User $actor,
        Order $order,
        string $contactStatus,
        ?string $note,
        ?string $reason,
        int $expectedVersion
    ): Order {
        Gate::forUser($actor)->authorize('orders.change_tracking');

        if (! in_array($contactStatus, ['contacted', 'no_response', 'awaiting_response', 'changes_requested', 'no_agreement'], true)) {
            throw ValidationException::withMessages(['contact_status' => __('order.workflow.invalid_contact_status')]);
        }

        if ($contactStatus === 'no_agreement') {
            return $this->cancel($actor, $order, (string) $reason, $expectedVersion, 'no_agreement');
        }

        return DB::transaction(function () use ($actor, $order, $contactStatus, $note, $expectedVersion) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertVersion($locked, $expectedVersion);

            $newVersion = $locked->version + 1;
            $updates = [
                'contact_status' => $contactStatus,
                'last_contacted_at' => now(),
                'last_contacted_by' => $actor->id,
                'responsible_employee_id' => $actor->id,
                'version' => $newVersion,
            ];

            if ($contactStatus === 'changes_requested') {
                $updates['needs_attention'] = true;
                $updates['attention_reason'] = $note ? mb_substr(trim($note), 0, 255) : 'Customer requested changes';
            }

            $locked->update($updates);

            if ($note !== null && trim($note) !== '') {
                OrderNote::create(['order_id' => $locked->id, 'author_id' => $actor->id, 'note' => trim($note)]);
            }

            $this->recordHistory($locked, $actor, $locked->status, 'contact_recorded', [
                'contact_status' => $contactStatus,
            ], $note, $newVersion);

            return $locked->fresh(['histories.actor', 'notes.author']);
        });
    }

    public function addNote(User $actor, Order $order, string $note): OrderNote
    {
        Gate::forUser($actor)->authorize('orders.view');

        return DB::transaction(function () use ($actor, $order, $note) {
            $created = OrderNote::create([
                'order_id' => $order->id,
                'author_id' => $actor->id,
                'note' => trim($note),
            ]);

            $this->recordHistory($order, $actor, $order->status, 'internal_note_added', [
                'note_id' => $created->id,
            ], trim($note), $order->version);

            return $created;
        });
    }

    public function requestFinancialReview(User $actor, Order $order, string $reason, int $expectedVersion): Order
    {
        Gate::forUser($actor)->authorize('refunds.request');

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('order.workflow.reason_required')]);
        }

        return DB::transaction(function () use ($actor, $order, $reason, $expectedVersion) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertVersion($locked, $expectedVersion);

            $newVersion = $locked->version + 1;
            $locked->update([
                'requires_financial_review' => true,
                'financial_review_reason' => trim($reason),
                'financial_review_requested_by' => $actor->id,
                'financial_review_requested_at' => now(),
                'version' => $newVersion,
            ]);

            $this->recordHistory($locked, $actor, $locked->status, 'financial_review_requested', [
                'requires_financial_review' => true,
            ], $reason, $newVersion);

            DB::afterCommit(fn () => OrderWorkflowUpdated::dispatch($locked->id, 'financial_review_requested', $actor->id));

            return $locked->fresh(['histories.actor']);
        });
    }

    public function assertVersion(Order $order, int $expectedVersion): void
    {
        if ($order->version !== $expectedVersion) {
            throw new ConflictHttpException(__('order.workflow.stale_order'));
        }
    }

    public function semanticsFor(string $statusCode): string
    {
        if (app()->bound('request')) {
            $map = request()->attributes->get('__bw_order_status_semantics');
            if (! is_array($map)) {
                $map = OrderStatus::withTrashed()->pluck('fulfillment_semantics', 'code')->all();
                request()->attributes->set('__bw_order_status_semantics', $map);
            }
            if (array_key_exists($statusCode, $map)) {
                return $map[$statusCode] ?? 'pending';
            }
        }

        return OrderStatus::withTrashed()->where('code', $statusCode)->value('fulfillment_semantics') ?? 'pending';
    }

    public function recordHistory(
        Order $order,
        ?User $actor,
        string $statusCode,
        string $action,
        array $changes,
        ?string $reason = null,
        ?int $revision = null,
        ?string $operationRef = null
    ): OrderHistory {
        return OrderHistory::create([
            'order_id' => $order->id,
            'actor_id' => $actor?->id,
            'status' => $statusCode,
            'status_label' => $this->statuses->labelForCode($statusCode),
            'action' => $action,
            'changes' => $changes,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'order_revision' => $revision ?? $order->version,
            'operation_reference' => $operationRef,
            'created_at' => now(),
        ]);
    }

    private function evaluateCouponsForOrder(Order $order, bool $delivered, User $actor): void
    {
        $fullyPaid = $order->payment_status === 'paid';
        if (! $fullyPaid || ! $delivered) {
            return;
        }

        $reservations = CouponReservation::where('order_reference', $order->order_number)
            ->where('state', 'reserved')
            ->get();

        foreach ($reservations as $reservation) {
            $this->coupons->consume($reservation, $fullyPaid, $delivered, $actor);
        }
    }

    private function returnCouponsToReserved(Order $order, User $actor): void
    {
        $reservations = CouponReservation::where('order_reference', $order->order_number)
            ->where('state', 'consumed')
            ->get();

        foreach ($reservations as $reservation) {
            $this->coupons->returnToReserved($reservation, $actor);
        }
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return Collection<int, ProductVariant>
     */
    private function lockVariantsForItems($items)
    {
        $ids = $items->pluck('variant_id')->filter()->unique()->sort()->values()->all();
        if ($ids === []) {
            return collect();
        }

        return ProductVariant::withTrashed()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @param  Collection<int, ProductVariant>  $variants
     */
    private function validateStockAvailability($items, $variants, callable $neededCallback): void
    {
        $errors = [];
        $neededByVariant = [];
        $itemsByVariant = [];

        foreach ($items as $item) {
            $needed = $neededCallback($item);
            if ($needed <= 0) {
                continue;
            }
            $vid = (int) $item->variant_id;
            $neededByVariant[$vid] = ($neededByVariant[$vid] ?? 0) + $needed;
            $itemsByVariant[$vid][] = $item;
        }

        foreach ($neededByVariant as $vid => $totalNeeded) {
            $variant = $variants->get($vid);
            $available = $variant ? $variant->stock_quantity : 0;

            if ($variant === null || $variant->trashed() || $available < $totalNeeded) {
                $firstItem = $itemsByVariant[$vid][0];
                $errors["lines.{$firstItem->id}"] = __('order.workflow.insufficient_stock', [
                    'product' => $firstItem->product_name,
                    'variant' => $firstItem->variant_name,
                    'requested' => $totalNeeded,
                    'available' => $available,
                ]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function runIdempotent(
        int $orderId,
        string $operationType,
        ?string $idempotencyKey,
        string $payloadHash,
        User $actor,
        callable $callback
    ): Order {
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = OrderWorkflowOperation::where('order_id', $orderId)
                ->where('operation_type', $operationType)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw new ConflictHttpException(__('order.workflow.idempotency_conflict'));
                }

                return Order::with(['items', 'histories.actor', 'notes.author'])->findOrFail($orderId);
            }
        }

        try {
            return DB::transaction(function () use ($orderId, $operationType, $idempotencyKey, $payloadHash, $actor, $callback) {
                if ($idempotencyKey !== null && $idempotencyKey !== '') {
                    $existing = OrderWorkflowOperation::where('order_id', $orderId)
                        ->where('operation_type', $operationType)
                        ->where('idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        if (! hash_equals($existing->payload_hash, $payloadHash)) {
                            throw new ConflictHttpException(__('order.workflow.idempotency_conflict'));
                        }

                        return Order::with(['items', 'histories.actor', 'notes.author'])->findOrFail($orderId);
                    }
                }

                /** @var Order $result */
                $result = $callback();

                if ($idempotencyKey !== null && $idempotencyKey !== '') {
                    OrderWorkflowOperation::create([
                        'order_id' => $orderId,
                        'operation_type' => $operationType,
                        'idempotency_key' => $idempotencyKey,
                        'payload_hash' => $payloadHash,
                        'actor_id' => $actor->id,
                        'result_payload' => ['version' => $result->version, 'status' => $result->status],
                        'created_at' => now(),
                    ]);
                }

                return $result;
            }, 5);
        } catch (QueryException $e) {
            if ($idempotencyKey !== null && $idempotencyKey !== '' && str_contains((string) $e->getCode(), '23000')) {
                $existing = OrderWorkflowOperation::where('order_id', $orderId)
                    ->where('operation_type', $operationType)
                    ->where('idempotency_key', $idempotencyKey)
                    ->firstOrFail();
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw new ConflictHttpException(__('order.workflow.idempotency_conflict'));
                }

                return Order::with(['items', 'histories.actor', 'notes.author'])->findOrFail($orderId);
            }

            throw $e;
        }
    }
}
