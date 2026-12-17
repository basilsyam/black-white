<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\RefundReview;
use App\Services\RefundService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RefundController extends Controller
{
    public function __construct(private RefundService $refunds) {}

    public function requestReview(Request $request, Order $order)
    {
        $data = $request->validate([
            'requested_amount' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $review = $this->refunds->requestReview($request->user(), $order, $data);

        return $request->expectsJson()
            ? response()->json(['review' => $review], 201)
            : redirect()->route('admin.orders.show', $order)->with('notice', __('financial.refund_requested_notice'));
    }

    public function decide(Request $request, RefundReview $review)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'approved_amount' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $decided = $this->refunds->decideReview(
            $request->user(),
            $review,
            $data['decision'],
            $data['approved_amount'] ?? null,
            $data['decision_notes'] ?? null
        );

        return $request->expectsJson()
            ? response()->json(['review' => $decided])
            : redirect()->route('admin.orders.show', $review->order_id)->with('notice', __('financial.refund_decided_notice'));
    }

    public function complete(Request $request, RefundReview $review)
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(OrderPayment::METHODS)],
            'transfer_account_id' => ['nullable', 'integer'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'refunded_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $refund = $this->refunds->completeRefund($request->user(), $review, $data);

        return $request->expectsJson()
            ? response()->json(['refund' => $refund], 201)
            : redirect()->route('admin.orders.show', $review->order_id)->with('notice', __('financial.refund_completed_notice'));
    }

    public function correct(Request $request, OrderRefund $refund)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'method' => ['required', Rule::in(OrderPayment::METHODS)],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $updated = $this->refunds->correctRefundRecord($request->user(), $refund, $data, (int) $data['version']);

        return $request->expectsJson()
            ? response()->json(['refund' => $updated])
            : redirect()->route('admin.orders.show', $refund->order_id)->with('notice', __('financial.refund_corrected_notice'));
    }
}
