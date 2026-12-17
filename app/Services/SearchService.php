<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SearchSuggestion;
use Illuminate\Database\Eloquent\Builder;

class SearchService
{
    public function __construct(private PricingService $pricing) {}

    public function normalizeQuery(string $query): string
    {
        $trimmed = trim(preg_replace('/\s+/u', ' ', $query) ?? '');
        if ($trimmed === '') {
            return '';
        }

        // Strip Arabic tashkeel/diacritics & normalize alef variants
        $normalized = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $trimmed) ?? $trimmed;
        $normalized = str_replace(['أ', 'إ', 'آ'], 'ا', $normalized);

        // Strip Hebrew niqqud/cantillation marks
        $normalized = preg_replace('/[\x{0591}-\x{05C7}]/u', '', $normalized) ?? $normalized;

        return mb_strtolower($normalized, 'UTF-8');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeSuggestions(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $locale = in_array($locale, ['ar', 'en', 'he'], true) ? $locale : 'ar';

        $suggestions = SearchSuggestion::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(12)
            ->get();

        $results = [];

        foreach ($suggestions as $suggestion) {
            $term = $suggestion->localized('term', $locale);
            if ($term === null || trim($term) === '') {
                continue;
            }

            $url = match ($suggestion->target_type) {
                'product' => $this->resolveProductUrl($suggestion->target_id),
                'brand' => $this->resolveBrandUrl($suggestion->target_id),
                'category' => $this->resolveCategoryUrl($suggestion->target_id),
                default => route('catalog.index', ['q' => $term]),
            };

            if ($url === null) {
                continue;
            }

            $results[] = [
                'id' => $suggestion->id,
                'term' => $term,
                'target_type' => $suggestion->target_type,
                'url' => $url,
            ];
        }

        return $results;
    }

    /**
     * @return array{products: array<int, array<string, mixed>>, brands: array<int, array<string, mixed>>, categories: array<int, array<string, mixed>>}
     */
    public function autocomplete(string $rawQuery, string $audience, ?string $locale = null, ?int $limit = null): array
    {
        $locale ??= app()->getLocale();
        $locale = in_array($locale, ['ar', 'en', 'he'], true) ? $locale : 'ar';
        $limit ??= (int) config('media.search.autocomplete_limit', 8);

        $query = $this->normalizeQuery($rawQuery);
        if ($query === '') {
            return ['products' => [], 'brands' => [], 'categories' => []];
        }

        $products = Product::query()
            ->published()
            ->with(['brand', 'activeVariants.offerAllocations.offer', 'images.mediaAsset'])
            ->whereHas('activeVariants')
            ->where(function (Builder $q) {
                $q->where('hide_when_sold_out', false)
                    ->orWhere('is_coming_soon', true)
                    ->orWhereHas('variants', fn (Builder $v) => $v->where('is_active', true)->where('stock_quantity', '>', 0));
            })
            ->where(function (Builder $q) use ($query, $locale) {
                $q->whereLike("name_{$locale}", "%{$query}%")
                    ->orWhereLike("description_{$locale}", "%{$query}%")
                    ->orWhereHas('brand', fn (Builder $b) => $b->whereLike("name_{$locale}", "%{$query}%"))
                    ->orWhereHas('categories', fn (Builder $c) => $c->whereLike("name_{$locale}", "%{$query}%"));
            })
            ->orderByRaw("CASE WHEN LOWER(name_{$locale}) LIKE ? THEN 0 ELSE 1 END", ["{$query}%"])
            ->orderBy('sort_order')
            ->limit($limit)
            ->get()
            ->map(function (Product $product) use ($audience, $locale) {
                $firstVariant = $product->activeVariants->first();
                $priced = $firstVariant ? $this->pricing->priceVariant($firstVariant, $audience) : null;
                $primaryImage = $product->images->first();

                return [
                    'id' => $product->id,
                    'name' => $product->localized('name', $locale),
                    'brand' => $product->brand?->localized('name', $locale),
                    'thumbnail' => $primaryImage?->url('card'),
                    'original_price' => $priced['original_price'] ?? null,
                    'price' => $priced['final_price'] ?? null,
                    'price_agorot' => $priced['final_price_agorot'] ?? null,
                    'discount_percentage' => $priced['discount_percentage'] ?? 0,
                    'has_discount' => $priced['has_discount'] ?? false,
                    'currency' => 'ILS',
                    'availability' => $product->availabilityState(),
                    'url' => route('catalog.product', $product),
                ];
            })
            ->values()
            ->all();

        $brands = Brand::query()
            ->visible()
            ->whereLike("name_{$locale}", "%{$query}%")
            ->orderBy('sort_order')
            ->limit(4)
            ->get()
            ->map(fn (Brand $brand) => [
                'id' => $brand->id,
                'name' => $brand->localized('name', $locale),
                'url' => route('catalog.brand', $brand),
            ])
            ->values()
            ->all();

        $categories = Category::query()
            ->visible()
            ->whereLike("name_{$locale}", "%{$query}%")
            ->orderBy('sort_order')
            ->limit(4)
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->localized('name', $locale),
                'url' => route('catalog.index', ['category_id' => $category->id]),
            ])
            ->values()
            ->all();

        return [
            'products' => $products,
            'brands' => $brands,
            'categories' => $categories,
        ];
    }

    private function resolveProductUrl(?int $id): ?string
    {
        if (! $id) {
            return null;
        }
        $product = Product::published()->find($id);

        return $product ? route('catalog.product', $product) : null;
    }

    private function resolveBrandUrl(?int $id): ?string
    {
        if (! $id) {
            return null;
        }
        $brand = Brand::visible()->find($id);

        return $brand ? route('catalog.brand', $brand) : null;
    }

    private function resolveCategoryUrl(?int $id): ?string
    {
        if (! $id) {
            return null;
        }
        $category = Category::visible()->find($id);

        return $category ? route('catalog.index', ['category_id' => $category->id]) : null;
    }
}
