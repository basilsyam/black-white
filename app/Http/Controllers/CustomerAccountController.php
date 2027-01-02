<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerAddressRequest;
use App\Http\Requests\CustomerPasswordChangeRequest;
use App\Models\CustomerAddress;
use App\Models\CustomerWishlistItem;
use App\Models\DeliveryRegion;
use App\Models\MerchantApplication;
use App\Models\Order;
use App\Models\Product;
use App\Services\CatalogService;
use App\Services\CustomerAccountService;
use App\Services\CustomerAddressService;
use App\Services\CustomerStorefrontStateService;
use App\Services\LoyaltyPointsService;
use App\Support\PricingAudience;
use App\Support\StorefrontLinks;
use Illuminate\Http\Request;

class CustomerAccountController extends Controller
{
    public function __construct(
        private CustomerAccountService $accounts,
        private CustomerAddressService $addresses,
        private CustomerStorefrontStateService $storefrontState,
        private CatalogService $catalog,
        private PricingAudience $audience,
    ) {}

    public function overview(Request $request)
    {
        $user = $this->requireCustomer($request);

        $orderCounts = $this->ownedOrdersQuery($user)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalOrders = (int) $orderCounts->sum();
        $completedOrders = (int) ($orderCounts['delivered'] ?? 0);
        $cancelledOrders = (int) (($orderCounts['canceled'] ?? 0) + ($orderCounts['no_agreement'] ?? 0));
        $currentOrders = max(0, $totalOrders - $completedOrders - $cancelledOrders);

        $favoritesCount = CustomerWishlistItem::query()
            ->where('user_id', $user->id)
            ->whereHas('product', fn ($q) => $q->where('publication_status', 'published'))
            ->count();

        $addressesCount = $user->addresses()->count();
        $recentOrders = $this->ownedOrdersQuery($user)
            ->with(['items' => fn ($q) => $q->orderBy('id')])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        $merchantApp = MerchantApplication::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        $wholesaleSubmittedTotal = $user->isApprovedMerchant()
            ? (int) $this->ownedOrdersQuery($user)
                ->where('customer_audience', 'wholesale')
                ->whereNotIn('status', ['canceled', 'no_agreement'])
                ->sum('final_total_agorot')
            : 0;

        $loyalty = app(LoyaltyPointsService::class);
        $loyaltyVisible = $loyalty->isVisibleForUser($user);
        $loyaltyAccount = $loyaltyVisible ? $loyalty->ensureAccountForUser($user) : null;

        $data = [
            'user' => $user,
            'activeTab' => 'overview',
            'stats' => [
                'orders' => $totalOrders,
                'current_orders' => $currentOrders,
                'favorites' => $favoritesCount,
                'addresses' => $addressesCount,
                'wholesale_total_agorot' => $wholesaleSubmittedTotal,
            ],
            'recentOrders' => $recentOrders,
            'merchantApp' => $merchantApp,
            'loyaltyVisible' => $loyaltyVisible,
            'loyaltyAccount' => $loyaltyAccount,
        ];

        return $this->renderAccountSection($request, 'accounts.customer.overview', $data);
    }

    public function points(Request $request)
    {
        $user = $this->requireCustomer($request);
        $loyalty = app(LoyaltyPointsService::class);
        abort_unless($loyalty->isVisibleForUser($user), 403);

        $account = $loyalty->ensureAccountForUser($user);
        $movements = $account->movements()
            ->with('order:id,order_number')
            ->paginate(15)
            ->withQueryString();

        return $this->renderAccountSection($request, 'accounts.customer.points', [
            'user' => $user,
            'activeTab' => 'points',
            'account' => $account,
            'movements' => $movements,
            'setting' => $loyalty->settings(),
        ]);
    }

    public function orders(Request $request)
    {
        $user = $this->requireCustomer($request);
        $filter = (string) $request->query('filter', 'all');
        if (! in_array($filter, ['all', 'current', 'completed', 'cancelled'], true)) {
            $filter = 'all';
        }

        $statusCounts = $this->ownedOrdersQuery($user)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $allCount = (int) $statusCounts->sum();
        $completedCount = (int) ($statusCounts['delivered'] ?? 0);
        $cancelledCount = (int) (($statusCounts['canceled'] ?? 0) + ($statusCounts['no_agreement'] ?? 0));
        $currentCount = max(0, $allCount - $completedCount - $cancelledCount);

        $query = $this->ownedOrdersQuery($user)
            ->with(['invoice', 'items' => fn ($q) => $q->orderBy('id')])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if ($filter === 'completed') {
            $query->where('status', 'delivered');
        } elseif ($filter === 'cancelled') {
            $query->whereIn('status', ['canceled', 'no_agreement']);
        } elseif ($filter === 'current') {
            $query->whereNotIn('status', ['delivered', 'canceled', 'no_agreement']);
        }

        $orders = $query->paginate(10)->withQueryString();

        // Preload primary images for order items in a single query to avoid N+1.
        $productIds = $orders->getCollection()
            ->flatMap(fn ($order) => $order->items->pluck('product_id'))
            ->filter()
            ->unique()
            ->values();

        $productThumbs = $productIds->isNotEmpty()
            ? Product::query()
                ->whereIn('id', $productIds)
                ->with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order'), 'images.mediaAsset'])
                ->get()
                ->mapWithKeys(fn (Product $p) => [
                    $p->id => $p->images->first()?->mediaAsset?->url('card'),
                ])
            : collect();

        $data = [
            'user' => $user,
            'activeTab' => 'orders',
            'filter' => $filter,
            'counts' => [
                'all' => $allCount,
                'current' => $currentCount,
                'completed' => $completedCount,
                'cancelled' => $cancelledCount,
            ],
            'orders' => $orders,
            'productThumbs' => $productThumbs,
        ];

        return $this->renderAccountSection($request, 'accounts.customer.orders', $data);
    }

    public function reorder(Request $request, Order $order)
    {
        $user = $this->requireCustomer($request);
        $ownsOrder = $order->customer_user_id === $user->id || $order->wholesale_account_id === $user->id;
        abort_unless($ownsOrder, 404);

        $validated = $request->validate([
            'cart_lines' => ['nullable', 'array', 'max:100'],
            'cart_lines.*.variant_id' => ['required_with:cart_lines', 'integer', 'min:1'],
            'cart_lines.*.quantity' => ['required_with:cart_lines', 'integer', 'min:1', 'max:99'],
        ]);

        $result = $this->storefrontState->reorderFromOrder($user, $order, $validated['cart_lines'] ?? []);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $result['added_count'] > 0
                    ? __('f16.orders.reorder_added')
                    : __('f16.orders.reorder_none_added'),
                'cart_lines' => $result['cart_lines'],
                'added_count' => $result['added_count'],
                'warnings' => $result['warnings'],
                'cart_url' => route('cart.index'),
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('cart.index')->with('notice', __('f16.orders.reorder_added'));
    }

    public function profile(Request $request, StorefrontLinks $links)
    {
        $user = $this->requireCustomer($request);
        $regions = DeliveryRegion::query()->where('is_active', true)->orderBy('sort_order')->get();
        $addresses = $this->addresses->listFor($user);

        $data = [
            'user' => $user,
            'activeTab' => 'profile',
            'addresses' => $addresses,
            'regions' => $regions,
            'salesWhatsappUrl' => $links->whatsappUrl(__('f16.profile.contact_change_prefill')),
        ];

        return $this->renderAccountSection($request, 'accounts.customer.profile', $data);
    }

    public function updateProfile(Request $request)
    {
        $user = $this->requireCustomer($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $updated = $this->accounts->updateProfileName($user, $data['name']);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('accounts.saved'),
                'name' => $updated->name,
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('account.profile')->with('notice', __('accounts.saved'));
    }

    public function storeAddress(CustomerAddressRequest $request)
    {
        $user = $this->requireCustomer($request);
        $address = $this->addresses->create($user, $request->validated());

        return $this->addressMutationResponse($request, $user, __('f16.addresses.created'), 201, $address);
    }

    public function updateAddress(CustomerAddressRequest $request, CustomerAddress $address)
    {
        $user = $this->requireCustomer($request);
        $updated = $this->addresses->update($user, $address, $request->validated());

        return $this->addressMutationResponse($request, $user, __('f16.addresses.updated'), 200, $updated);
    }

    public function setDefaultAddress(Request $request, CustomerAddress $address)
    {
        $user = $this->requireCustomer($request);
        $updated = $this->addresses->setDefault($user, $address);

        return $this->addressMutationResponse($request, $user, __('f16.addresses.default_updated'), 200, $updated);
    }

    public function destroyAddress(Request $request, CustomerAddress $address)
    {
        $user = $this->requireCustomer($request);
        $this->addresses->delete($user, $address);

        return $this->addressMutationResponse($request, $user, __('f16.addresses.deleted'), 200);
    }

    public function favorites(Request $request)
    {
        $user = $this->requireCustomer($request);
        $audience = $this->audience->resolve($user);

        $paginator = CustomerWishlistItem::query()
            ->where('user_id', $user->id)
            ->whereHas('product', fn ($q) => $q->where('publication_status', 'published'))
            ->with([
                'product' => fn ($q) => $q->with([
                    'brand',
                    'activeVariants' => fn ($vq) => $vq->orderBy('sort_order')->orderBy('id'),
                    'images' => fn ($iq) => $iq->orderByDesc('is_primary')->orderBy('sort_order'),
                    'images.mediaAsset',
                ]),
            ])
            ->orderByDesc('created_at')
            ->paginate(12)
            ->withQueryString();

        $items = $paginator->getCollection()
            ->filter(fn (CustomerWishlistItem $row) => $row->product !== null)
            ->map(fn (CustomerWishlistItem $row) => $this->catalog->presentProduct($row->product, $audience))
            ->values();

        $data = [
            'user' => $user,
            'activeTab' => 'favorites',
            'items' => $items,
            'paginator' => $paginator,
            'totalCount' => $paginator->total(),
        ];

        return $this->renderAccountSection($request, 'accounts.customer.favorites', $data);
    }

    public function toggleWishlist(Request $request, Product $product)
    {
        $user = $this->requireCustomer($request);
        abort_unless($product->publication_status === 'published' && $product->deleted_at === null, 404);

        $existing = CustomerWishlistItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $inWishlist = false;
        } else {
            CustomerWishlistItem::create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'created_at' => now(),
            ]);
            $inWishlist = true;
        }

        $count = CustomerWishlistItem::query()
            ->where('user_id', $user->id)
            ->whereHas('product', fn ($q) => $q->where('publication_status', 'published'))
            ->count();

        if ($request->expectsJson()) {
            return response()->json([
                'in_wishlist' => $inWishlist,
                'product_id' => $product->id,
                'count' => $count,
            ])->header('Cache-Control', 'private, no-store');
        }

        return back();
    }

    public function removeWishlist(Request $request, Product $product)
    {
        $user = $this->requireCustomer($request);
        CustomerWishlistItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->delete();

        $count = CustomerWishlistItem::query()
            ->where('user_id', $user->id)
            ->whereHas('product', fn ($q) => $q->where('publication_status', 'published'))
            ->count();

        if ($request->expectsJson()) {
            return response()->json([
                'removed' => true,
                'product_id' => $product->id,
                'count' => $count,
                'message' => __('f16.favorites.removed'),
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('account.favorites')->with('notice', __('f16.favorites.removed'));
    }

    public function syncGuestState(Request $request)
    {
        $user = $this->requireCustomer($request);
        $data = $request->validate([
            'cart_lines' => ['nullable', 'array', 'max:100'],
            'cart_lines.*.variant_id' => ['required_with:cart_lines', 'integer', 'min:1'],
            'cart_lines.*.quantity' => ['required_with:cart_lines', 'integer', 'min:1', 'max:99'],
            'wishlist_ids' => ['nullable', 'array', 'max:200'],
            'wishlist_ids.*' => ['integer', 'min:1'],
        ]);

        $merged = $this->storefrontState->mergeGuestState(
            $user,
            $data['cart_lines'] ?? [],
            $data['wishlist_ids'] ?? [],
        );

        return response()->json($merged)->header('Cache-Control', 'private, no-store');
    }

    public function showPassword(Request $request)
    {
        $user = $this->requireCustomer($request);

        return $this->renderAccountSection($request, 'accounts.customer.password', [
            'user' => $user,
            'activeTab' => 'password',
        ]);
    }

    public function updatePassword(CustomerPasswordChangeRequest $request)
    {
        $user = $this->requireCustomer($request);
        $data = $request->validated();

        $updated = $this->accounts->changePassword(
            $user,
            $data['current_password'],
            $data['password'],
            $request->session()->getId(),
        );

        $request->session()->regenerate();
        $request->session()->put('account_session_version', $updated->session_version);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('f16.password.updated'),
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('account.password')->with('notice', __('f16.password.updated'));
    }

    private function requireCustomer(Request $request)
    {
        $user = $request->user();
        abort_unless($user && in_array($user->account_type, ['customer', 'merchant'], true) && $user->active, 403);

        return $user;
    }

    private function ownedOrdersQuery($user)
    {
        return Order::query()->where(function ($q) use ($user) {
            $q->where('customer_user_id', $user->id)
                ->orWhere('wholesale_account_id', $user->id);
        });
    }

    private function renderAccountSection(Request $request, string $view, array $data)
    {
        if ($request->header('X-BW-Partial') === '1') {
            return response()
                ->view($view, array_merge($data, ['partial' => true]))
                ->header('Cache-Control', 'private, no-store');
        }

        return response()
            ->view($view, array_merge($data, ['partial' => false]))
            ->header('Cache-Control', 'private, no-store');
    }

    private function addressMutationResponse(Request $request, $user, string $message, int $status = 200, ?CustomerAddress $address = null)
    {
        if ($request->expectsJson()) {
            $regions = DeliveryRegion::query()->where('is_active', true)->orderBy('sort_order')->get();
            $addresses = $this->addresses->listFor($user);
            $html = view('accounts.customer.partials.address-list', [
                'addresses' => $addresses,
                'regions' => $regions,
            ])->render();

            return response()->json([
                'message' => $message,
                'address_id' => $address?->id,
                'count' => $addresses->count(),
                'html' => $html,
            ], $status)->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('account.profile')->with('notice', $message);
    }
}
