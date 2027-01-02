<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StorefrontSeo
{
    private const ROUTES = [
        'home', 'catalog.index', 'catalog.perfumes', 'catalog.bakhoor', 'catalog.gift_boxes',
        'catalog.new_arrivals', 'catalog.coming_soon', 'catalog.best_sellers', 'catalog.offers',
        'catalog.daily_offers',
        'info.about', 'info.returns', 'info.privacy', 'info.terms', 'info.contact',
    ];

    private const OG_LOCALES = [
        'ar' => 'ar_PS',
        'en' => 'en_US',
        'he' => 'he_IL',
    ];

    public function url(string $name, array $parameters, string $locale): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim(route($name, [...$parameters, 'lang' => $locale], false), '/');
    }

    public function absoluteUrl(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $trimmed = trim($path);
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($trimmed, '/');
    }

    /**
     * @return list<string>
     */
    public function availableLocales(Product|Category|Brand|null $record = null): array
    {
        $supported = config('app.supported_locales', ['ar', 'en', 'he']);
        if ($record === null) {
            return array_values($supported);
        }

        $available = [];
        foreach ($supported as $locale) {
            if (trim((string) ($record->{"name_{$locale}"} ?? '')) !== '') {
                $available[] = $locale;
            }
        }

        return $available !== [] ? $available : array_values($supported);
    }

    public function ogLocale(string $locale): string
    {
        return self::OG_LOCALES[$locale] ?? $locale;
    }

    public function page(Request $request): ?array
    {
        $name = $request->route()?->getName();
        $parameters = [];
        $record = null;
        $robots = 'index, follow';

        if ($name === 'catalog.product') {
            $product = $request->route('product');
            if (! $product instanceof Product || ! $product->isPublishedNow()) {
                return null;
            }
            $parameters['product'] = $product;
            $record = $product;
        } elseif ($name === 'catalog.brand') {
            $brand = $request->route('brand');
            if (! $brand instanceof Brand || ! $brand->is_visible || $brand->trashed()) {
                return null;
            }
            $name = 'catalog.index';
            $parameters['brands'] = [$brand->id];
            $record = $brand;
        } elseif ($name === 'catalog.index') {
            $brandParam = $request->query('brands', []);
            $singleBrandId = is_array($brandParam) && count($brandParam) === 1
                ? (int) reset($brandParam)
                : ($request->integer('brand_id') > 0 ? $request->integer('brand_id') : 0);
            $categoryId = $request->integer('category_id');

            $hasSearch = trim((string) $request->query('q', '')) !== '';
            $hasDuplicateFilters = $hasSearch
                || trim((string) $request->query('type', '')) !== ''
                || trim((string) $request->query('availability', '')) !== ''
                || trim((string) $request->query('variant_label', '')) !== ''
                || trim((string) $request->query('min_price', '')) !== ''
                || trim((string) $request->query('max_price', '')) !== ''
                || trim((string) $request->query('gender', '')) !== ''
                || ! in_array((string) $request->query('sort', ''), ['', 'order'], true)
                || (is_array($brandParam) && count($brandParam) > 1)
                || ($singleBrandId > 0 && $categoryId > 0);

            if ($hasDuplicateFilters) {
                $robots = 'noindex, follow';
            } elseif ($singleBrandId > 0) {
                $brand = Brand::visible()->find($singleBrandId);
                if (! $brand) {
                    $robots = 'noindex, follow';
                } else {
                    $parameters['brands'] = [$brand->id];
                    $record = $brand;
                }
            } elseif ($categoryId > 0) {
                $category = Category::visible()->find($categoryId);
                if (! $category) {
                    $robots = 'noindex, follow';
                } else {
                    $parameters['category_id'] = $category->id;
                    $record = $category;
                }
            }
        } elseif (! in_array($name, self::ROUTES, true)) {
            return null;
        }

        if ($robots === 'index, follow' && str_starts_with((string) $name, 'catalog.') && $name !== 'catalog.product') {
            $pageNum = $request->integer('page', 1);
            if ($pageNum > 1) {
                $parameters['page'] = $pageNum;
            }
        }

        $locales = $this->availableLocales($record);
        $currentLocale = app()->getLocale();
        $links = [];
        foreach ($locales as $locale) {
            $links[$locale] = $this->url($name, $parameters, $locale);
        }

        $canonical = $links[$currentLocale] ?? $this->url($name, $parameters, $currentLocale);
        $xDefault = $links['ar'] ?? reset($links) ?: $canonical;

        return [
            'canonical' => $canonical,
            'alternates' => $links,
            'x_default' => $xDefault,
            'robots' => $robots,
            'og_type' => $name === 'catalog.product' ? 'product' : 'website',
        ];
    }

    public function sitemap()
    {
        return response()->stream(function () {
            $xml = new \XMLWriter;
            $xml->openUri('php://output');
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElement('urlset');
            $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

            $emit = function (string $route, array $parameters = [], Product|Category|Brand|null $record = null, ?string $lastmod = null) use ($xml) {
                foreach ($this->availableLocales($record) as $locale) {
                    $xml->startElement('url');
                    $xml->writeElement('loc', $this->url($route, $parameters, $locale));
                    if ($lastmod !== null) {
                        $xml->writeElement('lastmod', $lastmod);
                    }
                    $xml->endElement();
                }
            };

            foreach (self::ROUTES as $route) {
                $emit($route);
            }

            foreach (Brand::visible()->orderBy('id')->lazyById(200) as $brand) {
                $emit('catalog.index', ['brands' => [$brand->id]], $brand, $brand->updated_at?->toAtomString());
            }

            foreach (Category::visible()->orderBy('id')->lazyById(200) as $category) {
                $emit('catalog.index', ['category_id' => $category->id], $category, $category->updated_at?->toAtomString());
            }

            $products = Product::published()
                ->whereHas('activeVariants', fn ($query) => $query->where('retail_price_agorot', '>', 0))
                ->where(fn ($query) => $query->hasAvailableStock()
                    ->orWhere('allow_sold_out_page', true)
                    ->orWhere('is_coming_soon', true))
                ->orderBy('id');

            if (RequestSchema::hasColumn('products', 'audience')) {
                $products->where(fn ($query) => $query->whereNull('audience')->orWhereIn('audience', ['both', 'retail']));
            }

            foreach ($products->lazyById(200) as $product) {
                $emit('catalog.product', ['product' => $product], $product, $product->updated_at?->toAtomString());
            }

            $xml->endDocument();
            $xml->flush();
        }, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function homeMetadata(): array
    {
        return [
            'title' => __('seo.home.title'),
            'description' => __('seo.home.description'),
            'image' => $this->defaultShareImage(),
        ];
    }

    public function homeStructuredData(): array
    {
        $baseUrl = rtrim((string) config('app.url'), '/').'/';
        $links = app(StorefrontLinks::class);
        $sameAs = array_values(array_filter([
            $links->get('instagram'),
            $links->get('facebook'),
        ]));

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                array_filter([
                    '@type' => 'Organization',
                    'name' => config('app.name'),
                    'url' => $baseUrl,
                    'logo' => $this->defaultShareImage(),
                    'sameAs' => $sameAs !== [] ? $sameAs : null,
                ]),
                [
                    '@type' => 'WebSite',
                    'name' => config('app.name'),
                    'url' => $baseUrl,
                    'inLanguage' => array_values(config('app.supported_locales', ['ar', 'en', 'he'])),
                ],
            ],
        ];
    }

    public function infoMetadata(string $page): array
    {
        $content = __('info.'.$page);
        $title = is_array($content) ? ($content['title'] ?? __('ui.shop')) : __('ui.shop');
        $description = '';

        if ($page === 'contact') {
            $description = __('footer.intro');
        } elseif (is_array($content) && ! empty($content['sections'][0][1])) {
            $description = Str::limit(trim(strip_tags((string) $content['sections'][0][1])), 160, '');
        }

        return [
            'title' => $title,
            'description' => $description !== '' ? $description : __('seo.home.description'),
            'image' => $this->defaultShareImage(),
        ];
    }

    public function collectionMetadata(string $collection): array
    {
        $key = array_key_exists($collection, (array) trans('seo.collections')) ? $collection : 'all';

        return [
            'title' => __("seo.collections.{$key}.title"),
            'description' => __("seo.collections.{$key}.description"),
            'image' => $this->defaultShareImage(),
        ];
    }

    public function product(Product $product, array $presentation): array
    {
        $url = $this->url('catalog.product', ['product' => $product], app()->getLocale());
        $image = $this->absoluteUrl($product->images->first()?->url('gallery') ?? $product->images->first()?->url('detail'));
        $rawDescription = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($presentation['description'] ?? ''))) ?? '');
        $description = $rawDescription !== '' ? $rawDescription : $this->productFallbackDescription($product);

        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $presentation['name'],
            'description' => $description,
            'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->localized('name')] : null,
            'image' => $image,
            'url' => $url,
        ]);

        $retailVariants = $product->activeVariants->filter(fn ($variant) => $variant->hasRetailPrice());
        $variant = $retailVariants->firstWhere('stock_quantity', '>', 0) ?? $retailVariants->first();
        if ($variant && $presentation['availability'] !== 'coming_soon') {
            $data['offers'] = [
                '@type' => 'Offer',
                'price' => app(PricingService::class)->priceVariant($variant, 'retail')['final_price'],
                'priceCurrency' => 'ILS',
                'availability' => 'https://schema.org/'.($variant->stock_quantity > 0 ? 'InStock' : 'OutOfStock'),
                'itemCondition' => 'https://schema.org/NewCondition',
                'url' => $url,
            ];
        }

        return $data;
    }

    public function metadata(Product|Category|Brand $record): array
    {
        $rawTitle = trim((string) ($record->localized('seo_title') ?: ''));
        $name = trim((string) ($record->localized('name') ?? ''));

        if ($rawTitle !== '') {
            $title = $rawTitle;
        } elseif ($record instanceof Product && $record->brand) {
            $title = $name.' — '.$record->brand->localized('name');
        } else {
            $title = $name;
        }

        $rawDescription = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($record->localized('seo_description') ?: ($record->localized('description') ?? '')))) ?? '');
        if ($rawDescription === '') {
            if ($record instanceof Product) {
                $rawDescription = $this->productFallbackDescription($record);
            } elseif ($record instanceof Brand) {
                $rawDescription = __('seo.fallback_brand_description', ['brand' => $name]);
            } else {
                $rawDescription = __('seo.fallback_category_description', ['category' => $name]);
            }
        }

        $meta = [
            'title' => $title,
            'description' => Str::limit($rawDescription, 160, ''),
            'image' => $this->defaultShareImage(),
        ];

        if ($record instanceof Product) {
            $primaryImage = $record->images->first();
            $variant = $primaryImage?->mediaAsset?->variants['gallery']
                ?? $primaryImage?->mediaAsset?->variants['detail']
                ?? null;
            $absolute = $this->absoluteUrl($primaryImage?->url('gallery') ?? $primaryImage?->url('detail'));
            if ($absolute !== null) {
                $meta['image'] = $absolute;
                if (is_array($variant) && ! empty($variant['width']) && ! empty($variant['height'])) {
                    $meta['image_width'] = (int) $variant['width'];
                    $meta['image_height'] = (int) $variant['height'];
                }
            }
        }

        return $meta;
    }

    private function productFallbackDescription(Product $product): string
    {
        $name = trim((string) ($product->localized('name') ?? ''));
        $type = __('catalog.types.'.$product->product_type);
        $brandName = $product->brand?->localized('name');

        if ($brandName !== null && trim($brandName) !== '') {
            return __('seo.fallback_product_description', [
                'name' => $name,
                'brand' => trim($brandName),
                'type' => $type,
            ]);
        }

        return __('seo.fallback_product_description_no_brand', [
            'name' => $name,
            'type' => $type,
        ]);
    }

    private function defaultShareImage(): ?string
    {
        return $this->absoluteUrl('og-default.png');
    }
}
