<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderQuoteChangedException;
use App\Http\Requests\CheckoutRequest;
use App\Models\DeliveryRegion;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CheckoutController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $customer = $user?->account_type === 'customer' ? $user : null;
        $savedAddresses = $customer
            ? $customer->addresses()->orderByDesc('is_default')->orderByDesc('updated_at')->get()
            : collect();

        return view('checkout.index', [
            'regions' => DeliveryRegion::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(),
            'merchant' => $user?->account_type === 'merchant' ? $user : null,
            'customer' => $customer,
            'savedAddresses' => $savedAddresses,
            'defaultAddress' => $savedAddresses->firstWhere('is_default', true) ?? $savedAddresses->first(),
            'policyVersions' => config('policy.versions'),
        ]);
    }

    public function store(CheckoutRequest $request)
    {
        $data = $request->checkoutPayload();
        $scope = $request->user()
            ? 'account:'.$request->user()->id
            : 'session:'.$request->session()->getId();
        $scopeHash = hash('sha256', $scope);

        try {
            $order = $this->orders->create(
                $data,
                $request->user(),
                $scopeHash,
                app()->getLocale(),
            );
        } catch (OrderQuoteChangedException $exception) {
            return response()->json([
                'message' => __('order.quote_changed'),
                'quote' => $exception->quote,
            ], 409);
        } catch (ConflictHttpException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'policy_versions' => config('policy.versions')], 409);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        }

        $successUrl = URL::temporarySignedRoute(
            'orders.success',
            now()->addMinutes(30),
            ['order' => $order->id],
        );

        return response()->json([
            'order_number' => $order->order_number,
            'success_url' => $successUrl,
        ], 201);
    }

    public function success(Request $request, Order $order)
    {
        abort_if($order->wholesale_account_id !== null && $request->user()?->id !== $order->wholesale_account_id, 403);
        abort_if($order->customer_user_id !== null && $request->user()?->id !== $order->customer_user_id, 403);
        $order->load(['items', 'deliveryRegion', 'invoice']);

        $invoiceUrl = $order->invoice !== null
            ? URL::temporarySignedRoute('orders.invoice', now()->addMinutes(60), ['order' => $order->id])
            : null;

        return view('checkout.success', compact('order', 'invoiceUrl'));
    }
}
