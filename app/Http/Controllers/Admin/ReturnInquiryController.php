<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderReturnInquiry;
use App\Models\OrderReturnInquiryItem;
use App\Services\ReturnInquiryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReturnInquiryController extends Controller
{
    public function __construct(private ReturnInquiryService $inquiries) {}

    public function store(Request $request, Order $order)
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'request_type' => ['required', Rule::in(['return', 'exchange', 'defect', 'error'])],
            'reason_category' => ['nullable', Rule::in(['change_of_mind', 'defect', 'store_error'])],
            'unopened_confirmed' => ['nullable', 'boolean'],
            'description' => ['required', 'string', 'min:3', 'max:1000'],
            'reported_at' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'integer', 'min:0'],
        ]);
        $this->inquiries->record($request->user(), $order, $data);

        return redirect()->route('admin.orders.show', $order)->with('notice', __('c01.recorded'));
    }

    public function decide(Request $request, OrderReturnInquiry $inquiry)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $this->inquiries->decide($request->user(), $inquiry, $data);

        return redirect()->route('admin.orders.show', $inquiry->order_id)->with('notice', __('c01.decided'));
    }

    public function inspect(Request $request, OrderReturnInquiry $inquiry)
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'received_at' => ['required', 'date'],
            'inspection_notes' => ['required', 'string', 'min:3', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.resalable_quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.damaged_quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);
        $this->inquiries->receiveAndInspect($request->user(), $inquiry, $data);

        return redirect()->route('admin.orders.show', $inquiry->order_id)->with('notice', __('promotional_offers.returns.inspection_recorded'));
    }

    public function fulfillReplacement(Request $request, OrderReturnInquiry $inquiry, OrderReturnInquiryItem $line)
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'replacement_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'notes' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $updated = $this->inquiries->fulfillReplacement($request->user(), $inquiry, $line, $data);

        $noticeKey = $updated->replacement_status === 'awaiting_customer_agreement'
            ? 'promotional_offers.returns.replacement_awaiting_notice'
            : 'promotional_offers.returns.replacement_fulfilled_notice';

        return redirect()->route('admin.orders.show', $inquiry->order_id)->with('notice', __($noticeKey));
    }

    public function escalateRefund(Request $request, OrderReturnInquiry $inquiry)
    {
        $data = $request->validate([
            'agreed_refund_amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $this->inquiries->escalateRefund($request->user(), $inquiry, $data);

        return redirect()->route('admin.orders.show', $inquiry->order_id)->with('notice', __('promotional_offers.returns.refund_escalated_notice'));
    }
}
