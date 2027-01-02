<?php

namespace App\Services;

use App\Models\CouponReservation;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\OrderStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class FinancialService
{
    public function __construct(
        private CouponService $coupons,
        private PromotionalOfferEngine $promotionalOffers,
    ) {}

    /**
     * Authoritative financial summary for an order.
     *
     * @return array<string, mixed>
     */
    public function summary(Order $order): array
    {
        $grossReceived = (int) OrderPayment::where('order_id', $order->id)
            ->where('status', 'valid')
            ->sum('amount_agorot');

        $refunded = (int) OrderRefund::where('order_id', $order->id)
            ->sum('amount_agorot');

        $netReceived = max(0, $grossReceived - $refunded);

        $semantics = OrderStatus::withTrashed()->where('code', $order->status)->value('fulfillment_semantics') ?? 'pending';
        $isCanceledOrNoAgreement = in_array($semantics, ['canceled', 'no_agreement'], true);

        $orderTotal = (int) $order->final_total_agorot;
        $collectibleTotal = $isCanceledOrNoAgreement ? 0 : $orderTotal;

        $outstanding = max(0, $collectibleTotal - $netReceived);
        $excess = $isCanceledOrNoAgreement
            ? $netReceived
            : max(0, $netReceived - $collectibleTotal);

        if ($isCanceledOrNoAgreement) {
            $derivedPaymentStatus = $refunded > 0
                ? ($netReceived === 0 ? 'refunded' : 'partially_refunded')
                : ($grossReceived > 0 ? 'paid' : 'unpaid');
        } elseif ($collectibleTotal === 0) {
            $derivedPaymentStatus = 'paid';
        } elseif ($netReceived <= 0) {
            $derivedPaymentStatus = 'unpaid';
        } elseif ($netReceived < $collectibleTotal) {
            $derivedPaymentStatus = 'partial';
        } else {
            $derivedPaymentStatus = 'paid';
        }

        return [
            'order_total_agorot' => $orderTotal,
            'collectible_total_agorot' => $collectibleTotal,
            'gross_received_agorot' => $grossReceived,
            'refunded_agorot' => $refunded,
            'net_received_agorot' => $netReceived,
            'outstanding_agorot' => $outstanding,
            'excess_agorot' => $excess,
            'retained_agorot' => $isCanceledOrNoAgreement ? $netReceived : 0,
            'overpayment_detected' => ! $isCanceledOrNoAgreement && $netReceived > $collectibleTotal,
            'is_canceled_or_no_agreement' => $isCanceledOrNoAgreement,
            'derived_payment_status' => $derivedPaymentStatus,
        ];
    }

    /**
     * Synchronize derived financial fields on the order and reevaluate coupon lifecycle.
     */
    public function syncOrderFinancials(Order $order, ?User $actor = null): Order
    {
        $summary = $this->summary($order);
        $semantics = OrderStatus::withTrashed()->where('code', $order->status)->value('fulfillment_semantics') ?? 'pending';
        $isDelivered = $semantics === 'delivered';
        $isCanceled = in_array($semantics, ['canceled', 'no_agreement'], true);

        $needsReview = $order->requires_financial_review
            || ($isCanceled && $summary['net_received_agorot'] > 0)
            || ($summary['overpayment_detected'] && ! $isCanceled);

        $order->update([
            'paid_amount_agorot' => $summary['net_received_agorot'],
            'refunded_amount_agorot' => $summary['refunded_agorot'],
            'payment_status' => $summary['derived_payment_status'],
            'overpayment_detected' => $summary['overpayment_detected'],
            'requires_financial_review' => $needsReview,
            'financial_version' => ($order->financial_version ?? 1) + 1,
        ]);

        // Reevaluate coupon consumption/reservation based on actual full payment + delivery
        if (! $isCanceled) {
            $isFullyPaid = $summary['derived_payment_status'] === 'paid';
            $reservations = CouponReservation::where('order_reference', $order->order_number)
                ->whereIn('state', ['reserved', 'consumed'])
                ->get();

            foreach ($reservations as $reservation) {
                if ($isDelivered && $isFullyPaid && $reservation->state === 'reserved') {
                    $this->coupons->consume($reservation, true, true, $actor);
                } elseif ((! $isDelivered || ! $isFullyPaid) && $reservation->state === 'consumed') {
                    $this->coupons->returnToReserved($reservation, $actor);
                }
            }

            if ($isDelivered && $isFullyPaid) {
                $this->promotionalOffers->consumeForOrder($order, true, true, $actor);
            } else {
                $this->promotionalOffers->returnToReservedForOrder($order, $actor);
            }
        }

        $refreshed = $order->refresh();

        if (! $isCanceled) {
            app(LoyaltyPointsService::class)->evaluateOrderForAward($refreshed, $actor);
        }

        return $refreshed;
    }

    /**
     * Reusable cash-flow reporting query for Prompt 11.
     */
    public function paymentsReportingQuery(array $filters = []): Builder
    {
        $query = OrderPayment::query()
            ->with(['order', 'transferAccount', 'recorder'])
            ->where('status', 'valid');

        if (! empty($filters['date_from'])) {
            $query->whereDate('paid_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('paid_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['method'])) {
            $query->where('method', $filters['method']);
        }
        if (! empty($filters['transfer_account_id'])) {
            $query->where('transfer_account_id', (int) $filters['transfer_account_id']);
        }
        if (! empty($filters['recorded_by'])) {
            $query->where('recorded_by', (int) $filters['recorded_by']);
        }
        if (! empty($filters['order_number'])) {
            $num = trim((string) $filters['order_number']);
            $query->whereHas('order', fn (Builder $o) => $o->whereLike('order_number', "%{$num}%"));
        }

        return $query->latest('paid_at');
    }

    /**
     * @return array<string, mixed>
     */
    public function reportingAggregates(array $filters = []): array
    {
        $paymentRow = $this->paymentsReportingQuery($filters)
            ->setEagerLoads([])
            ->reorder()
            ->selectRaw("COALESCE(SUM(amount_agorot), 0) as gross, COALESCE(SUM(CASE WHEN method = 'cash' THEN amount_agorot ELSE 0 END), 0) as cash_total, COALESCE(SUM(CASE WHEN method = 'transfer' THEN amount_agorot ELSE 0 END), 0) as transfer_total")
            ->first();

        $gross = (int) ($paymentRow->gross ?? 0);
        $cash = (int) ($paymentRow->cash_total ?? 0);
        $transfer = (int) ($paymentRow->transfer_total ?? 0);

        $refundsQuery = OrderRefund::query();
        if (! empty($filters['date_from'])) {
            $refundsQuery->whereDate('refunded_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $refundsQuery->whereDate('refunded_at', '<=', $filters['date_to']);
        }
        $refunded = (int) $refundsQuery->sum('amount_agorot');

        return [
            'gross_received_agorot' => $gross,
            'cash_received_agorot' => $cash,
            'transfer_received_agorot' => $transfer,
            'refunded_agorot' => $refunded,
            'net_received_agorot' => max(0, $gross - $refunded),
        ];
    }
}
