<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OrderInvoiceController extends Controller
{
    public function guestShow(Request $request, Order $order)
    {
        abort_if($order->wholesale_account_id !== null && $request->user()?->id !== $order->wholesale_account_id, 403);
        abort_if($order->customer_user_id !== null && $request->user()?->id !== $order->customer_user_id, 403);

        return $this->renderInvoice($order);
    }

    public function accountShow(Request $request, Order $order)
    {
        $userId = $request->user()?->id;
        $owns = $userId !== null && ($order->customer_user_id === $userId || $order->wholesale_account_id === $userId);
        abort_unless($owns, 403);

        return $this->renderInvoice($order);
    }

    public function adminShow(Order $order)
    {
        Gate::authorize('orders.view');

        return $this->renderInvoice($order);
    }

    private function renderInvoice(Order $order)
    {
        $order->load(['invoice', 'items', 'deliveryRegion']);
        $invoice = $order->invoice;
        abort_if($invoice === null, 404);

        $locale = in_array($invoice->language, ['ar', 'en', 'he'], true)
            ? $invoice->language
            : app()->getLocale();

        app()->setLocale($locale);

        return response()
            ->view('orders.invoice', [
                'order' => $order,
                'invoice' => $invoice,
                'snapshot' => $invoice->snapshot,
                'locale' => $locale,
                'dir' => in_array($locale, ['ar', 'he'], true) ? 'rtl' : 'ltr',
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Vary', 'Cookie');
    }
}
