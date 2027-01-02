<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderStatus;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;

class OrderTrackingController extends Controller
{
    public function index(Request $request)
    {
        $order = $this->authorizedOrder($request);

        return response()->view('orders.track', compact('order'))->header('Cache-Control', 'private, no-store');
    }

    public function poll(Request $request)
    {
        $order = $this->authorizedOrder($request);
        abort_unless($order, 403);
        $version = '"'.$order->version.'-'.$order->financial_version.'"';
        if ($request->header('If-None-Match') === $version) {
            return response('', 304)->header('ETag', $version)->header('Cache-Control', 'private, no-store');
        }

        return response()->json([
            'status' => OrderStatus::labelFor($order->status),
            'payment_status' => __('tracking.payments.'.$order->payment_status),
            'terminal' => in_array($order->status, ['delivered', 'canceled', 'returned'], true),
            'history' => $order->histories->sortBy('created_at')->map(fn ($history) => [
                'at' => $history->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i'),
                'label' => $history->status_label ?: OrderStatus::labelFor($history->status),
            ])->values(),
        ])->header('ETag', $version)->header('Cache-Control', 'private, no-store');
    }

    public function showOwned(Request $request, Order $order)
    {
        $userId = $request->user()?->id;
        $owns = $userId !== null && ($order->customer_user_id === $userId || $order->wholesale_account_id === $userId);
        abort_unless($owns, 404);
        $request->session()->put('tracking_order_id', $order->id);
        $request->session()->put('tracking_expires_at', now()->addMinutes(15)->timestamp);
        $order->load(['histories', 'items']);

        return response()->view('orders.track', compact('order'))->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request)
    {
        $order = $this->authorizedOrder($request);
        abort_unless($order, 403);

        return response()->view('orders.print', compact('order'))->header('Cache-Control', 'private, no-store');
    }

    public function lookup(Request $request)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:40'],
            'country_calling_code' => ['required', 'string', 'regex:/^\+[1-9][0-9]{0,3}$/'],
            'phone_region' => ['nullable', 'string', 'size:2'],
            'phone' => ['required', 'string', 'max:32'],
        ]);
        $phone = PhoneNumber::normalizeWithCallingCode($data['country_calling_code'], $data['phone'], $data['phone_region'] ?? null);
        $order = Order::where('public_reference', strtoupper(trim($data['reference'])))->first();
        $matched = $phone !== null && $order !== null
            && hash_equals((string) PhoneNumber::normalize($order->phone_normalized), (string) PhoneNumber::normalize($phone))
            && ($order->wholesale_account_id === null || $request->user()?->id === $order->wholesale_account_id)
            && ($order->customer_user_id === null || $request->user()?->id === $order->customer_user_id);

        if (! $matched) {
            $request->session()->forget(['tracking_order_id', 'tracking_expires_at']);

            return back()->withErrors(['reference' => __('phone.tracking_invalid')]);
        }

        $request->session()->regenerate();
        $request->session()->put('tracking_order_id', $order->id);
        $request->session()->put('tracking_expires_at', now()->addMinutes(15)->timestamp);

        return redirect()->route('orders.track');
    }

    private function authorizedOrder(Request $request): ?Order
    {
        if ((int) $request->session()->get('tracking_expires_at') <= now()->timestamp) {
            return null;
        }
        $order = Order::with(['histories', 'items'])->find($request->session()->get('tracking_order_id'));
        if ($order && $order->wholesale_account_id !== null && $request->user()?->id !== $order->wholesale_account_id) {
            return null;
        }
        if ($order && $order->customer_user_id !== null && $request->user()?->id !== $order->customer_user_id) {
            return null;
        }

        return $order;
    }
}
