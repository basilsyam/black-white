<x-layout :title="$presented['name']" :structured="$structured" :seo-metadata="$seoMetadata">
    @php
        $selected = collect($presented['variants'])->firstWhere('purchasable', true) ?? ($presented['variants'][0] ?? null);
        $brandUrl = $presented['brand'] ? route('catalog.index', ['brands' => [$presented['brand']['id']]]) : null;
        $businessPhone = app(\App\Support\StorefrontLinks::class)->get('whatsapp');
        $canonicalProductUrl = app(\App\Support\StorefrontSeo::class)->url('catalog.product', ['product' => $product], app()->getLocale());
    @endphp
    <article class="f11-product" data-product-detail data-product-type="{{ $presented['product_type'] }}" data-wholesale-unavailable="{{ __('f18.wholesale_unavailable') }}" data-currency="{{ __('catalog.currency_ils') }}">
        <nav class="f11-breadcrumb" aria-label="{{ __('ui.navigation') }}"><a href="{{ route('home') }}">{{ __('ui.home') }}</a> / <a href="{{ route('catalog.index') }}">{{ __('catalog.all_products') }}</a> / <span>{{ $presented['name'] }}</span></nav>
        <div class="f11-main">
            <div class="f11-gallery"><x-product-gallery :images="$presented['images']" :title="$presented['name']" /></div>
            <div class="f11-details">
                @if ($brandUrl)<a class="f11-brand" href="{{ $brandUrl }}"><bdi dir="auto">{{ $presented['brand']['name'] }}</bdi></a>@endif
                <h1><bdi dir="auto">{{ $presented['name'] }}</bdi></h1>
                @if ($presented['is_original'])<span class="f11-original">{{ __('f11.original') }}</span>@endif
                @if ($presented['availability'] !== 'available')<p role="status">{{ __('catalog.'.$presented['availability']) }}</p>@endif
                @if ($selected)
                    @php($selectedWsUnavailable = (bool) ($selected['wholesale_unavailable'] ?? false))
                    <div class="f11-price" data-detail-price>
                        @if (! $selectedWsUnavailable && $selected['has_discount'])<del>{{ $selected['original_price'] }} {{ __('catalog.currency_ils') }}</del>@endif
                        <strong>{{ $selectedWsUnavailable ? __('f18.wholesale_unavailable') : $selected['price'].' '.__('catalog.currency_ils') }}</strong>
                    </div>
                    <fieldset class="f11-variants">
                        <legend>{{ __('catalog.variants') }}</legend>
                        @foreach ($presented['variants'] as $variant)
                            <button type="button" data-detail-variant data-id="{{ $variant['id'] }}" data-price="{{ $variant['price'] }}" data-original="{{ $variant['original_price'] }}" data-discount="{{ $variant['has_discount'] ? '1' : '0' }}" data-available="{{ $variant['purchasable'] ? '1' : '0' }}" data-wholesale-unavailable="{{ ! empty($variant['wholesale_unavailable']) ? '1' : '0' }}" aria-pressed="{{ $selected['id'] === $variant['id'] ? 'true' : 'false' }}" @disabled(! $variant['purchasable'])>{{ $variant['label'] }}</button>
                        @endforeach
                    </fieldset>
                    @php($effectiveMax = $presented['product_type'] === 'perfume' && $audience !== 'wholesale' ? ($retailPurchaseLimit ?? 2) : 99)
                    <label class="f11-quantity">{{ __('order.quantity') }} <input type="number" min="1" max="{{ $effectiveMax }}" value="1" data-detail-quantity></label>
                    <button type="button" class="f11-add" data-add-to-cart data-variant-id="{{ $selected['id'] }}" data-product-id="{{ $presented['id'] }}" data-max="{{ $effectiveMax }}" data-limit-text="{{ $effectiveMax === 2 ? __('catalog.perfume_limit') : __('catalog.perfume_limit_dynamic', ['limit' => $effectiveMax]) }}" @disabled($selectedWsUnavailable || ! $selected['purchasable'])>{{ __('order.add_to_cart') }}</button>
                    <div class="f11-mobile-buy" data-mobile-buy>
                        <strong data-mobile-price>{{ $selectedWsUnavailable ? __('f18.wholesale_unavailable') : $selected['price'].' '.__('catalog.currency_ils') }}</strong>
                        <button type="button" data-mobile-add @disabled($selectedWsUnavailable || ! $selected['purchasable'])>{{ __('order.add_to_cart') }}</button>
                    </div>
                    <p data-detail-status role="status" aria-live="polite"></p>
                    <div class="f11-actions">
                        <button type="button" data-add-wishlist data-product-id="{{ $presented['id'] }}" data-variant-id="{{ $selected['id'] }}">{{ __('order.add_wishlist') }}</button>
                        <button type="button" data-share data-share-url="{{ $canonicalProductUrl }}">{{ __('order.share') }}</button>
                        @if ($businessPhone)<a href="https://wa.me/{{ ltrim($businessPhone, '+') }}?text={{ rawurlencode(__('f11.inquiry', ['product' => $presented['name'], 'url' => $canonicalProductUrl]) ) }}" target="_blank" rel="noopener noreferrer">{{ __('f11.ask_whatsapp') }}</a>@endif
                    </div>
                @endif
            </div>
        </div>
        @if ($presented['description'] || $presented['specifications'] || ! empty($presented['fragrance_notes']) || $presented['additional_info'])
            <section class="f11-information" data-detail-tabs>
                <div role="tablist" aria-label="{{ __('f11.additional_info') }}">
                    @if ($presented['description'])<button type="button" role="tab" data-detail-tab="description" aria-controls="f11-description">{{ __('f11.description') }}</button>@endif
                    @if (! empty($presented['fragrance_notes']))<button type="button" role="tab" data-detail-tab="notes" aria-controls="f11-notes">{{ __('cu03.notes.title') }}</button>@endif
                    @if ($presented['specifications'])<button type="button" role="tab" data-detail-tab="specifications" aria-controls="f11-specifications">{{ __('f11.specifications') }}</button>@endif
                    @if ($presented['additional_info'])<button type="button" role="tab" data-detail-tab="additional" aria-controls="f11-additional">{{ __('f11.additional_info') }}</button>@endif
                </div>
                @if ($presented['description'])<div id="f11-description" role="tabpanel" data-detail-panel="description"><h2>{{ __('f11.description') }}</h2><p>{{ $presented['description'] }}</p></div>@endif
                @if (! empty($presented['fragrance_notes']))
                    <div id="f11-notes" role="tabpanel" data-detail-panel="notes">
                        <div class="f11-pyramid-grid">
                            @foreach (['top', 'heart', 'base'] as $stage)
                                @if (! empty($presented['fragrance_notes'][$stage]))
                                    <div class="f11-pyramid-card">
                                        <span class="f11-pyramid-label">{{ __('cu03.notes.'.$stage) }}</span>
                                        <strong class="f11-pyramid-value"><bdi dir="auto">{{ $presented['fragrance_notes'][$stage] }}</bdi></strong>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
                @if ($presented['specifications'])<div id="f11-specifications" role="tabpanel" data-detail-panel="specifications"><h2>{{ __('f11.specifications') }}</h2><dl>@foreach ($presented['specifications'] as $key => $value)<dt>{{ __('catalog.spec_labels.'.$key) }}</dt><dd><bdi dir="auto">{{ $value }}</bdi></dd>@endforeach</dl></div>@endif
                @if ($presented['additional_info'])<div id="f11-additional" role="tabpanel" data-detail-panel="additional"><h2>{{ __('f11.additional_info') }}</h2><p>{{ $presented['additional_info'] }}</p></div>@endif
            </section>
        @endif
        @if ($recommendations->isNotEmpty())
            <section class="f11-related" data-related-url="{{ route('catalog.product.related', $product) }}"><h2>{{ __('catalog.similar_products') }}</h2><div class="f05-grid" data-related-grid>@foreach ($recommendations->take(12) as $rec)<x-product-card :item="$catalogService->presentProduct($rec, $audience)" />@endforeach</div>@if($recommendations->count() > 12)<button type="button" data-related-more data-offset="12">{{ __('f08.picks.load_more') }}</button>@endif</section>
        @endif
    </article>
</x-layout>
