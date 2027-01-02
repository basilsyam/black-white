<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchSuggestionRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SearchSuggestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SearchSuggestionController extends Controller
{
    public function index()
    {
        Gate::authorize('settings.manage_search_suggestions');
        $suggestions = SearchSuggestion::query()->orderBy('sort_order')->latest('id')->paginate(30);

        $targetLabels = [];
        foreach (['product' => Product::class, 'brand' => Brand::class, 'category' => Category::class] as $type => $model) {
            $ids = $suggestions->getCollection()->where('target_type', $type)->pluck('target_id')->filter()->unique();
            $targetLabels[$type] = $ids->isEmpty() ? [] : $model::query()
                ->whereIn('id', $ids)->get(['id', 'name_ar', 'name_en', 'name_he'])
                ->mapWithKeys(fn ($target) => [$target->id => $target->localized('name')])->all();
        }

        $suggestionsLimit = \App\Models\StoreSetting::current()->effectiveSearchSuggestionsLimit();

        return view('catalog.admin.suggestions.index', compact('suggestions', 'targetLabels', 'suggestionsLimit'));
    }

    public function updateLimit(Request $request)
    {
        Gate::authorize('settings.manage_search_suggestions');

        $data = $request->validate([
            'search_suggestions_limit' => ['required', 'integer', 'min:1', 'max:30'],
        ]);

        if (\App\Support\RequestSchema::hasTable('store_settings')) {
            $setting = \App\Models\StoreSetting::query()->orderBy('id')->first()
                ?? \App\Models\StoreSetting::create(['retail_perfume_limit' => 2, 'search_suggestions_limit' => 12, 'version' => 1]);
            $setting->forceFill([
                'search_suggestions_limit' => (int) $data['search_suggestions_limit'],
                'version' => $setting->version + 1,
                'updated_by' => $request->user()?->id,
            ])->save();
        }

        return redirect()->route('admin.suggestions.index')->with('notice', __('media.saved'));
    }

    public function targets(Request $request)
    {
        Gate::authorize('settings.manage_search_suggestions');
        $data = $request->validate([
            'type' => ['required', 'in:product,brand,category'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $query = trim($data['q'] ?? '');

        $targets = match ($data['type']) {
            'product' => Product::published(),
            'brand' => Brand::visible(),
            'category' => Category::visible(),
        };

        if ($query !== '') {
            $targets->where(function ($builder) use ($query) {
                foreach (['name_ar', 'name_en', 'name_he'] as $column) {
                    $builder->orWhere($column, 'like', '%'.$query.'%');
                }
            });
        }

        $targets = $targets->orderBy('name_en')->limit(100)->get(['id', 'name_ar', 'name_en', 'name_he']);

        return response()->json(['targets' => $targets->map(fn ($target) => [
            'id' => $target->id,
            'label' => $target->name_en ?: $target->localized('name'),
            'term_ar' => $target->name_ar,
            'term_en' => $target->name_en,
            'term_he' => $target->name_he,
        ])->values()]);
    }

    public function store(SearchSuggestionRequest $request)
    {
        $data = $request->validated();
        $data['sort_order'] ??= ((int) (SearchSuggestion::query()->min('sort_order') ?? 1)) - 1;
        $suggestion = SearchSuggestion::create($data);

        return $request->expectsJson()
            ? response()->json(['suggestion' => $suggestion], 201)
            : redirect()->route('admin.suggestions.index')->with('notice', __('media.saved'));
    }

    public function update(SearchSuggestionRequest $request, SearchSuggestion $suggestion)
    {
        $suggestion->update($request->validated());

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.suggestions.index')->with('notice', __('media.saved'));
    }

    public function destroy(Request $request, SearchSuggestion $suggestion)
    {
        Gate::authorize('settings.manage_search_suggestions');
        $suggestion->delete();

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.suggestions.index')->with('notice', __('media.deleted'));
    }
}
