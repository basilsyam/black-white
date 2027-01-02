<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferBundleItem;
use App\Models\PromotionalOfferTarget;
use App\Models\User;
use App\Support\Money;
use App\Support\RequestSchema;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PromotionalOfferStorefrontService
{
    public function __construct(
        private CatalogService $catalog,
        private PricingService $pricing
    ) {}

    public function eligibleOffersQuery(string $audience, ?User $user = null, ?CarbonInterface $at = null): Builder
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $at ??= now();

        return PromotionalOffer::query()
            ->visibleToUser($audience, $user)
            ->eligibleNow($at)
            ->where(function (Builder $valid) use ($audience, $at): void {
                $valid->where('offer_type', 'spend_threshold_gift')
                    ->orWhere(function (Builder $bundle) use ($audience, $at): void {
                        $bundle->where('offer_type', 'fixed_price_bundle')
                            ->whereHas('bundleItems')
                            ->whereDoesntHave('bundleItems', function (Builder $item) use ($audience, $at): void {
                                $item->where(function (Builder $invalid) use ($audience, $at): void {
                                    $invalid->where(function (Builder $prodRow) use ($audience, $at): void {
                                        $prodRow->where('item_type', 'product')
                                            ->whereDoesntHave('product', function (Builder $p) use ($audience, $at): void {
                                                $this->constrainPublishedAudienceProduct($p, $audience, $at);
                                            });
                                    })->orWhere(function (Builder $varRow) use ($audience, $at): void {
                                        $varRow->where('item_type', 'variant')
                                            ->whereDoesntHave('variant', function (Builder $v) use ($audience, $at): void {
                                                $this->constrainActiveAudienceVariant($v, $audience, $at);
                                            });
                                    });
                                });
                            });
                    })->orWhere(function (Builder $nonBundle) use ($audience, $at): void {
                        $nonBundle->whereIn('offer_type', ['quantity_fixed_price', 'buy_x_get_y_gift'])
                            ->where(function (Builder $scope) use ($audience, $at): void {
                                $scope->where('qualifying_scope', 'all')
                                    ->orWhere(function (Builder $cats): void {
                                        $cats->where('qualifying_scope', 'categories')
                                            ->whereHas('qualifyingTargets.category', fn (Builder $c) => $c->whereNull('deleted_at')->where('is_visible', true));
                                    })
                                    ->orWhere(function (Builder $brands): void {
                                        $brands->where('qualifying_scope', 'brands')
                                            ->whereHas('qualifyingTargets.brand', fn (Builder $b) => $b->whereNull('deleted_at')->where('is_visible', true));
                                    })
                                    ->orWhere(function (Builder $products) use ($audience, $at): void {
                                        $products->where('qualifying_scope', 'products')
                                            ->whereHas('qualifyingTargets.product', fn (Builder $p) => $this->constrainPublishedAudienceProduct($p, $audience, $at));
                                    })
                                    ->orWhere(function (Builder $variants) use ($audience, $at): void {
                                        $variants->where('qualifying_scope', 'variants')
                                            ->whereHas('qualifyingTargets.variant', fn (Builder $v) => $this->constrainActiveAudienceVariant($v, $audience, $at));
                                    });
                            });
                    });
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function homeOffers(string $audience, int $limit = 6, ?User $user = null): Collection
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $offers = $this->eligibleOffersQuery($audience, $user)
            ->when(RequestSchema::hasColumn('promotional_offers', 'placement'), fn (Builder $query) => $query->where('placement', 'home_and_offers'))
            ->with($this->cardRelations())
            ->latest('id')
            ->limit($limit)
            ->get();

        $fallbacks = $this->preloadScopeCoverImages($offers, $audience);

        return $offers->map(fn (PromotionalOffer $offer) => $this->presentOfferCard($offer, $audience, $fallbacks))->values();
    }

    public function paginateOffers(string $audience, ?string $offerType = null, int $perPage = 12, ?User $user = null, string $pageName = 'page'): LengthAwarePaginator
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $query = $this->eligibleOffersQuery($audience, $user)->with($this->cardRelations())->latest('id');

        if ($offerType !== null && in_array($offerType, PromotionalOffer::TYPES, true)) {
            $query->where('offer_type', $offerType);
        }

        $paginator = $query->paginate($perPage, ['*'], $pageName)->withQueryString();
        $collection = $paginator->getCollection();
        $fallbacks = $this->preloadScopeCoverImages($collection, $audience);

        $paginator->setCollection(
            $collection->map(fn (PromotionalOffer $offer) => $this->presentOfferCard($offer, $audience, $fallbacks))
        );

        return $paginator;
    }

    public function findVisibleOfferOrFail(int $offerId, string $audience, ?User $user = null): PromotionalOffer
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';

        $offer = $this->eligibleOffersQuery($audience, $user)
            ->whereKey($offerId)
            ->with($this->cardRelations())
            ->first();

        if ($offer === null) {
            abort(404);
        }

        return $offer;
    }

    /**
     * @param  array<string, array{card_url: string, detail_url: string, alt: string}>  $fallbacks
     * @return array<string, mixed>
     */
    public function presentOfferCard(PromotionalOffer $offer, string $audience, array $fallbacks = []): array
    {
        $tz = config('app.business_timezone', 'Asia/Hebron');
        $rule = $offer->rule_config ?? [];
        $type = $offer->offer_type;

        if ($type === 'quantity_fixed_price') {
            $qty = (int) ($rule['required_quantity'] ?? 0);
            $price = Money::fromAgorot((int) ($rule['fixed_total_price_agorot'] ?? 0));
            $headline = __('promotional_offers.preview.quantity_headline', ['qty' => $qty, 'price' => $price]);
            $highlightAmount = $price;
        } elseif ($type === 'buy_x_get_y_gift') {
            $buy = (int) ($rule['buy_quantity'] ?? 0);
            $gift = (int) ($rule['gift_quantity'] ?? 0);
            $headline = __('promotional_offers.preview.gift_headline', ['buy' => $buy, 'gift' => $gift]);
            $highlightAmount = null;
        } elseif ($type === 'spend_threshold_gift') {
            $threshold = Money::fromAgorot((int) ($rule['spend_threshold_agorot'] ?? 0));
            $headline = __('promotional_offers.preview.spend_headline', ['amount' => $threshold]);
            $highlightAmount = $threshold;
        } else {
            $price = Money::fromAgorot((int) ($rule['bundle_price_agorot'] ?? 0));
            $headline = __('promotional_offers.preview.bundle_headline', ['price' => $price]);
            $highlightAmount = $price;
        }

        $qualifyingChips = $type !== 'fixed_price_bundle'
            ? $this->buildTargetChips($offer, 'qualifying', $offer->qualifying_scope)
            : [];

        $bundleSummary = $type === 'fixed_price_bundle'
            ? $offer->bundleItems->map(fn (PromotionalOfferBundleItem $item) => [
                'quantity' => $item->quantity,
                'label' => $this->bundleItemLabel($item),
            ])->values()->all()
            : [];

        $giftSummary = null;
        if ($type === 'buy_x_get_y_gift') {
            $giftSource = (string) ($rule['gift_source'] ?? 'same_as_qualifying');
            $giftMode = (string) ($rule['gift_selection_mode'] ?? 'automatic');
            $giftSummary = [
                'source' => $giftSource,
                'source_label' => __('promotional_offers.gift_sources.'.$giftSource),
                'mode_label' => __('promotional_offers.gift_selection_modes.'.$giftMode),
            ];
        }

        return [
            'id' => $offer->id,
            'url' => route('promotional-offers.show', $offer),
            'name' => $offer->localized('name') ?? '',
            'description' => $offer->localized('description') ?? '',
            'audience' => $audience,
            'audience_label' => __('promotional_offers.audiences.'.$audience),
            'offer_type' => $type,
            'offer_type_label' => __('promotional_offers.types.'.$type),
            'headline' => $headline,
            'highlight_amount' => $highlightAmount,
            'qualifying_scope' => $offer->qualifying_scope,
            'qualifying_scope_label' => $offer->qualifying_scope ? __('promotional_offers.scopes.'.$offer->qualifying_scope) : null,
            'qualifying_chips' => $qualifyingChips,
            'bundle_summary' => $bundleSummary,
            'gift_summary' => $giftSummary,
            'can_repeat' => (bool) ($rule['can_repeat'] ?? true),
            'allow_with_coupons' => (bool) $offer->allow_with_coupons,
            'max_total_uses' => $offer->max_total_uses,
            'max_uses_per_customer' => $offer->max_uses_per_customer,
            'starts_at_display' => $offer->starts_at ? Carbon::parse($offer->starts_at)->timezone($tz)->format('Y-m-d H:i') : null,
            'ends_at_display' => $offer->ends_at ? Carbon::parse($offer->ends_at)->timezone($tz)->format('Y-m-d H:i') : null,
            'ends_at_iso' => $offer->ends_at?->toIso8601String(),
            'timezone' => $tz,
            'image' => $this->resolveOfferImage($offer, $fallbacks),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentOfferDetail(
        PromotionalOffer $offer,
        string $audience,
        int $productsPage = 1,
        int $giftsPage = 1
    ): array {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $fallbacks = $this->preloadScopeCoverImages(collect([$offer]), $audience);
        $base = $this->presentOfferCard($offer, $audience, $fallbacks);
        $rule = $offer->rule_config ?? [];
        $type = $offer->offer_type;

        $qualifyingPaginator = null;
        if ($type !== 'fixed_price_bundle') {
            $qualifyingQuery = $this->matchingProductsQuery($offer, 'qualifying', $offer->qualifying_scope, $audience);
            $qualifyingPaginator = $qualifyingQuery
                ->paginate(12, ['*'], 'products_page', max(1, $productsPage))
                ->withQueryString();
            $qualifyingPaginator->setCollection(
                $qualifyingPaginator->getCollection()->map(fn (Product $p) => $this->catalog->presentProduct($p, $audience))
            );
        }

        $bundleComponents = [];
        $bundleProducts = collect();
        if ($type === 'fixed_price_bundle') {
            $seenProducts = [];
            foreach ($offer->bundleItems as $item) {
                $bundleComponents[] = $this->presentBundleComponent($item, $audience);
                $product = $item->item_type === 'variant' ? $item->variant?->product : $item->product;
                if ($product !== null && ! $product->trashed() && $product->isPublishedNow() && ! isset($seenProducts[$product->id])) {
                    $seenProducts[$product->id] = $product;
                }
            }
            if ($seenProducts !== []) {
                $loaded = Product::query()
                    ->published()
                    ->whereIn('id', array_keys($seenProducts))
                    ->with(['brand', 'categories', 'activeVariants.offerAllocations.offer', 'images.mediaAsset'])
                    ->get();
                $bundleProducts = $loaded->map(fn (Product $p) => $this->catalog->presentProduct($p, $audience))->values();
            }
        }

        $giftDetails = null;
        $giftPaginator = null;
        if ($type === 'buy_x_get_y_gift') {
            $giftSource = (string) ($rule['gift_source'] ?? 'same_as_qualifying');
            $giftScope = $giftSource === 'specific_targets' ? ($rule['gift_scope'] ?? null) : null;
            $minAgorot = $rule['gift_min_price_agorot'] ?? null;
            $maxAgorot = $rule['gift_max_price_agorot'] ?? null;

            $giftDetails = [
                'buy_quantity' => (int) ($rule['buy_quantity'] ?? 1),
                'gift_quantity' => (int) ($rule['gift_quantity'] ?? 1),
                'source' => $giftSource,
                'source_label' => __('promotional_offers.gift_sources.'.$giftSource),
                'scope' => $giftScope,
                'scope_label' => $giftScope ? __('promotional_offers.scopes.'.$giftScope) : null,
                'chips' => $giftSource === 'specific_targets' ? $this->buildTargetChips($offer, 'gift', $giftScope) : [],
                'selection_mode' => (string) ($rule['gift_selection_mode'] ?? 'automatic'),
                'selection_mode_label' => __('promotional_offers.gift_selection_modes.'.($rule['gift_selection_mode'] ?? 'automatic')),
                'comparison_basis_label' => __('promotional_offers.gift_price_bases.'.($rule['gift_price_comparison_basis'] ?? 'original_price')),
                'priority_label' => __('promotional_offers.gift_priorities.'.($rule['gift_selection_priority'] ?? 'lowest_price')),
                'min_price' => $minAgorot !== null ? Money::fromAgorot((int) $minAgorot) : null,
                'max_price' => $maxAgorot !== null ? Money::fromAgorot((int) $maxAgorot) : null,
                'must_not_exceed_bought_price' => (bool) ($rule['gift_must_not_exceed_bought_price'] ?? false),
            ];

            if ($giftSource === 'specific_targets' && $giftScope !== null) {
                $giftQuery = $this->matchingProductsQuery($offer, 'gift', $giftScope, $audience);
                $giftPaginator = $giftQuery
                    ->paginate(12, ['*'], 'gifts_page', max(1, $giftsPage))
                    ->withQueryString();
                $giftPaginator->setCollection(
                    $giftPaginator->getCollection()->map(fn (Product $p) => $this->catalog->presentProduct($p, $audience))
                );
            }
        }

        return array_merge($base, [
            'required_quantity' => $type === 'quantity_fixed_price' ? (int) ($rule['required_quantity'] ?? 0) : null,
            'fixed_total_price' => $type === 'quantity_fixed_price' ? Money::fromAgorot((int) ($rule['fixed_total_price_agorot'] ?? 0)) : null,
            'bundle_price' => $type === 'fixed_price_bundle' ? Money::fromAgorot((int) ($rule['bundle_price_agorot'] ?? 0)) : null,
            'qualifying_products' => $qualifyingPaginator,
            'bundle_components' => $bundleComponents,
            'bundle_products' => $bundleProducts,
            'gift_details' => $giftDetails,
            'gift_products' => $giftPaginator,
            'interactive_config' => $this->buildInteractiveConfig($offer, $audience),
        ]);
    }

    /**
     * Build non-sensitive client metadata (IDs, labels, required counts only — zero confidential prices) for offer-to-cart UX.
     *
     * @return array<string, mixed>
     */
    private function buildInteractiveConfig(PromotionalOffer $offer, string $audience): array
    {
        $rule = $offer->rule_config ?? [];
        $type = $offer->offer_type;
        $isRetail = $audience !== 'wholesale';

        $qualifyingAll = $type !== 'fixed_price_bundle' && $offer->qualifying_scope === 'all';
        $qualifyingVariantIds = [];
        if ($type !== 'fixed_price_bundle' && ! $qualifyingAll) {
            $qualifyingVariantIds = ProductVariant::query()
                ->where('is_active', true)
                ->whereIn('product_id', $this->matchingProductsQuery($offer, 'qualifying', $offer->qualifying_scope, $audience)->select('products.id'))
                ->when($offer->qualifying_scope === 'variants', function (Builder $q) use ($offer): void {
                    $vids = $offer->targets->where('role', 'qualifying')->pluck('variant_id')->filter()->all();
                    $q->whereIn('id', $vids ?: [0]);
                })
                ->limit(500)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $bundleBuilder = [];
        if ($type === 'fixed_price_bundle') {
            foreach ($offer->bundleItems as $item) {
                $options = [];
                if ($item->item_type === 'variant' && $item->variant) {
                    $v = $item->variant;
                    $p = $v->product;
                    if ($p !== null && $v->isPurchasable($p, $audience)) {
                        $options[] = [
                            'variant_id' => $v->id,
                            'product_id' => $v->product_id,
                            'label' => trim(($p->localized('name') ?? '').' — '.($v->localized('label') ?? '')),
                            'max_qty' => ($isRetail && $p->product_type === 'perfume') ? min(2, $v->stock_quantity) : min(99, $v->stock_quantity),
                        ];
                    }
                } elseif ($item->product) {
                    $p = $item->product;
                    foreach ($p->activeVariants as $v) {
                        if ($v->isPurchasable($p, $audience)) {
                            $options[] = [
                                'variant_id' => $v->id,
                                'product_id' => $v->product_id,
                                'label' => trim(($p->localized('name') ?? '').' — '.($v->localized('label') ?? '')),
                                'max_qty' => ($isRetail && $p->product_type === 'perfume') ? min(2, $v->stock_quantity) : min(99, $v->stock_quantity),
                            ];
                        }
                    }
                }
                $bundleBuilder[] = [
                    'quantity' => $item->quantity,
                    'title' => $this->bundleItemLabel($item),
                    'options' => $options,
                ];
            }
        }

        $giftOptions = [];
        if ($type === 'buy_x_get_y_gift' && ($rule['gift_selection_mode'] ?? 'automatic') === 'customer_choice') {
            $giftSource = (string) ($rule['gift_source'] ?? 'same_as_qualifying');
            $giftRole = $giftSource === 'same_as_qualifying' ? 'qualifying' : 'gift';
            $giftScope = $giftSource === 'same_as_qualifying' ? $offer->qualifying_scope : ($rule['gift_scope'] ?? null);
            $giftProdIds = $this->matchingProductsQuery($offer, $giftRole, $giftScope, $audience)->limit(60)->pluck('products.id')->all();
            if ($giftProdIds !== []) {
                $variants = ProductVariant::query()
                    ->with('product')
                    ->whereIn('product_id', $giftProdIds)
                    ->where('is_active', true)
                    ->where('stock_quantity', '>', 0)
                    ->when($audience === 'wholesale', fn (Builder $q) => $q->whereNotNull('wholesale_price_agorot')->where('wholesale_price_agorot', '>', 0))
                    ->limit(80)
                    ->get();
                foreach ($variants as $v) {
                    if ($offer->matchesVariant($v, 'gift')) {
                        $giftOptions[] = [
                            'variant_id' => $v->id,
                            'label' => trim(($v->product?->localized('name') ?? '').' — '.($v->localized('label') ?? '')),
                        ];
                    }
                }
            }
        }

        return [
            'offer_id' => $offer->id,
            'offer_type' => $type,
            'required_quantity' => $type === 'quantity_fixed_price' ? (int) ($rule['required_quantity'] ?? 2) : ($type === 'buy_x_get_y_gift' ? (int) ($rule['buy_quantity'] ?? 1) : 0),
            'gift_quantity' => $type === 'buy_x_get_y_gift' ? (int) ($rule['gift_quantity'] ?? 1) : 0,
            'gift_selection_mode' => $type === 'buy_x_get_y_gift' ? (string) ($rule['gift_selection_mode'] ?? 'automatic') : null,
            'qualifying_all' => $qualifyingAll,
            'qualifying_variant_ids' => $qualifyingVariantIds,
            'bundle_builder' => $bundleBuilder,
            'gift_options' => $giftOptions,
        ];
    }

    private function matchingProductsQuery(PromotionalOffer $offer, string $role, ?string $scope, string $audience): Builder
    {
        $query = $this->catalog->storefrontQuery([], null, $audience);

        if ($audience === 'wholesale') {
            $query->whereHas('activeVariants', fn (Builder $v) => $v->whereNotNull('wholesale_price_agorot')->where('wholesale_price_agorot', '>', 0));
        }

        if ($scope === 'all' || $scope === null) {
            return $query;
        }

        $targets = $offer->targets->where('role', $role);

        if ($scope === 'categories') {
            $ids = $targets->pluck('category_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
            $query->whereHas('categories', fn (Builder $c) => $c->whereNull('categories.deleted_at')->where('categories.is_visible', true)->whereIn('categories.id', $ids ?: [0]));
        } elseif ($scope === 'brands') {
            $ids = $targets->pluck('brand_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
            $query->whereIn('brand_id', $ids ?: [0])
                ->whereHas('brand', fn (Builder $b) => $b->whereNull('deleted_at')->where('is_visible', true));
        } elseif ($scope === 'products') {
            $ids = $targets->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
            $query->whereIn('products.id', $ids ?: [0]);
        } elseif ($scope === 'variants') {
            $ids = $targets->pluck('variant_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
            $query->whereHas('activeVariants', fn (Builder $v) => $v->whereIn('product_variants.id', $ids ?: [0]));
        }

        return $query;
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    private function buildTargetChips(PromotionalOffer $offer, string $role, ?string $scope): array
    {
        if ($scope === 'all' || $scope === null) {
            return [];
        }

        $chips = [];
        foreach ($offer->targets->where('role', $role) as $target) {
            /** @var PromotionalOfferTarget $target */
            if ($target->target_type === 'category' && $target->category && ! $target->category->trashed() && $target->category->is_visible) {
                $chips[] = [
                    'label' => (string) $target->category->localized('name'),
                    'url' => route('catalog.index', ['category_id' => $target->category->id]),
                ];
            } elseif ($target->target_type === 'brand' && $target->brand && ! $target->brand->trashed() && $target->brand->is_visible) {
                $chips[] = [
                    'label' => (string) $target->brand->localized('name'),
                    'url' => route('catalog.index', ['brands' => [$target->brand->id]]),
                ];
            } elseif ($target->target_type === 'product' && $target->product && ! $target->product->trashed() && $target->product->isPublishedNow()) {
                $chips[] = [
                    'label' => (string) $target->product->localized('name'),
                    'url' => route('catalog.product', $target->product),
                ];
            } elseif ($target->target_type === 'variant' && $target->variant && ! $target->variant->trashed() && $target->variant->is_active && $target->variant->product && ! $target->variant->product->trashed() && $target->variant->product->isPublishedNow()) {
                $chips[] = [
                    'label' => trim(($target->variant->product->localized('name') ?? '').' — '.($target->variant->localized('label') ?? '')),
                    'url' => route('catalog.product', $target->variant->product),
                ];
            }
        }

        return $chips;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBundleComponent(PromotionalOfferBundleItem $item, string $audience): array
    {
        if ($item->item_type === 'variant' && $item->variant) {
            $variant = $item->variant;
            $product = $variant->product;
            $priced = $this->pricing->priceVariant($variant, $audience);
            $wsUnavailable = (bool) ($priced['wholesale_unavailable'] ?? false);
            $purchasable = ! $wsUnavailable && $product !== null && $variant->isPurchasable($product, $audience);

            return [
                'quantity' => $item->quantity,
                'item_type' => 'variant',
                'product_name' => $product?->localized('name') ?? '',
                'variant_label' => $variant->localized('label') ?? '',
                'product_url' => $product && ! $product->trashed() && $product->isPublishedNow() ? route('catalog.product', $product) : null,
                'unit_price' => $wsUnavailable ? null : $priced['final_price'],
                'availability' => $wsUnavailable ? 'wholesale_unavailable' : ($product?->is_coming_soon ? 'coming_soon' : ($purchasable ? 'available' : 'sold_out')),
            ];
        }

        $product = $item->product;
        $starting = ($product && ! $product->trashed()) ? $this->pricing->startingPriceForProduct($product, $audience) : null;
        $wsUnavailable = $audience === 'wholesale' && $starting === null;
        $availability = $wsUnavailable
            ? 'wholesale_unavailable'
            : ($product?->availabilityState() ?? 'sold_out');

        return [
            'quantity' => $item->quantity,
            'item_type' => 'product',
            'product_name' => $product?->localized('name') ?? '',
            'variant_label' => null,
            'product_url' => $product && ! $product->trashed() && $product->isPublishedNow() ? route('catalog.product', $product) : null,
            'unit_price' => $starting['final_price'] ?? null,
            'availability' => $availability,
        ];
    }

    private function bundleItemLabel(PromotionalOfferBundleItem $item): string
    {
        if ($item->item_type === 'variant' && $item->variant) {
            $pName = $item->variant->product?->localized('name') ?? '';
            $vLabel = $item->variant->localized('label') ?? '';

            return trim("{$pName} — {$vLabel}");
        }

        return $item->product?->localized('name') ?? '';
    }

    /**
     * @param  Collection<int, PromotionalOffer>  $offers
     * @return array<string, array{card_url: string, detail_url: string, alt: string}>
     */
    private function preloadScopeCoverImages(Collection $offers, string $audience): array
    {
        $map = [];
        if ($offers->isEmpty()) {
            return $map;
        }

        $categoryIds = [];
        $brandIds = [];
        $needsAllFallback = false;

        foreach ($offers as $offer) {
            if ($offer->offer_type === 'fixed_price_bundle') {
                continue;
            }
            if ($offer->qualifying_scope === 'categories') {
                foreach ($offer->targets->where('role', 'qualifying') as $t) {
                    if ($t->category_id) {
                        $categoryIds[] = (int) $t->category_id;
                    }
                }
            } elseif ($offer->qualifying_scope === 'brands') {
                foreach ($offer->targets->where('role', 'qualifying') as $t) {
                    if ($t->brand_id) {
                        $brandIds[] = (int) $t->brand_id;
                    }
                }
            } elseif ($offer->qualifying_scope === 'all') {
                $needsAllFallback = true;
            }
        }

        if ($categoryIds === [] && $brandIds === [] && ! $needsAllFallback) {
            return $map;
        }

        $query = Product::query()
            ->published()
            ->whereHas('images')
            ->with(['images.mediaAsset', 'categories']);

        if ($audience === 'wholesale') {
            $query->whereHas('activeVariants', fn (Builder $v) => $v->whereNotNull('wholesale_price_agorot')->where('wholesale_price_agorot', '>', 0));
        } else {
            $query->whereHas('activeVariants');
        }

        if (! $needsAllFallback) {
            $query->where(function (Builder $sub) use ($categoryIds, $brandIds): void {
                if ($brandIds !== []) {
                    $sub->orWhereIn('brand_id', array_unique($brandIds));
                }
                if ($categoryIds !== []) {
                    $sub->orWhereHas('categories', fn (Builder $c) => $c->whereIn('categories.id', array_unique($categoryIds)));
                }
            });
        }

        $products = $query->orderBy('sort_order')->orderBy('id')->limit(60)->get();

        foreach ($products as $product) {
            $formatted = $this->formatProductImage($product);
            if ($formatted === null) {
                continue;
            }
            if (! isset($map['all'])) {
                $map['all'] = $formatted;
            }
            if ($product->brand_id && ! isset($map["brand:{$product->brand_id}"])) {
                $map["brand:{$product->brand_id}"] = $formatted;
            }
            foreach ($product->categories as $cat) {
                if (! isset($map["category:{$cat->id}"])) {
                    $map["category:{$cat->id}"] = $formatted;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, array{card_url: string, detail_url: string, alt: string}>  $fallbacks
     * @return array{card_url: string, detail_url: string, alt: string}|null
     */
    private function resolveOfferImage(PromotionalOffer $offer, array $fallbacks): ?array
    {
        if ($offer->offer_type === 'fixed_price_bundle') {
            foreach ($offer->bundleItems as $item) {
                $product = $item->item_type === 'variant' ? $item->variant?->product : $item->product;
                if ($product !== null && ! $product->trashed() && $product->isPublishedNow()) {
                    $formatted = $this->formatProductImage($product);
                    if ($formatted !== null) {
                        return $formatted;
                    }
                }
            }

            return null;
        }

        foreach ($offer->targets->where('role', 'qualifying') as $target) {
            if ($target->target_type === 'product' && $target->product && ! $target->product->trashed() && $target->product->isPublishedNow()) {
                $formatted = $this->formatProductImage($target->product);
                if ($formatted !== null) {
                    return $formatted;
                }
            }
            if ($target->target_type === 'variant' && $target->variant?->product && ! $target->variant->product->trashed() && $target->variant->product->isPublishedNow()) {
                $formatted = $this->formatProductImage($target->variant->product);
                if ($formatted !== null) {
                    return $formatted;
                }
            }
            if ($target->target_type === 'brand' && $target->brand_id && isset($fallbacks["brand:{$target->brand_id}"])) {
                return $fallbacks["brand:{$target->brand_id}"];
            }
            if ($target->target_type === 'category' && $target->category_id && isset($fallbacks["category:{$target->category_id}"])) {
                return $fallbacks["category:{$target->category_id}"];
            }
        }

        if ($offer->qualifying_scope === 'all' && isset($fallbacks['all'])) {
            return $fallbacks['all'];
        }

        return null;
    }

    /**
     * @return array{card_url: string, detail_url: string, alt: string}|null
     */
    private function formatProductImage(Product $product): ?array
    {
        /** @var ProductImage|null $img */
        $img = $product->images->first(fn (ProductImage $image) => (bool) ($image->url('card') || $image->url('detail')));
        if ($img === null) {
            return null;
        }

        $cardUrl = $img->url('card') ?: $img->url('detail');
        $detailUrl = $img->url('detail') ?: $cardUrl;
        if (! $cardUrl) {
            return null;
        }

        return [
            'card_url' => $cardUrl,
            'detail_url' => $detailUrl ?: $cardUrl,
            'alt' => (string) ($img->localized('alt') ?: $product->localized('name') ?: ''),
        ];
    }

    private function constrainPublishedAudienceProduct(Builder $query, string $audience, CarbonInterface $at): void
    {
        $query->whereNull('products.deleted_at')
            ->where(function (Builder $pub) use ($at): void {
                $pub->where('products.publication_status', 'published')
                    ->orWhere(function (Builder $sched) use ($at): void {
                        $sched->where('products.publication_status', 'scheduled')
                            ->whereNotNull('products.published_at')
                            ->where('products.published_at', '<=', $at);
                    });
            })
            ->whereHas('variants', function (Builder $v) use ($audience): void {
                $v->whereNull('product_variants.deleted_at')->where('product_variants.is_active', true);
                if ($audience === 'wholesale') {
                    $v->whereNotNull('product_variants.wholesale_price_agorot')
                        ->where('product_variants.wholesale_price_agorot', '>', 0);
                }
            });
    }

    private function constrainActiveAudienceVariant(Builder $query, string $audience, CarbonInterface $at): void
    {
        $query->whereNull('product_variants.deleted_at')
            ->where('product_variants.is_active', true)
            ->when($audience === 'wholesale', fn (Builder $q) => $q->whereNotNull('product_variants.wholesale_price_agorot')->where('product_variants.wholesale_price_agorot', '>', 0))
            ->whereHas('product', function (Builder $p) use ($at): void {
                $p->whereNull('products.deleted_at')
                    ->where(function (Builder $pub) use ($at): void {
                        $pub->where('products.publication_status', 'published')
                            ->orWhere(function (Builder $sched) use ($at): void {
                                $sched->where('products.publication_status', 'scheduled')
                                    ->whereNotNull('products.published_at')
                                    ->where('products.published_at', '<=', $at);
                            });
                    });
            });
    }

    /**
     * @return list<string>
     */
    private function cardRelations(): array
    {
        return [
            'targets.category',
            'targets.brand',
            'targets.product.images.mediaAsset',
            'targets.variant.product.images.mediaAsset',
            'bundleItems.product.activeVariants',
            'bundleItems.product.images.mediaAsset',
            'bundleItems.variant.offerAllocations.offer',
            'bundleItems.variant.product.images.mediaAsset',
        ];
    }
}
