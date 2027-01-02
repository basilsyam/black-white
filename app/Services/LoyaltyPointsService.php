<?php

namespace App\Services;

use App\Models\LoyaltyAccount;
use App\Models\LoyaltyPeriodLog;
use App\Models\LoyaltyPointMovement;
use App\Models\LoyaltySetting;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\OrderStatus;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoyaltyPointsService
{
    public function settings(): LoyaltySetting
    {
        return LoyaltySetting::current();
    }

    public function isVisibleForUser(?User $user): bool
    {
        if (! $user || $user->isStaff()) {
            return false;
        }

        $audience = $this->resolveUserAudience($user);
        if ($audience === null) {
            return false;
        }

        return $this->settings()->isVisibleForAudience($audience);
    }

    public function resolveUserAudience(?User $user): ?string
    {
        if (! $user || $user->isStaff()) {
            return null;
        }

        if ($user->isApprovedMerchant()) {
            return 'wholesale';
        }

        if ($user->isCustomer()) {
            return 'retail';
        }

        return null;
    }

    public function resolveOrderUser(Order $order): ?User
    {
        if ($order->wholesale_account_id !== null) {
            $merchant = User::find($order->wholesale_account_id);
            if ($merchant && $merchant->isApprovedMerchant()) {
                return $merchant;
            }

            return null;
        }

        if ($order->customer_user_id !== null) {
            $customer = User::find($order->customer_user_id);
            if ($customer && ($customer->isCustomer() || $customer->isApprovedMerchant())) {
                return $customer;
            }
        }

        return null;
    }

    public function eligibleMerchandiseAgorot(Order $order): int
    {
        $netDeliveryAgorot = max(
            0,
            (int) $order->delivery_fee_agorot - (int) $order->delivery_coupon_discount_agorot
        );

        return max(0, (int) $order->final_total_agorot - $netDeliveryAgorot);
    }

    public function calculatePointsFromAgorot(int $agorot, ?LoyaltySetting $setting = null): int
    {
        if ($agorot <= 0) {
            return 0;
        }

        $rate = max(1, (int) (($setting ?? $this->settings())->points_per_ils ?? 1));

        return intdiv($agorot * $rate, 100);
    }

    public function calculateEligiblePoints(Order $order, ?LoyaltySetting $setting = null): int
    {
        return $this->calculatePointsFromAgorot($this->eligibleMerchandiseAgorot($order), $setting);
    }

    public function isOrderWithinActivePeriod(Order $order, ?LoyaltySetting $setting = null): bool
    {
        $setting ??= $this->settings();
        if (! $setting->enabled || $setting->activated_at === null) {
            return false;
        }

        $orderTimestamp = $order->submitted_at ?? $order->created_at;
        if ($orderTimestamp === null) {
            return false;
        }

        return $orderTimestamp->greaterThanOrEqualTo($setting->activated_at);
    }

    public function isOrderConfirmedAndPaid(Order $order): bool
    {
        $semantics = OrderStatus::withTrashed()
            ->where('code', $order->status)
            ->value('fulfillment_semantics') ?? 'pending';

        if (! in_array($semantics, ['confirmed', 'delivered'], true)) {
            return false;
        }

        if ($order->payment_status !== 'paid') {
            return false;
        }

        if ((int) $order->final_total_agorot > 0 && (int) $order->paid_amount_agorot < (int) $order->final_total_agorot) {
            return false;
        }

        return true;
    }

    public function netAwardedPointsForOrder(int $orderId): int
    {
        return (int) LoyaltyPointMovement::query()
            ->where('order_id', $orderId)
            ->whereIn('movement_type', [
                'earn',
                'order_edit_add',
                'order_edit_reversal',
                'refund_reversal',
                'cancellation_reversal',
            ])
            ->sum('points_delta')
            + (int) LoyaltyPointMovement::query()
                ->where('order_id', $orderId)
                ->whereIn('movement_type', [
                    'order_edit_reversal',
                    'refund_reversal',
                    'cancellation_reversal',
                ])
                ->where('settlement_delta', '>', 0)
                ->sum(DB::raw('0'))
            + (int) $this->recoupedOnOrderEarn($orderId);
    }

    private function recoupedOnOrderEarn(int $orderId): int
    {
        return abs((int) LoyaltyPointMovement::query()
            ->where('order_id', $orderId)
            ->whereIn('movement_type', ['earn', 'order_edit_add'])
            ->where('settlement_delta', '<', 0)
            ->sum('settlement_delta'));
    }

    public function evaluateOrderForAward(Order $order, ?User $actor = null): ?LoyaltyPointMovement
    {
        $setting = $this->settings();
        if (! $this->isOrderWithinActivePeriod($order, $setting)) {
            return null;
        }

        if (! $this->isOrderConfirmedAndPaid($order)) {
            return null;
        }

        $user = $this->resolveOrderUser($order);
        if (! $user) {
            return null;
        }

        $points = $this->calculateEligiblePoints($order, $setting);
        if ($points <= 0) {
            return null;
        }

        $idempotencyKey = "order:{$order->id}:earn";
        $audience = $this->resolveUserAudience($user) ?? ($order->customer_audience === 'wholesale' ? 'wholesale' : 'retail');

        return $this->applyMovement(
            user: $user,
            audience: $audience,
            movementType: 'earn',
            pointsDelta: $points,
            idempotencyKey: $idempotencyKey,
            order: $order,
            eligibleAmountAgorot: $this->eligibleMerchandiseAgorot($order),
            reason: __('loyalty.reasons.order_earned', ['order' => $order->order_number]),
            reference: $order->order_number,
            actor: $actor,
            actorType: 'system',
        );
    }

    public function reverseForCancellation(Order $order, ?User $actor = null, ?string $reason = null): ?LoyaltyPointMovement
    {
        $user = $this->resolveOrderUser($order);
        if (! $user) {
            return null;
        }

        $remainingAwarded = $this->remainingAwardedPoints($order->id);
        if ($remainingAwarded <= 0) {
            return null;
        }

        $audience = $this->resolveUserAudience($user) ?? 'retail';

        return $this->applyMovement(
            user: $user,
            audience: $audience,
            movementType: 'cancellation_reversal',
            pointsDelta: -$remainingAwarded,
            idempotencyKey: "order:{$order->id}:cancel_reversal",
            order: $order,
            eligibleAmountAgorot: $this->eligibleMerchandiseAgorot($order),
            reason: $reason ?: __('loyalty.reasons.order_canceled', ['order' => $order->order_number]),
            reference: $order->order_number,
            actor: $actor,
            actorType: $actor ? 'admin' : 'system',
        );
    }

    public function reverseForRefund(Order $order, OrderRefund $refund, ?User $actor = null): ?LoyaltyPointMovement
    {
        $user = $this->resolveOrderUser($order);
        if (! $user) {
            return null;
        }

        $remainingAwarded = $this->remainingAwardedPoints($order->id);
        if ($remainingAwarded <= 0) {
            return null;
        }

        $setting = $this->settings();
        $eligibleMerchandise = $this->eligibleMerchandiseAgorot($order);
        if ($refund->classification === 'full' || (int) $refund->amount_agorot >= (int) $order->final_total_agorot) {
            $toReverse = $remainingAwarded;
        } else {
            $remainingMerchandise = max(0, $eligibleMerchandise - (int) $refund->amount_agorot);
            $targetPoints = $this->calculatePointsFromAgorot($remainingMerchandise, $setting);
            $toReverse = max(0, $remainingAwarded - $targetPoints);
        }

        if ($toReverse <= 0) {
            return null;
        }

        $audience = $this->resolveUserAudience($user) ?? 'retail';

        return $this->applyMovement(
            user: $user,
            audience: $audience,
            movementType: 'refund_reversal',
            pointsDelta: -$toReverse,
            idempotencyKey: "order:{$order->id}:refund_reversal:{$refund->id}",
            order: $order,
            eligibleAmountAgorot: (int) $refund->amount_agorot,
            reason: __('loyalty.reasons.order_refunded', ['order' => $order->order_number, 'ref' => $refund->refund_reference]),
            reference: $refund->refund_reference,
            actor: $actor,
            actorType: $actor ? 'admin' : 'system',
        );
    }

    public function syncAfterOrderEdit(Order $order, ?User $actor = null): ?LoyaltyPointMovement
    {
        $user = $this->resolveOrderUser($order);
        if (! $user) {
            return null;
        }

        $remainingAwarded = $this->remainingAwardedPoints($order->id);
        $setting = $this->settings();

        // If never awarded yet, check if it now qualifies
        if ($remainingAwarded === 0) {
            return $this->evaluateOrderForAward($order, $actor);
        }

        $expectedPoints = $this->calculateEligiblePoints($order, $setting);
        $delta = $expectedPoints - $remainingAwarded;
        if ($delta === 0) {
            return null;
        }

        $audience = $this->resolveUserAudience($user) ?? 'retail';

        if ($delta > 0) {
            if (! $this->isOrderWithinActivePeriod($order, $setting) || ! $this->isOrderConfirmedAndPaid($order)) {
                return null;
            }

            return $this->applyMovement(
                user: $user,
                audience: $audience,
                movementType: 'order_edit_add',
                pointsDelta: $delta,
                idempotencyKey: "order:{$order->id}:edit_v{$order->version}:add",
                order: $order,
                eligibleAmountAgorot: $this->eligibleMerchandiseAgorot($order),
                reason: __('loyalty.reasons.order_edited_add', ['order' => $order->order_number]),
                reference: $order->order_number,
                actor: $actor,
                actorType: $actor ? 'admin' : 'system',
            );
        }

        return $this->applyMovement(
            user: $user,
            audience: $audience,
            movementType: 'order_edit_reversal',
            pointsDelta: $delta,
            idempotencyKey: "order:{$order->id}:edit_v{$order->version}:rev",
            order: $order,
            eligibleAmountAgorot: $this->eligibleMerchandiseAgorot($order),
            reason: __('loyalty.reasons.order_edited_deduct', ['order' => $order->order_number]),
            reference: $order->order_number,
            actor: $actor,
            actorType: $actor ? 'admin' : 'system',
        );
    }

    public function manualAdjust(User $targetUser, string $type, int $points, string $reason, User $actor, ?string $idempotencyKey = null): LoyaltyPointMovement
    {
        if ($points <= 0) {
            throw ValidationException::withMessages(['points' => __('loyalty.validation.points_positive')]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => __('loyalty.validation.reason_required')]);
        }

        $audience = $this->resolveUserAudience($targetUser);
        if ($audience === null) {
            throw ValidationException::withMessages(['user' => __('loyalty.validation.ineligible_account')]);
        }

        $movementType = $type === 'deduct' ? 'manual_deduct' : 'manual_add';
        $delta = $type === 'deduct' ? -$points : $points;

        return $this->applyMovement(
            user: $targetUser,
            audience: $audience,
            movementType: $movementType,
            pointsDelta: $delta,
            idempotencyKey: $idempotencyKey,
            order: null,
            eligibleAmountAgorot: null,
            reason: $cleanReason,
            reference: null,
            actor: $actor,
            actorType: 'admin',
            allowSettlementShortfall: false,
        );
    }

    public function updateSettings(array $data, User $actor): LoyaltySetting
    {
        return DB::transaction(function () use ($data, $actor): LoyaltySetting {
            $setting = LoyaltySetting::query()->lockForUpdate()->first();
            if (! $setting) {
                $setting = LoyaltySetting::create([
                    'enabled' => false,
                    'activated_at' => null,
                    'show_retail' => true,
                    'show_wholesale' => false,
                    'points_per_ils' => 1,
                ]);
            }

            $wasEnabled = (bool) $setting->enabled;
            $newEnabled = array_key_exists('enabled', $data) ? (bool) $data['enabled'] : $wasEnabled;
            $newShowRetail = array_key_exists('show_retail', $data) ? (bool) $data['show_retail'] : (bool) $setting->show_retail;
            $newShowWholesale = array_key_exists('show_wholesale', $data) ? (bool) $data['show_wholesale'] : (bool) $setting->show_wholesale;

            $activatedAt = $setting->activated_at;
            if ($newEnabled && $activatedAt === null) {
                $activatedAt = now();
            }

            $setting->update([
                'enabled' => $newEnabled,
                'activated_at' => $activatedAt,
                'show_retail' => $newShowRetail,
                'show_wholesale' => $newShowWholesale,
                'updated_by' => $actor->id,
            ]);

            $action = 'visibility_changed';
            if (! $wasEnabled && $newEnabled) {
                $action = 'enabled';
            } elseif ($wasEnabled && ! $newEnabled) {
                $action = 'disabled';
            }

            LoyaltyPeriodLog::create([
                'action' => $action,
                'enabled' => $newEnabled,
                'show_retail' => $newShowRetail,
                'show_wholesale' => $newShowWholesale,
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            return $setting->refresh();
        });
    }

    public function ensureAccountForUser(User $user): ?LoyaltyAccount
    {
        $audience = $this->resolveUserAudience($user);
        if ($audience === null) {
            return null;
        }

        return LoyaltyAccount::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['audience' => $audience]
        );
    }

    private function remainingAwardedPoints(int $orderId): int
    {
        $credits = (int) LoyaltyPointMovement::query()
            ->where('order_id', $orderId)
            ->whereIn('movement_type', ['earn', 'order_edit_add'])
            ->selectRaw('COALESCE(SUM(points_delta + ABS(CASE WHEN settlement_delta < 0 THEN settlement_delta ELSE 0 END)), 0) as total')
            ->value('total');

        $reversals = (int) LoyaltyPointMovement::query()
            ->where('order_id', $orderId)
            ->whereIn('movement_type', ['order_edit_reversal', 'refund_reversal', 'cancellation_reversal'])
            ->selectRaw('COALESCE(SUM(ABS(points_delta) + CASE WHEN settlement_delta > 0 THEN settlement_delta ELSE 0 END), 0) as total')
            ->value('total');

        return max(0, $credits - $reversals);
    }

    private function applyMovement(
        User $user,
        string $audience,
        string $movementType,
        int $pointsDelta,
        ?string $idempotencyKey,
        ?Order $order,
        ?int $eligibleAmountAgorot,
        ?string $reason,
        ?string $reference,
        ?User $actor,
        string $actorType,
        bool $allowSettlementShortfall = true,
    ): LoyaltyPointMovement {
        try {
            return DB::transaction(function () use (
                $user,
                $audience,
                $movementType,
                $pointsDelta,
                $idempotencyKey,
                $order,
                $eligibleAmountAgorot,
                $reason,
                $reference,
                $actor,
                $actorType,
                $allowSettlementShortfall
            ): LoyaltyPointMovement {
                if ($idempotencyKey !== null) {
                    $existing = LoyaltyPointMovement::query()
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();
                    if ($existing !== null) {
                        return $existing;
                    }
                }

                $account = LoyaltyAccount::query()->where('user_id', $user->id)->lockForUpdate()->first();
                if (! $account) {
                    $account = LoyaltyAccount::create([
                        'user_id' => $user->id,
                        'audience' => $audience,
                    ]);
                    $account = LoyaltyAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                } elseif ($account->audience !== $audience) {
                    $account->update(['audience' => $audience]);
                }

                $before = (int) $account->balance_points;
                $settlementDelta = 0;
                $actualPointsDelta = $pointsDelta;

                if ($pointsDelta > 0) {
                    $pending = (int) $account->pending_settlement_points;
                    $recouped = min($pending, $pointsDelta);
                    $netCredit = $pointsDelta - $recouped;
                    $settlementDelta = -$recouped;
                    $actualPointsDelta = $netCredit;

                    $account->balance_points = $before + $netCredit;
                    $account->pending_settlement_points = $pending - $recouped;
                    $account->total_earned_points += $pointsDelta;
                } else {
                    $deductRequested = abs($pointsDelta);
                    if (! $allowSettlementShortfall && $deductRequested > $before) {
                        throw ValidationException::withMessages([
                            'points' => __('loyalty.validation.insufficient_balance', ['balance' => $before]),
                        ]);
                    }

                    $actualDeducted = min($before, $deductRequested);
                    $shortfall = $deductRequested - $actualDeducted;
                    $actualPointsDelta = -$actualDeducted;
                    $settlementDelta = $shortfall;

                    $account->balance_points = $before - $actualDeducted;
                    $account->pending_settlement_points += $shortfall;

                    if (in_array($movementType, ['refund_reversal', 'cancellation_reversal', 'order_edit_reversal'], true)) {
                        $account->total_reversed_points += $deductRequested;
                    } else {
                        $account->total_used_points += $actualDeducted;
                    }
                }

                $account->version += 1;
                $account->save();

                return LoyaltyPointMovement::create([
                    'loyalty_account_id' => $account->id,
                    'user_id' => $user->id,
                    'order_id' => $order?->id,
                    'movement_type' => $movementType,
                    'points_delta' => $actualPointsDelta,
                    'balance_before' => $before,
                    'balance_after' => (int) $account->balance_points,
                    'settlement_delta' => $settlementDelta,
                    'eligible_amount_agorot' => $eligibleAmountAgorot,
                    'reason' => $reason,
                    'reference' => $reference,
                    'actor_id' => $actor?->id,
                    'actor_type' => $actorType,
                    'idempotency_key' => $idempotencyKey,
                    'created_at' => now(),
                ]);
            });
        } catch (QueryException $e) {
            if ($idempotencyKey !== null && str_contains((string) $e->getCode(), '23000')) {
                $existing = LoyaltyPointMovement::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $e;
        }
    }
}
