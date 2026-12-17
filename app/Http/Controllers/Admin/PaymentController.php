<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function store(Request $request, Order $order)
    {
        $data = $request->validate([
            'financial_version' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'method' => ['required', Rule::in(OrderPayment::METHODS)],
            'transfer_account_id' => ['nullable', 'integer'],
            'paid_at' => ['nullable', 'date'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'excess_acknowledged' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);
        $data['excess_acknowledged'] = $request->boolean('excess_acknowledged');

        $payment = $this->payments->recordPayment($request->user(), $order, $data, (int) $data['financial_version']);

        return $request->expectsJson()
            ? response()->json(['payment' => $payment], 201)
            : redirect()->route('admin.orders.show', $order)->with('notice', __('financial.payment_recorded_notice'));
    }

    public function update(Request $request, OrderPayment $payment)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'method' => ['required', Rule::in(OrderPayment::METHODS)],
            'transfer_account_id' => ['nullable', 'integer'],
            'paid_at' => ['nullable', 'date'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $updated = $this->payments->correctPayment($request->user(), $payment, $data, (int) $data['version']);

        return $request->expectsJson()
            ? response()->json(['payment' => $updated])
            : redirect()->route('admin.orders.show', $payment->order_id)->with('notice', __('financial.payment_corrected_notice'));
    }

    public function void(Request $request, OrderPayment $payment)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $voided = $this->payments->voidPayment($request->user(), $payment, $data['reason'], (int) $data['version']);

        return $request->expectsJson()
            ? response()->json(['payment' => $voided])
            : redirect()->route('admin.orders.show', $payment->order_id)->with('notice', __('financial.payment_voided_notice'));
    }
}
