<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\ProductVariantRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function __construct(private CatalogService $catalog) {}

    public function index(Request $request)
    {
        Gate::authorize('catalog.manage_products');

        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(Product::TYPES)],
            'status' => ['nullable', Rule::in(Product::PUBLICATION_STATUSES)],
            'archived' => ['nullable', 'in:0,1'],
        ]);

        $query = Product::query()->with(['brand', 'categories', 'variants']);
        if (($filter['archived'] ?? '0') === '1') {
            $query->onlyTrashed();
        } else {
            $query->withTrashed();
        }

        if (($q = trim((string) ($filter['q'] ?? ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereLike('internal_code', "%{$q}%");
            });
        }
        if (! empty($filter['type'])) {
            $query->where('product_type', $filter['type']);
        }
        if (! empty($filter['status'])) {
            $query->where('publication_status', $filter['status']);
        }

        $products = $query->orderBy('sort_order')->latest('id')->paginate(20)->withQueryString();

        return view('catalog.admin.products.index', compact('products'));
    }

    public function create()
    {
        Gate::authorize('catalog.manage_products');

        return view('catalog.admin.products.form', [
            'product' => null,
            'brands' => Brand::orderBy('sort_order')->get(),
            'categories' => Category::orderBy('sort_order')->get(),
        ]);
    }

    public function store(ProductRequest $request)
    {
        $product = $this->catalog->createProduct($request->validated());

        return $request->expectsJson()
            ? response()->json(['product' => $product], 201)
            : redirect()->route('admin.products.show', $product)->with('notice', __('catalog.saved'));
    }

    public function show(Product $product)
    {
        Gate::authorize('catalog.manage_products');
        $product->load(['brand', 'categories', 'variants', 'images']);

        return view('catalog.admin.products.show', compact('product'));
    }

    public function edit(Product $product)
    {
        Gate::authorize('catalog.manage_products');
        $product->load(['categories', 'variants']);

        return view('catalog.admin.products.form', [
            'product' => $product,
            'brands' => Brand::orderBy('sort_order')->get(),
            'categories' => Category::orderBy('sort_order')->get(),
        ]);
    }

    public function update(ProductRequest $request, Product $product)
    {
        $data = $request->validated();
        $version = (int) $data['version'];
        $product = $this->catalog->updateProduct($product, $data, $version);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $product)->with('notice', __('catalog.saved'));
    }

    public function publish(Request $request, Product $product)
    {
        Gate::authorize('catalog.publish');

        $data = $request->validate([
            'publication_status' => ['required', Rule::in(Product::PUBLICATION_STATUSES)],
            'published_at' => ['nullable', 'date', 'required_if:publication_status,scheduled'],
        ]);

        $this->catalog->updatePublication($product, $data['publication_status'], $data['published_at'] ?? null);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $product)->with('notice', __('catalog.saved'));
    }

    public function duplicate(Request $request, Product $product)
    {
        Gate::authorize('catalog.manage_products');
        $copy = $this->catalog->duplicateProduct($product);

        return $request->expectsJson()
            ? response()->json(['product' => $copy], 201)
            : redirect()->route('admin.products.edit', $copy)->with('notice', __('catalog.duplicated'));
    }

    public function archive(Request $request, Product $product)
    {
        Gate::authorize('catalog.archive_restore');
        $this->catalog->archiveProduct($product);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.index')->with('notice', __('catalog.archived'));
    }

    public function restore(Request $request, int $product)
    {
        Gate::authorize('catalog.archive_restore');
        $restored = $this->catalog->restoreProduct($product);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $restored)->with('notice', __('catalog.restored'));
    }

    public function storeVariant(ProductVariantRequest $request, Product $product)
    {
        $variant = $this->catalog->createVariant($product, $request->validated());

        return $request->expectsJson()
            ? response()->json(['variant' => $variant], 201)
            : redirect()->route('admin.products.show', $product)->with('notice', __('catalog.saved'));
    }

    public function updateVariant(ProductVariantRequest $request, ProductVariant $variant)
    {
        $variant = $this->catalog->updateVariant($variant, $request->validated(), $request->user());

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $variant->product_id)->with('notice', __('catalog.saved'));
    }

    public function destroyVariant(Request $request, ProductVariant $variant)
    {
        Gate::authorize('catalog.manage_products');
        $productId = $variant->product_id;
        $this->catalog->archiveVariant($variant);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.products.show', $productId)->with('notice', __('catalog.archived'));
    }
}
