<?php

namespace App\Services;

use App\Models\CustomerCartItem;
use App\Models\CustomerWishlistItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\PricingAudience;
use Illuminate\Support\Facades\DB;

class CustomerStorefrontStateService
{
    public const RETAIL_PERFUME_CAP = 2;

    public function __construct(
        private PricingService $pricing,
        private PricingAudience $audience,
    ) {}

    /**
     * Atomically and idempotently merge current guest cart & wishlist into the authenticated retail account.
     *
     * @param  array<int, array{variant_id:int, quantity:int}>  $guestCartLines
     * @param  array<int, int>  $guestWishlistIds
     * @return array{cart_lines: array<int, array{variant_id:int, product_id:int, quantity:int}>, wishlist_ids: array<int, int>, warnings: array<int, array<string, mixed>>}
     */
    public function mergeGuestState(User $user, array $guestCartLines, array $guestWishlistIds): array
    {
        return DB::transaction(function () use ($user, $guestCartLines, $guestWishlistIds) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            // 1. Merge wishlist (deduplicated, valid published products only).
            $cleanWishIds = collect($guestWishlistIds)
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();

            if ($cleanWishIds->isNotEmpty()) {
                $validProductIds = Product::query()
                    ->whereIn('id', $cleanWishIds)
                    ->where('publication_status', 'published')
                    ->pluck('id');

                $now = now();
                foreach ($validProductIds as $productId) {
                    CustomerWishlistItem::query()->firstOrCreate(
                        ['user_id' => $user->id, 'product_id' => $productId],
                        ['created_at' => $now],
                    );
                }
            }

            $syncedWishlistIds = CustomerWishlistItem::query()
                ->where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            // 2. Merge cart lines by canonical variant_id with cap/stock/visibility validation.
            $existing = CustomerCartItem::query()
                ->where('user_id', $user->id)
                ->get()
                ->keyBy('product_variant_id');

            $combined = [];
            foreach ($existing as $variantId => $item) {
                $combined[(int) $variantId] = (int) $item->quantity;
            }
            foreach ($guestCartLines as $line) {
                $variantId = (int) ($line['variant_id'] ?? 0);
                $qty = (int) ($line['quantity'] ?? 0);
                if ($variantId > 0 && $qty > 0) {
                    $combined[$variantId] = ($combined[$variantId] ?? 0) + $qty;
                }
            }

            $warnings = [];
            $resolvedLines = [];

            if ($combined !== []) {
                $variants = ProductVariant::query()
                    ->with('product')
                    ->whereIn('id', array_keys($combined))
                    ->get()
                    ->keyBy('id');

                $isRetail = $this->audience->resolve($user) === 'retail';

                foreach ($combined as $variantId => $requestedQty) {
                    $variant = $variants->get($variantId);
                    $product = $variant?->product;

                    if (! $variant || ! $variant->is_active || ! $product || $product->publication_status !== 'published') {
                        $warnings[] = [
                            'code' => 'unavailable',
                            'variant_id' => $variantId,
                            'requested' => $requestedQty,
                            'resolved' => 0,
                        ];
                        CustomerCartItem::where('user_id', $user->id)->where('product_variant_id', $variantId)->delete();

                        continue;
                    }

                    $maxAllowed = (int) $variant->stock_quantity;
                    if ($isRetail && $product->product_type === 'perfume') {
                        $maxAllowed = min($maxAllowed, self::RETAIL_PERFUME_CAP);
                    }

                    if ($maxAllowed < 1) {
                        $warnings[] = [
                            'code' => 'out_of_stock',
                            'variant_id' => $variantId,
                            'product_name' => $product->localized('name'),
                            'variant_name' => $variant->localized('label'),
                            'requested' => $requestedQty,
                            'resolved' => 0,
                        ];
                        CustomerCartItem::where('user_id', $user->id)->where('product_variant_id', $variantId)->delete();

                        continue;
                    }

                    $finalQty = min($requestedQty, $maxAllowed, 99);
                    if ($finalQty < $requestedQty) {
                        $isCap = $isRetail && $product->product_type === 'perfume' && $requestedQty > self::RETAIL_PERFUME_CAP && $variant->stock_quantity >= self::RETAIL_PERFUME_CAP;
                        $warnings[] = [
                            'code' => $isCap ? 'perfume_cap_exceeded' : 'stock_adjusted',
                            'variant_id' => $variantId,
                            'product_name' => $product->localized('name'),
                            'variant_name' => $variant->localized('label'),
                            'requested' => $requestedQty,
                            'resolved' => $finalQty,
                        ];
                    }

                    CustomerCartItem::updateOrCreate(
                        ['user_id' => $user->id, 'product_variant_id' => $variantId],
                        ['quantity' => $finalQty],
                    );

                    $resolvedLines[] = [
                        'variant_id' => $variantId,
                        'product_id' => (int) $product->id,
                        'quantity' => $finalQty,
                    ];
                }
            }

            return [
                'cart_lines' => $resolvedLines,
                'wishlist_ids' => $syncedWishlistIds,
                'warnings' => $warnings,
            ];
        }, 3);
    }

    /**
     * Revalidate an owned historical order's items into the customer's current cart without creating an order.
     *
     * @param  array<int, array{variant_id:int, quantity:int}>  $currentClientCart
     * @return array{cart_lines: array<int, array{variant_id:int, product_id:int, quantity:int}>, added_count: int, warnings: array<int, array<string, mixed>>}
     */
    public function reorderFromOrder(User $user, Order $order, array $currentClientCart = []): array
    {
        abort_unless($order->customer_user_id === $user->id || $order->wholesale_account_id === $user->id, 403);

        $order->loadMissing('items');
        $audience = $this->audience->resolve($user);
        $isRetail = $audience === 'retail';

        return DB::transaction(function () use ($user, $order, $currentClientCart, $audience, $isRetail) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            // Preserve existing cart items (client + server) without silently dropping them.
            $cart = [];
            foreach (CustomerCartItem::where('user_id', $user->id)->get() as $saved) {
                $cart[(int) $saved->product_variant_id] = (int) $saved->quantity;
            }
            foreach ($currentClientCart as $line) {
                $vid = (int) ($line['variant_id'] ?? 0);
                $qty = (int) ($line['quantity'] ?? 0);
                if ($vid > 0 && $qty > 0) {
                    $cart[$vid] = max($cart[$vid] ?? 0, $qty);
                }
            }

            $warnings = [];
            $addedCount = 0;

            $variantIds = $order->items->pluck('variant_id')->filter()->unique()->all();
            $variants = ProductVariant::query()
                ->with('product')
                ->whereIn('id', $variantIds)
                ->get()
                ->keyBy('id');

            foreach ($order->items as $item) {
                $variantId = (int) $item->variant_id;
                $variant = $variants->get($variantId);
                $product = $variant?->product;

                if (! $variant || ! $variant->is_active || ! $product || $product->publication_status !== 'published') {
                    $warnings[] = [
                        'code' => 'unavailable',
                        'product_name' => (string) $item->product_name,
                        'variant_name' => (string) $item->variant_name,
                    ];

                    continue;
                }

                $existingQty = $cart[$variantId] ?? 0;
                $desiredQty = $existingQty + (int) $item->quantity;
                $maxAllowed = (int) $variant->stock_quantity;
                if ($isRetail && $product->product_type === 'perfume') {
                    $maxAllowed = min($maxAllowed, self::RETAIL_PERFUME_CAP);
                }

                if ($maxAllowed < 1) {
                    $warnings[] = [
                        'code' => 'out_of_stock',
                        'variant_id' => $variantId,
                        'product_name' => $product->localized('name'),
                        'variant_name' => $variant->localized('label'),
                    ];

                    continue;
                }

                $finalQty = min($desiredQty, $maxAllowed, 99);
                if ($finalQty > $existingQty) {
                    $addedCount += ($finalQty - $existingQty);
                }

                if ($finalQty < $desiredQty) {
                    $isCap = $isRetail && $product->product_type === 'perfume' && $desiredQty > self::RETAIL_PERFUME_CAP && $variant->stock_quantity >= self::RETAIL_PERFUME_CAP;
                    $warnings[] = [
                        'code' => $isCap ? 'perfume_cap_exceeded' : 'stock_adjusted',
                        'variant_id' => $variantId,
                        'product_name' => $product->localized('name'),
                        'variant_name' => $variant->localized('label'),
                        'requested' => $desiredQty,
                        'resolved' => $finalQty,
                    ];
                }

                $livePrice = $this->pricing->priceVariant($variant, $audience)['final_price_agorot'];
                if ((int) $livePrice !== (int) $item->final_unit_price_agorot) {
                    $warnings[] = [
                        'code' => 'price_changed',
                        'variant_id' => $variantId,
                        'product_name' => $product->localized('name'),
                        'variant_name' => $variant->localized('label'),
                        'previous_price_agorot' => (int) $item->final_unit_price_agorot,
                        'current_price_agorot' => (int) $livePrice,
                    ];
                }

                $cart[$variantId] = $finalQty;
                CustomerCartItem::updateOrCreate(
                    ['user_id' => $user->id, 'product_variant_id' => $variantId],
                    ['quantity' => $finalQty],
                );
            }

            $allVariantIds = array_keys($cart);
            $variantProducts = ProductVariant::query()->whereIn('id', $allVariantIds)->pluck('product_id', 'id');

            $cartLines = [];
            foreach ($cart as $vid => $qty) {
                $pid = (int) ($variantProducts[$vid] ?? 0);
                if ($pid > 0 && $qty > 0) {
                    $cartLines[] = [
                        'variant_id' => $vid,
                        'product_id' => $pid,
                        'quantity' => $qty,
                    ];
                }
            }

            return [
                'cart_lines' => $cartLines,
                'added_count' => $addedCount,
                'warnings' => $warnings,
            ];
        }, 3);
    }
}
