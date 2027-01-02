<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Product;
use App\Models\PromotionalOffer;
use App\Models\StoreSetting;
use App\Services\CatalogService;
use App\Services\HomePicksService;
use App\Services\HomePriceFilterService;
use App\Services\PromotionalOfferStorefrontService;
use App\Support\PricingAudience;
use App\Support\PublicCatalogCache;
use App\Support\RequestSchema;
use App\Support\StorefrontSeo;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CatalogController extends Controller
{
    public function __construct(
        private CatalogService $catalog,
        private PricingAudience $audience
    ) {}

    public function index(Request $request, ?string $collection = null)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'ids' => ['nullable', 'array', 'max:50'],
            'ids.*' => ['integer', 'min:1'],
            'type' => ['nullable', 'in:perfume,bakhoor,gift_box'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'brands' => ['nullable', 'array', 'max:50'],
            'brands.*' => ['integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'availability' => ['nullable', 'in:available,sold_out,coming_soon'],
            'variant_label' => ['nullable', 'string', 'max:120'],
            'min_price' => ['nullable', 'numeric', 'regex:/^\d+(?:\.\d{1,2})?$/', 'min:0', 'max:10000000'],
            'max_price' => ['nullable', 'numeric', 'regex:/^\d+(?:\.\d{1,2})?$/', 'min:0', 'max:10000000'],
            'sort' => ['nullable', 'in:order,newest,price_asc,price_desc,discount_desc'],
            'gender' => ['nullable', 'in:men,women,unisex'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        if (! empty($filters['gender'])) {
            $filters['perfume_gender'] = $filters['gender'];
        }
        if (isset($filters['min_price'], $filters['max_price']) && (float) $filters['min_price'] > (float) $filters['max_price']) {
            throw ValidationException::withMessages(['max_price' => __('validation.gte.numeric', ['attribute' => 'max_price', 'value' => $filters['min_price']])]);
        }
        $audience = $this->audience->resolve($request->user());
        $promotionalOffers = $collection === 'offers' && config('promotions.storefront_enabled', true) && RequestSchema::hasTable('promotional_offers')
            ? app(PromotionalOfferStorefrontService::class)->paginateOffers($audience, null, 12, $request->user(), 'promotions_page')
            : null;
        $products = $this->catalog->storefrontQuery($filters, $collection, $audience)
            ->without('categories')
            ->paginate(18)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'audience' => $audience,
                'collection' => $collection ?? 'all',
                'products' => $products->through(fn (Product $product) => $this->catalog->presentProduct($product, $audience)),
            ]);
        }

        if ($request->header('X-Catalog-Partial') === '1') {
            return response()->view('catalog.storefront.results', [
                'products' => $products, 'audience' => $audience, 'catalogService' => $this->catalog, 'collection' => $collection, 'promotionalOffers' => $promotionalOffers,
            ])->header('Cache-Control', 'private, no-store')->header('Vary', 'Cookie');
        }

        $brands = PublicCatalogCache::visibleBrands();
        $categories = PublicCatalogCache::visibleCategories();
        $seo = app(StorefrontSeo::class);
        $brandIds = array_values(array_filter(array_map('intval', (array) $request->query('brands', []))));
        $singleBrandId = count($brandIds) === 1 ? $brandIds[0] : ($request->integer('brand_id') > 0 ? $request->integer('brand_id') : 0);
        $selectedBrand = $singleBrandId > 0 ? $brands->find($singleBrandId) : null;
        $category = $request->integer('category_id') > 0 ? $categories->find($request->integer('category_id')) : null;
        $seoMetadata = match (true) {
            $category !== null => $seo->metadata($category),
            $selectedBrand !== null => $seo->metadata($selectedBrand),
            default => $seo->collectionMetadata($collection ?? 'all'),
        };

        $response = response()->view('catalog.storefront.index', [
            'products' => $products,
            'seoMetadata' => $seoMetadata,
            'pageTitle' => $seoMetadata['title'] ?? null,
            'collection' => $collection ?? 'all',
            'audience' => $audience,
            'brands' => $brands,
            'categories' => $categories,
            'catalogService' => $this->catalog,
            'promotionalOffers' => $promotionalOffers,
        ]);

        return $collection === 'offers' ? $response->header('Cache-Control', 'private, no-store')->header('Vary', 'Cookie') : $response;
    }

    public function brands(Request $request)
    {
        if (! $request->expectsJson()) {
            return redirect()->route('catalog.index', $request->query(), 301);
        }

        $brands = Brand::visible()->orderBy('sort_order')->paginate(24);

        if ($request->expectsJson()) {
            return response()->json([
                'brands' => $brands->through(fn (Brand $brand) => [
                    'id' => $brand->id,
                    'name' => $brand->localized('name'),
                    'slug' => $brand->localized('slug'),
                    'description' => $brand->localized('description'),
                ]),
            ]);
        }

        return view('catalog.storefront.brands', compact('brands'));
    }

    public function homeOffers(Request $request)
    {
        $audience = $this->audience->resolve($request->user());

        return response()->json([
            'html' => view('components.featured-perfumes', ['collection' => 'offers', 'items' => $this->catalog->homeOfferItems($audience), 'banner' => null])->render(),
            'server_now' => now()->getTimestampMs(),
            'next_boundary' => $this->catalog->homeOfferBoundary($audience),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function brand(Request $request, Brand $brand)
    {
        abort_unless($brand->is_visible && ! $brand->trashed(), 404);

        if (! $request->expectsJson()) {
            $params = ['brands' => [$brand->id]];
            if (in_array($request->query('lang'), config('app.supported_locales', ['ar', 'en', 'he']), true)) {
                $params['lang'] = $request->query('lang');
            }

            return redirect()->route('catalog.index', $params, 301);
        }

        $products = $this->catalog->storefrontQuery(['brand_id' => $brand->id], null, $this->audience->resolve($request->user()))->paginate(18)->withQueryString();
        $audience = $this->audience->resolve($request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'audience' => $audience,
                'brand' => [
                    'id' => $brand->id,
                    'name' => $brand->localized('name'),
                    'slug' => $brand->localized('slug'),
                ],
                'products' => $products->through(fn (Product $product) => $this->catalog->presentProduct($product, $audience)),
            ]);
        }

        return view('catalog.storefront.index', [
            'products' => $products,
            'collection' => 'brand',
            'brand' => $brand,
            'seoMetadata' => app(StorefrontSeo::class)->metadata($brand),
            'audience' => $audience,
            'brands' => PublicCatalogCache::visibleBrands(),
            'categories' => PublicCatalogCache::visibleCategories(),
            'catalogService' => $this->catalog,
        ]);
    }

    public function show(Request $request, Product $product)
    {
        abort_unless($product->isPublishedNow(), 404);

        $audience = $this->audience->resolve($request->user());
        abort_unless(in_array($product->audience, [null, 'both', $audience], true), 404);

        $product->load(['brand', 'categories', 'activeVariants.offerAllocations.offer', 'images.mediaAsset']);

        $presented = $this->catalog->presentProduct($product, $audience);

        $retailPurchaseLimit = 99;
        if ($product->product_type === 'perfume' && $audience !== 'wholesale') {
            $retailPurchaseLimit = StoreSetting::current()->effectiveRetailPerfumeLimit();
            if (RequestSchema::hasTable('promotional_offers')
                && RequestSchema::hasColumn('promotional_offers', 'allow_limit_exception')) {
                $exceptionOffers = PromotionalOffer::query()
                    ->where('audience', 'retail')
                    ->where('targeting_mode', 'audience')
                    ->where('allow_limit_exception', true)
                    ->where('exception_max_quantity', '>', $retailPurchaseLimit)
                    ->eligibleNow()
                    ->with(['targets.category', 'targets.brand', 'targets.product', 'targets.variant.product', 'bundleItems'])
                    ->get();

                foreach ($exceptionOffers as $exOffer) {
                    foreach ($product->activeVariants as $v) {
                        if ($exOffer->matchesVariant($v, 'qualifying')) {
                            $retailPurchaseLimit = max($retailPurchaseLimit, (int) $exOffer->exception_max_quantity);
                        }
                    }
                }
            }
        }

        if ($request->expectsJson() && $request->boolean('compact')) {
            return response()->json([
                'audience' => $audience,
                'product' => $presented,
                'recommendations' => [],
            ]);
        }

        $recommendations = $this->catalog->similarProducts($product, 13, $audience);

        if ($request->expectsJson()) {
            return response()->json([
                'audience' => $audience,
                'product' => $presented,
                'recommendations' => $recommendations->map(
                    fn (Product $rec) => $this->catalog->presentProduct($rec, $audience)
                )->values()->all(),
            ]);
        }

        return view('catalog.storefront.show', [
            'structured' => app(StorefrontSeo::class)->product($product, $presented),
            'seoMetadata' => app(StorefrontSeo::class)->metadata($product),
            'product' => $product,
            'presented' => $presented,
            'audience' => $audience,
            'retailPurchaseLimit' => $retailPurchaseLimit,
            'recommendations' => $recommendations,
            'catalogService' => $this->catalog,
        ]);
    }

    public function related(Request $request, Product $product)
    {
        abort_unless($product->isPublishedNow(), 404);
        $offset = $request->validate(['offset' => ['required', 'integer', 'min:12', 'max:120']])['offset'];
        $product->load('categories');
        $audience = $this->audience->resolve($request->user());
        abort_unless(in_array($product->audience, [null, 'both', $audience], true), 404);
        $items = $this->catalog->similarProducts($product, $offset + 13, $audience);
        $html = $items->slice($offset, 12)->map(fn (Product $item) => view('components.product-card', [
            'item' => $this->catalog->presentProduct($item, $audience),
        ])->render())->implode('');

        return response()->json(['html' => $html, 'has_more' => $items->count() > $offset + 12, 'next_offset' => $offset + 12])
            ->header('Cache-Control', 'private, no-store');
    }

    public function slug(string $slug)
    {
        $product = Product::published()
            ->where(fn ($query) => $query->whereNull('audience')->orWhereIn('audience', ['both', 'retail']))
            ->where(fn ($query) => $query
                ->where('slug_ar', $slug)
                ->orWhere('slug_en', $slug)
                ->orWhere('slug_he', $slug))
            ->firstOrFail();

        return redirect()->route('catalog.product', $product, 301);
    }

    public function homePicks(Request $request, HomePicksService $picks)
    {
        $audience = $this->audience->resolve($request->user());
        $offset = max(0, $request->integer('offset', 0));
        $limit = max(1, min(12, $request->integer('limit', 12)));
        $data = $picks->storefrontItems($audience, $limit, $offset);

        $html = '';
        foreach ($data['items'] as $item) {
            $html .= view('components.product-card', ['item' => $item])->render();
        }

        return response()->json([
            'html' => $html,
            'has_more' => $data['has_more'],
            'next_offset' => $offset + $data['items']->count(),
            'version' => $data['version'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function homePerfumes(Request $request)
    {
        $gender = in_array($request->query('gender'), Product::PERFUME_GENDERS, true)
            ? $request->query('gender')
            : 'men';
        $perPage = max(1, min(48, $request->integer('per_page', 12)));
        $page = max(1, $request->integer('page', 1));
        $audience = $this->audience->resolve($request->user());

        $paginator = $this->catalog
            ->storefrontQuery(['perfume_gender' => $gender, 'sort' => 'newest_created'], 'perfumes', $audience)
            ->paginate($perPage, ['*'], 'f09_page', $page);

        if ($paginator->lastPage() > 0 && $page > $paginator->lastPage()) {
            $paginator = $this->catalog
                ->storefrontQuery(['perfume_gender' => $gender, 'sort' => 'newest_created'], 'perfumes', $audience)
                ->paginate($perPage, ['*'], 'f09_page', $paginator->lastPage());
        }

        $items = $paginator->getCollection()->map(fn (Product $product) => $this->catalog->presentProduct($product, $audience));

        return response()->json([
            'html' => view('components.home-perfumes-grid', [
                'items' => $items,
                'paginator' => $paginator,
                'gender' => $gender,
                'perPage' => $perPage,
            ])->render(),
            'gender' => $gender,
            'page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $perPage,
            'catalog_url' => route('catalog.perfumes', ['gender' => $gender]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function homePriceProducts(Request $request, HomePriceFilterService $priceService)
    {
        $activeFilters = $priceService->activeFilters();
        $filterId = $request->integer('filter_id');
        $selected = $activeFilters->firstWhere('id', $filterId) ?? $priceService->defaultActiveFilter($activeFilters);

        abort_if($selected === null, 404);

        $perPage = $request->integer('per_page', 12) === 6 ? 6 : 12;
        $page = max(1, $request->integer('page', 1));
        $audience = $this->audience->resolve($request->user());

        $paginator = $this->catalog
            ->priceBracketQuery($selected->threshold_agorot, $audience, $selected->minimum_agorot ?? 0)
            ->paginate($perPage, ['*'], 'f10_page', $page);

        if ($paginator->lastPage() > 0 && $page > $paginator->lastPage()) {
            $paginator = $this->catalog
                ->priceBracketQuery($selected->threshold_agorot, $audience, $selected->minimum_agorot ?? 0)
                ->paginate($perPage, ['*'], 'f10_page', $paginator->lastPage());
        }

        $items = $paginator->getCollection()->map(fn (Product $product) => $this->catalog->presentProduct($product, $audience));

        return response()->json([
            'html' => view('components.home-price-grid', [
                'items' => $items,
                'paginator' => $paginator,
                'selectedFilter' => $selected,
                'perPage' => $perPage,
            ])->render(),
            'filter_id' => $selected->id,
            'page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $perPage,
        ])->header('Cache-Control', 'private, no-store');
    }
}
