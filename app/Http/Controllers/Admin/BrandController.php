<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BrandRequest;
use App\Models\Brand;
use App\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BrandController extends Controller
{
    public function __construct(private CatalogService $catalog) {}

    public function index(Request $request)
    {
        Gate::authorize('catalog.manage_brands');

        $query = Brand::query()->withTrashed();
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereLike('internal_code', "%{$q}%");
            });
        }

        $brands = $query->orderBy('sort_order')->latest('id')->paginate(20)->withQueryString();

        return view('catalog.admin.brands.index', compact('brands'));
    }

    public function create()
    {
        Gate::authorize('catalog.manage_brands');

        return view('catalog.admin.brands.form', ['brand' => null]);
    }

    public function store(BrandRequest $request)
    {
        $brand = $this->catalog->createBrand($request->validated());

        return $request->expectsJson()
            ? response()->json(['brand' => $brand], 201)
            : redirect()->route('admin.brands.create')->with('notice', __('catalog.saved'));
    }

    public function edit(Brand $brand)
    {
        Gate::authorize('catalog.manage_brands');

        return view('catalog.admin.brands.form', compact('brand'));
    }

    public function update(BrandRequest $request, Brand $brand)
    {
        $brand = $this->catalog->updateBrand($brand, $request->validated());

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.brands.edit', $brand)->with('notice', __('catalog.saved'));
    }

    public function archive(Request $request, Brand $brand)
    {
        Gate::authorize('catalog.archive_restore');
        $this->catalog->archiveBrand($brand);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.brands.index')->with('notice', __('catalog.archived'));
    }

    public function restore(Request $request, int $brand)
    {
        Gate::authorize('catalog.archive_restore');
        $this->catalog->restoreBrand($brand);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.brands.index')->with('notice', __('catalog.restored'));
    }

    public function destroy(Request $request, int $brand)
    {
        Gate::authorize('catalog.archive_restore');
        $this->catalog->deleteBrand($brand);

        return $request->expectsJson()
            ? response()->json(['message' => __('catalog.deleted')])
            : redirect()->route('admin.brands.index')->with('notice', __('catalog.deleted'));
    }
}
