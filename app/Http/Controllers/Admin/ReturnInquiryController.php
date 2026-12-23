<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderReturnInquiry;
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
}
