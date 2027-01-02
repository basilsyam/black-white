<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Category;
use App\Models\HomePriceFilter;
use App\Models\HomeSectionConfig;
use App\Models\StorefrontLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Safe cache for strictly public, non-personal, non-price, non-stock storefront metadata.
 * Every entry uses an explicit versioned key, short TTL, request-scoped memoization,
 * and post-commit invalidation without ever calling Cache::flush() or touching backup locks.
 */
final class PublicCatalogCache
{
    public const KEY_VISIBLE_BRANDS = 'bw.public.visible_brands.v1';

    public const KEY_VISIBLE_CATEGORIES = 'bw.public.visible_categories.v1';

    public const KEY_STOREFRONT_LINKS = 'bw.public.storefront_links.v1';

    public const KEY_HOME_SECTIONS = 'bw.public.home_section_configs.v1';

    public const KEY_HOME_PRICE_FILTERS_PREFIX = 'bw.public.home_price_filters.v1.';

    private const TTL_SECONDS = 600;

    /**
     * @return Collection<int, Brand>
     */
    public static function visibleBrands(): Collection
    {
        return self::remember(self::KEY_VISIBLE_BRANDS, static fn () => Brand::visible()->orderBy('sort_order')->get());
    }

    /**
     * @return Collection<int, Category>
     */
    public static function visibleCategories(): Collection
    {
        return self::remember(self::KEY_VISIBLE_CATEGORIES, static fn () => Category::visible()->orderBy('sort_order')->get());
    }

    /**
     * @return array<string, string|null>
     */
    public static function storefrontLinks(): array
    {
        if (! RequestSchema::hasTable('storefront_links')) {
            return [];
        }

        return self::remember(self::KEY_STOREFRONT_LINKS, static fn () => StorefrontLink::query()->pluck('value', 'key')->all());
    }

    /**
     * @return Collection<string, HomeSectionConfig>
     */
    public static function homeSectionConfigs(): Collection
    {
        if (! RequestSchema::hasTable('home_section_configs')) {
            return collect();
        }

        return self::remember(self::KEY_HOME_SECTIONS, static fn () => HomeSectionConfig::query()->get()->keyBy('key'));
    }

    /**
     * @return Collection<int, HomePriceFilter>
     */
    public static function activeHomePriceFilters(string $market = 'PS'): Collection
    {
        if (! RequestSchema::hasTable('home_price_filters')) {
            return collect();
        }

        $normalizedMarket = strtoupper(trim($market)) ?: 'PS';
        $key = self::KEY_HOME_PRICE_FILTERS_PREFIX.$normalizedMarket;

        return self::remember($key, static fn () => HomePriceFilter::query()
            ->whereRaw('UPPER(market) = ?', [$normalizedMarket])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get());
    }

    public static function forgetBrands(): void
    {
        self::forgetKey(self::KEY_VISIBLE_BRANDS);
    }

    public static function forgetCategories(): void
    {
        self::forgetKey(self::KEY_VISIBLE_CATEGORIES);
    }

    public static function forgetStorefrontLinks(): void
    {
        self::forgetKey(self::KEY_STOREFRONT_LINKS);
    }

    public static function forgetHomeSections(): void
    {
        self::forgetKey(self::KEY_HOME_SECTIONS);
    }

    public static function forgetHomePriceFilters(string $market = 'PS'): void
    {
        $normalizedMarket = strtoupper(trim($market)) ?: 'PS';
        self::forgetKey(self::KEY_HOME_PRICE_FILTERS_PREFIX.$normalizedMarket);
        self::forgetKey(self::KEY_HOME_SECTIONS);
    }

    private static function remember(string $key, callable $callback): mixed
    {
        if (app()->bound('request')) {
            $bag = request()->attributes->get('__bw_public_cache', []);
            if (array_key_exists($key, $bag)) {
                return $bag[$key];
            }
        }

        try {
            $value = Cache::remember($key, self::TTL_SECONDS, $callback);
        } catch (Throwable) {
            $value = $callback();
        }

        if (app()->bound('request')) {
            $bag = request()->attributes->get('__bw_public_cache', []);
            $bag[$key] = $value;
            request()->attributes->set('__bw_public_cache', $bag);
        }

        return $value;
    }

    private static function forgetKey(string $key): void
    {
        self::evictNow($key);

        if (DB::transactionLevel() > 0) {
            DB::afterCommit(static fn () => self::evictNow($key));
        }
    }

    private static function evictNow(string $key): void
    {
        if (app()->bound('request')) {
            $bag = request()->attributes->get('__bw_public_cache', []);
            unset($bag[$key]);
            request()->attributes->set('__bw_public_cache', $bag);
        }

        try {
            Cache::forget($key);
        } catch (Throwable) {
            // Safe fallback if cache table does not exist during isolated migration steps.
        }
    }
}
