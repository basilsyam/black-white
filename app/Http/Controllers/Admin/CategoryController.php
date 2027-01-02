<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Models\ClassificationGroup;
use App\Services\CatalogService;
use App\Support\RequestSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function __construct(private CatalogService $catalog) {}

    public function index(Request $request)
    {
        Gate::authorize('catalog.manage_categories');

        $query = Category::query()->withTrashed()->with('parent');
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereLike('internal_code', "%{$q}%");
            });
        }

        $categories = $query->orderBy('sort_order')->latest('id')->paginate(20)->withQueryString();
        $classificationGroups = RequestSchema::hasTable('classification_groups')
            ? ClassificationGroup::with('values.children')->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        return view('catalog.admin.categories.index', compact('categories', 'classificationGroups'));
    }

    public function create()
    {
        Gate::authorize('catalog.manage_categories');
        $parents = Category::orderBy('sort_order')->get();

        return view('catalog.admin.categories.form', ['category' => null, 'parents' => $parents]);
    }

    public function store(CategoryRequest $request)
    {
        $category = $this->catalog->createCategory($request->validated());

        return $request->expectsJson()
            ? response()->json(['category' => $category], 201)
            : redirect()->route('admin.categories.create')->with('notice', __('catalog.saved'));
    }

    public function edit(Category $category)
    {
        Gate::authorize('catalog.manage_categories');
        $parents = Category::where('id', '!=', $category->id)->orderBy('sort_order')->get();

        return view('catalog.admin.categories.form', compact('category', 'parents'));
    }

    public function update(CategoryRequest $request, Category $category)
    {
        $category = $this->catalog->updateCategory($category, $request->validated());

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.categories.edit', $category)->with('notice', __('catalog.saved'));
    }

    public function archive(Request $request, Category $category)
    {
        Gate::authorize('catalog.archive_restore');
        $this->catalog->archiveCategory($category);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.categories.index')->with('notice', __('catalog.archived'));
    }

    public function restore(Request $request, int $category)
    {
        Gate::authorize('catalog.archive_restore');
        $this->catalog->restoreCategory($category);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.categories.index')->with('notice', __('catalog.restored'));
    }

    public function destroy(Request $request, int $category)
    {
        Gate::authorize('catalog.archive_restore');
        $this->catalog->deleteCategory($category);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.categories.index')->with('notice', __('catalog.deleted'));
    }
}
