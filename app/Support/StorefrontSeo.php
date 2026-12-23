<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\PricingService;
use Illuminate\Http\Request;

class StorefrontSeo
{
    private const ROUTES = [
        'home', 'catalog.index', 'catalog.perfumes', 'catalog.bakhoor', 'catalog.gift_boxes',
        'catalog.new_arrivals', 'catalog.coming_soon', 'catalog.best_sellers', 'catalog.offers',
        'catalog.daily_offers', 'catalog.brands',
        'info.about', 'info.returns', 'info.privacy', 'info.terms', 'info.contact',
    ];

    public function url(string $name, array $parameters, string $locale): string
    {
        return rtrim(config('app.url'), '/').'/'.ltrim(route($name, [...$parameters, 'lang' => $locale], false), '/');
    }

    public function page(Request $request): ?array
    {
        $name = $request->route()?->getName();
        $parameters = [];
        if ($name === 'catalog.product') {
            $parameters['product'] = $request->route('product');
        } elseif ($name === 'catalog.brand') {
            $parameters['brand'] = $request->route('brand');
        } elseif ($name === 'catalog.index' && $request->integer('category_id') > 0) {
            $parameters['category_id'] = $request->integer('category_id');
        } elseif (! in_array($name, self::ROUTES, true)) {
            return null;
        }

        $links = [];
        foreach (config('app.supported_locales') as $locale) {
            $links[$locale] = $this->url($name, $parameters, $locale);
        }

        return ['canonical' => $links[app()->getLocale()], 'alternates' => $links];
    }

    public function sitemap()
    {
        return response()->stream(function () {
            $xml = new \XMLWriter;
            $xml->openUri('php://output');
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElement('urlset');
            $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
            $emit = function (string $route, array $parameters = []) use ($xml) {
                foreach (config('app.supported_locales') as $locale) {
                    $xml->startElement('url');
                    $xml->writeElement('loc', $this->url($route, $parameters, $locale));
                    $xml->endElement();
                }
            };
            foreach (self::ROUTES as $route) {
                $emit($route);
            }
            foreach (Brand::visible()->lazyById(200) as $brand) {
                $emit('catalog.brand', ['brand' => $brand]);
            }
            foreach (Category::visible()->lazyById(200) as $category) {
                $emit('catalog.index', ['category_id' => $category->id]);
            }
            $products = Product::published()->where(fn ($query) => $query->hasAvailableStock()
                ->orWhere('allow_sold_out_page', true)->orWhere('is_coming_soon', true));
            foreach ($products->lazyById(200) as $product) {
                $emit('catalog.product', ['product' => $product]);
            }
            $xml->endDocument();
            $xml->flush();
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function product(Product $product, array $presentation): array
    {
        $url = $this->url('catalog.product', ['product' => $product], app()->getLocale());
        $image = $product->images->first()?->url('detail');
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $presentation['name'],
            'description' => strip_tags($presentation['description'] ?? ''),
            'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->localized('name')] : null,
            'image' => $image,
            'url' => $url,
        ]);
        $variant = $product->activeVariants->firstWhere('stock_quantity', '>', 0) ?? $product->activeVariants->first();
        if ($variant && $presentation['availability'] !== 'coming_soon') {
            $data['offers'] = [
                '@type' => 'Offer',
                'price' => app(PricingService::class)->priceVariant($variant, 'retail')['final_price'],
                'priceCurrency' => 'ILS',
                'availability' => 'https://schema.org/'.($variant->stock_quantity > 0 ? 'InStock' : 'OutOfStock'),
                'url' => $url,
            ];
        }

        return $data;
    }

    public function metadata(Product|Category|Brand $record): array
    {
        return [
            'title' => $record->localized('seo_title') ?: $record->localized('name'),
            'description' => strip_tags($record->localized('seo_description') ?: ($record->localized('description') ?? '')),
        ];
    }
}
