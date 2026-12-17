<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogService;
use App\Support\PricingAudience;
use App\Support\StorefrontSeo;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(
        private CatalogService $catalog,
        private PricingAudience $audience
    ) {}

    public function index(Request $request, ?string $collection = null)
    {
        $filters = $request->only(['q', 'type', 'brand_id', 'category_id', 'availability', 'variant_label', 'min_price', 'max_price', 'sort']);
        $audience = $this->audience->resolve($request->user());
        $products = $this->catalog->storefrontQuery($filters, $collection, $audience)->paginate(18)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'audience' => $audience,
                'collection' => $collection ?? 'all',
                'products' => $products->through(fn (Product $product) => $this->catalog->presentProduct($product, $audience)),
            ]);
        }

        $brands = Brand::visible()->orderBy('sort_order')->get();
        $categories = Category::visible()->orderBy('sort_order')->get();
        $category = $categories->find($request->integer('category_id'));

        return view('catalog.storefront.index', [
            'products' => $products,
            'seoMetadata' => $category ? app(StorefrontSeo::class)->metadata($category) : [],
            'collection' => $collection ?? 'all',
            'audience' => $audience,
            'brands' => $brands,
            'categories' => $categories,
            'catalogService' => $this->catalog,
        ]);
    }

    public function brands(Request $request)
    {
        $brands = Brand::visible()->orderBy('sort_order')->paginate(24);

        if ($request->expectsJson()) {
            return response()->json([
                'brands' => $brands->through(fn (Brand $brand) => [
                    'id' => $brand->id,
                    'internal_code' => $brand->internal_code,
                    'name' => $brand->localized('name'),
                    'slug' => $brand->localized('slug'),
                    'description' => $brand->localized('description'),
                ]),
            ]);
        }

        return view('catalog.storefront.brands', compact('brands'));
    }

    public function brand(Request $request, Brand $brand)
    {
        abort_unless($brand->is_visible && ! $brand->trashed(), 404);

        $products = $this->catalog->storefrontQuery(['brand_id' => $brand->id])->paginate(18)->withQueryString();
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
            'brands' => Brand::visible()->orderBy('sort_order')->get(),
            'categories' => Category::visible()->orderBy('sort_order')->get(),
            'catalogService' => $this->catalog,
        ]);
    }

    public function show(Request $request, Product $product)
    {
        abort_unless($product->isPublishedNow(), 404);

        $product->load(['brand', 'categories', 'activeVariants', 'images.mediaAsset']);

        $availability = $product->availabilityState();
        if ($availability === 'sold_out' && ! $product->allow_sold_out_page) {
            abort(404);
        }

        $audience = $this->audience->resolve($request->user());
        $presented = $this->catalog->presentProduct($product, $audience);

        $recommendations = $availability === 'sold_out'
            ? $this->catalog->similarProducts($product, 6)
            : collect();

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
            'recommendations' => $recommendations,
            'catalogService' => $this->catalog,
        ]);
    }
}
