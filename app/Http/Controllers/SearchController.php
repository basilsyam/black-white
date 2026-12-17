<?php

namespace App\Http\Controllers;

use App\Services\SearchService;
use App\Support\PricingAudience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __construct(
        private SearchService $search,
        private PricingAudience $audience
    ) {}

    public function suggestions(): JsonResponse
    {
        return response()->json([
            'suggestions' => $this->search->activeSuggestions(),
        ]);
    }

    public function autocomplete(Request $request): JsonResponse
    {
        $query = (string) $request->query('q', '');
        $audience = $this->audience->resolve($request->user());

        return response()->json([
            'query' => $query,
            'audience' => $audience,
            'results' => $this->search->autocomplete($query, $audience),
        ]);
    }
}
