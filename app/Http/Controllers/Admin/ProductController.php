<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\ProductVariantRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ClassificationGroup;
use App\Models\HomeCuratedItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CatalogService;
use App\Services\HomePicksService;
use App\Services\ProductOfferService;
use App\Support\RequestSchema;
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
            'gender' => ['nullable', 'in:men,women,unisex,uncategorized'],
            'archived' => ['nullable', 'in:0,1'],
        ]);

        $query = Product::query()
            ->select(['id', 'internal_code', 'name_ar', 'name_en', 'name_he', 'product_type',
                'brand_id', 'publication_status', 'deleted_at'])
            ->with('brand:id,name_ar,name_en,name_he')
            ->withCount('variants');
        if (($filter['archived'] ?? '0') === '1') {
            $query->onlyTrashed();
        } else {
            $query->withTrashed();
        }

        if (($q = trim((string) ($filter['q'] ?? ''))) !== '') {
            $hasGroupCode = RequestSchema::hasColumn('products', 'group_code');
            $hasBarcode = RequestSchema::hasColumn('product_variants', 'barcode');
            $query->where(function ($sub) use ($q, $hasGroupCode, $hasBarcode) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereLike('internal_code', "%{$q}%")
                    ->orWhereHas('variants', function ($vq) use ($q, $hasBarcode) {
                        $vq->whereLike('sku', "%{$q}%");
                        if ($hasBarcode) {
                            $vq->orWhereLike('barcode', "%{$q}%");
                        }
                    })
                    ->orWhereHas('brand', function ($bq) use ($q) {
                        $bq->whereLike('name_ar', "%{$q}%")
                            ->orWhereLike('name_en', "%{$q}%")
                            ->orWhereLike('name_he', "%{$q}%");
                    });
                if ($hasGroupCode) {
                    $sub->orWhereLike('group_code', "%{$q}%");
                }
            });
        }
        if (! empty($filter['type'])) {
            $query->where('product_type', $filter['type']);
        }
        if (! empty($filter['status'])) {
            $query->where('publication_status', $filter['status']);
        }
        if (! empty($filter['gender'])) {
            if ($filter['gender'] === 'uncategorized') {
                $query->where('product_type', 'perfume')->whereNull('perfume_gender');
            } else {
                $query->where('product_type', 'perfume')->where('perfume_gender', $filter['gender']);
            }
        }

        $products = $query->orderBy('sort_order')->latest('id')->paginate(20)->withQueryString();
        $pickedIds = HomeCuratedItem::query()
            ->where('section_key', HomePicksService::SECTION_KEY)
            ->whereIn('product_id', $products->pluck('id')->all())
            ->pluck('product_id')
            ->all();

        return view('catalog.admin.products.index', compact('products', 'pickedIds'));
    }

    public function create()
    {
        Gate::authorize('catalog.manage_products');

        return view('catalog.admin.products.form', [
            'product' => null,
            'brands' => Brand::orderBy('sort_order')->get(),
            'categories' => Category::orderBy('sort_order')->get(),
            'classificationGroups' => RequestSchema::hasTable('classification_groups')
                ? ClassificationGroup::with('values')->orderBy('sort_order')->orderBy('id')->get()
                : collect(),
            'inPicks' => false,
        ]);
    }

    public function searchRelated(Request $request)
    {
        Gate::authorize('catalog.manage_products');
        $q = trim((string) $request->query('q', ''));
        $excludeId = $request->integer('exclude_id');
        $hasBarcode = RequestSchema::hasColumn('product_variants', 'barcode');

        $query = Product::query()
            ->select(['id', 'internal_code', 'name_ar', 'name_en', 'name_he', 'brand_id'])
            ->with('brand:id,name_ar,name_en,name_he')
            ->when($excludeId > 0, fn ($sub) => $sub->where('id', '!=', $excludeId));

        if ($q !== '') {
            $query->where(function ($sub) use ($q, $hasBarcode) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereLike('internal_code', "%{$q}%")
                    ->orWhereHas('variants', function ($vq) use ($q, $hasBarcode) {
                        $vq->whereLike('sku', "%{$q}%");
                        if ($hasBarcode) {
                            $vq->orWhereLike('barcode', "%{$q}%");
                        }
                    })
                    ->orWhereHas('brand', function ($bq) use ($q) {
                        $bq->whereLike('name_ar', "%{$q}%")
                            ->orWhereLike('name_en', "%{$q}%")
                            ->orWhereLike('name_he', "%{$q}%");
                    });
            });
        }

        $items = $query->latest('id')->limit(15)->get()->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->localized('name'),
            'brand' => $p->brand?->localized('name') ?? '',
        ])->values();

        return response()->json(['items' => $items]);
    }

    public function store(ProductRequest $request)
    {
        $product = app(ProductOfferService::class)->create($request->user(), $request->validated());

        return $request->expectsJson()
            ? response()->json(['product' => $product, 'show_url' => route('admin.products.show', $product)], 201)
            : redirect()->route('admin.products.show', $product)->with('notice', __('catalog.saved'));
    }

    public function offerPreview(ProductRequest $request)
    {
        return response()->json(app(ProductOfferService::class)->preview($request->user(), $request->validated()))->header('Cache-Control', 'private, no-store');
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
        $relations = ['categories', 'variants'];
        if (RequestSchema::hasTable('product_classification_value')) {
            $relations[] = 'classificationValues';
        }
        if (RequestSchema::hasTable('product_related_products')) {
            $relations[] = 'relatedProducts.brand';
        }
        $product->load($relations);

        return view('catalog.admin.products.form', [
            'product' => $product,
            'brands' => Brand::orderBy('sort_order')->get(),
            'categories' => Category::orderBy('sort_order')->get(),
            'classificationGroups' => RequestSchema::hasTable('classification_groups')
                ? ClassificationGroup::with('values')->orderBy('sort_order')->orderBy('id')->get()
                : collect(),
            'inPicks' => HomeCuratedItem::query()
                ->where('section_key', HomePicksService::SECTION_KEY)
                ->where('product_id', $product->id)
                ->exists(),
        ]);
    }

    public function update(ProductRequest $request, Product $product)
    {
        $data = $request->validated();
        if (isset($data['publication_status']) && $data['publication_status'] !== $product->publication_status && in_array($data['publication_status'], ['published', 'scheduled'], true)) {
            Gate::authorize('catalog.publish');
        }
        $version = (int) $data['version'];
        unset($data['add_to_picks']);
        $product = $this->catalog->updateProduct($product, $data, $version, $request->user());

        if ($request->boolean('picks_field_present') && $request->user()?->can('settings.manage_home_picks')) {
            app(HomePicksService::class)->setProductMembership(
                $request->user(),
                $product,
                $request->boolean('add_to_picks')
            );
        }

        return $request->expectsJson()
            ? response()->json(['product' => $product, 'version' => $product->version, 'show_url' => route('admin.products.show', $product)])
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
