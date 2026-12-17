<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchSuggestionRequest;
use App\Models\SearchSuggestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SearchSuggestionController extends Controller
{
    public function index()
    {
        Gate::authorize('settings.manage_search_suggestions');
        $suggestions = SearchSuggestion::query()->orderBy('sort_order')->latest('id')->paginate(30);

        return view('catalog.admin.suggestions.index', compact('suggestions'));
    }

    public function store(SearchSuggestionRequest $request)
    {
        $suggestion = SearchSuggestion::create($request->validated());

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
