@props(['item', 'homeOffer' => false, 'maxPriceAgorot' => null, 'minPriceAgorot' => 0])
@php
    $homeOffer = $homeOffer ?? false;
    $maxPriceAgorot = $maxPriceAgorot ?? null;
    $locale = app()->getLocale();
    static $cardStringsByLocale = [];
    if (! isset($cardStringsByLocale[$locale])) {
        $cardStringsByLocale[$locale] = [
            'added' => __('f02.added'),
            'error' => __('ui.common.error'),
            'sold_out' => __('catalog.sold_out'),
            'available' => __('catalog.available'),
            'wholesale_unavailable' => __('f18.wholesale_unavailable'),
            'no_image' => __('f02.no_image'),
            'you_save' => __('f07.you_save_amount'),
            'wishlist' => __('order.wishlist'),
            'variant' => __('order.variant'),
            'add_to_cart' => __('order.add_to_cart'),
            'ineligible_variant' => __('f08.price.ineligible_variant'),
            'remaining' => __('f07.remaining'),
            'expired_refresh' => __('f07.expired_refresh'),
            'day' => __('f07.day'),
            'hour' => __('f07.hour'),
            'minute' => __('f07.minute'),
            'types' => [
                'perfume' => __('catalog.types.perfume'),
                'bakhoor' => __('catalog.types.bakhoor'),
                'gift_box' => __('catalog.types.gift_box'),
            ],
            'product_base' => url('/catalog/products'),
            'catalog_base' => route('catalog.index'),
        ];
    }
    $cs = $cardStringsByLocale[$locale];
    $serverNowMs = request()->attributes->get('__bw_now_ms') ?? tap(now()->getTimestampMs(), fn ($ms) => request()->attributes->set('__bw_now_ms', $ms));

    $variants = collect($item['variants']);
    $selected = $variants->firstWhere('purchasable', true) ?? $variants->first();
    if ($homeOffer) {
        $selected = $variants->first(fn ($variant) => ($variant['has_discount'] ?? false) && ($variant['offer_placement'] ?? '') === 'home_and_offers' && $variant['purchasable'])
            ?? $variants->first(fn ($variant) => ($variant['has_discount'] ?? false) && ($variant['offer_placement'] ?? '') === 'home_and_offers') ?? $selected;
    } elseif ($maxPriceAgorot !== null) {
        $qualifying = $variants->filter(fn ($variant) => $variant['price_agorot'] < $maxPriceAgorot && $variant['price_agorot'] >= $minPriceAgorot);
        $qualifyingPurchasable = $qualifying->filter(fn ($variant) => $variant['purchasable']);
        $selected = ($qualifyingPurchasable->isNotEmpty() ? $qualifyingPurchasable : $qualifying)
            ->sortBy('price_agorot')
            ->first() ?? $selected;
    }
    $images = collect($item['images'])->filter(fn ($image) => $image['card_url'])->values();
    $primary = $images->first();
    $url = $cs['product_base'].'/'.$item['id'];
    $typeLabel = $cs['types'][$item['product_type']] ?? __('catalog.types.'.$item['product_type']);
    $wsUnavailable = (bool) ($selected['wholesale_unavailable'] ?? false);
    $hasDiscount = ! $wsUnavailable && (bool) ($selected['has_discount'] ?? false);
    $selectedSavings = $hasDiscount ? number_format(max(0, (float) ($selected['original_price'] ?? 0) - (float) ($selected['price'] ?? 0)), 2, '.', '') : '';
@endphp
<article class="f02-card" data-product-card data-product-id="{{ $item['id'] }}" data-variant-id="{{ $selected['id'] ?? '' }}" data-added="{{ $cs['added'] }}" data-error="{{ $cs['error'] }}" data-sold-out="{{ $cs['sold_out'] }}" data-available="{{ $cs['available'] }}" data-wholesale-unavailable="{{ $cs['wholesale_unavailable'] }}">
    <div class="f02-photo">
        <a href="{{ $url }}" data-card-photo>
            @if($primary)
                <img src="{{ $primary['card_url'] }}" alt="{{ $primary['alt'] }}" width="400" height="400" loading="lazy" decoding="async">
            @else
                <span class="f02-no-image" aria-label="{{ $cs['no_image'] }}" style="display:grid; place-items:center; width:100%; height:100%; color:var(--f01-gold, #c59b43); opacity:.55;">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="M21 15l-5-5L5 19"/></svg>
                </span>
            @endif
        </a>
        <button type="button" class="f02-heart" data-card-wish aria-label="{{ $cs['wishlist'] }}" aria-pressed="false"><svg class="f01-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z"/></svg></button>
        <span class="f02-discount-badge" data-card-discount @if(!$hasDiscount) hidden @endif>-{{ $selected['discount_percentage'] ?? '' }}%</span>
        @if($images->count() > 1)
            <div class="f02-dots">
                @foreach($images as $index => $image)
                    <button type="button" data-card-image="{{ $image['card_url'] }}" data-image-alt="{{ $image['alt'] }}" data-image-variant="{{ $image['variant_id'] }}" aria-label="{{ __('f02.image', ['number' => $index+1]) }}" aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"><span></span></button>
                @endforeach
            </div>
        @endif
    </div>
    <div class="f02-meta"><span>{{ $typeLabel }}</span>
        @if($item['brand'])<a href="{{ $cs['catalog_base'].'?brands%5B0%5D='.$item['brand']['id'] }}"><bdi>{{ $item['brand']['name'] }}</bdi></a>@endif
    </div>
    <a class="f02-name" href="{{ $url }}"><bdi>{{ $item['name'] }}</bdi></a>
    <div class="f02-sizes" aria-label="{{ $cs['variant'] }}">
        @foreach($variants as $variant)
            @php($ineligiblePrice = $maxPriceAgorot !== null && ($variant['price_agorot'] >= $maxPriceAgorot || $variant['price_agorot'] < $minPriceAgorot))
            @php($vSavings = ($variant['has_discount'] ?? false) ? number_format(max(0, (float) ($variant['original_price'] ?? 0) - (float) ($variant['price'] ?? 0)), 2, '.', '') : '')
            <button type="button" data-card-size data-offer-end="{{ $variant['offer_ends_at'] ?? '' }}" data-id="{{ $variant['id'] }}" data-price="{{ $variant['price'] }}" data-original="{{ $variant['original_price'] }}" data-discount="{{ $variant['has_discount'] ? $variant['discount_percentage'] : '' }}" data-savings="{{ $vSavings }}" data-available="{{ $variant['purchasable'] ? '1' : '0' }}" data-wholesale-unavailable="{{ !empty($variant['wholesale_unavailable']) ? '1' : '0' }}" aria-pressed="{{ $variant['id'] === ($selected['id'] ?? null) ? 'true' : 'false' }}" @disabled($ineligiblePrice) @if($ineligiblePrice) data-f10-ineligible="1" title="{{ $cs['ineligible_variant'] }}" @endif><bdi>{{ $variant['label'] }}</bdi></button>
        @endforeach
    </div>
    <div class="f02-price">
        <div class="f02-amount" aria-live="polite">
            <div class="f02-price-line">
                <strong><bdi dir="ltr" data-card-price>{{ $wsUnavailable ? $cs['wholesale_unavailable'] : (($selected['price'] ?? '').' ₪') }}</bdi></strong>
                <del data-card-old @if(!$hasDiscount) hidden @endif><bdi dir="ltr">{{ $selected['original_price'] ?? '' }} ₪</bdi></del>
            </div>
            <small class="f02-savings" data-card-savings data-prefix="{{ $cs['you_save'] }}" @if(!$selectedSavings || (float)$selectedSavings <= 0) hidden @endif>{{ $selectedSavings ? ($cs['you_save'].' '.$selectedSavings.' ₪') : '' }}</small>
        </div>
        <button type="button" class="f02-bag" data-card-add aria-label="{{ $cs['add_to_cart'] }}" @disabled($wsUnavailable || !($selected['purchasable'] ?? false))><svg class="f01-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 7h14l1 14H4L5 7Z M8 8V6a4 4 0 0 1 8 0v2"/></svg></button>
    </div>
    @if(!empty($selected['offer_ends_at']) || $variants->contains(fn ($v) => !empty($v['offer_ends_at'])))
        <span class="f07-countdown" data-offer-countdown data-end="{{ $selected['offer_ends_at'] ?? '' }}" data-server-now="{{ $serverNowMs }}" data-prefix="{{ $cs['remaining'] }}" data-expired="{{ $cs['expired_refresh'] }}" data-day="{{ $cs['day'] }}" data-hour="{{ $cs['hour'] }}" data-minute="{{ $cs['minute'] }}" @if(empty($selected['offer_ends_at'])) hidden @endif></span>
    @endif
    <span class="f02-status" data-card-status aria-live="polite" @if(!$wsUnavailable && ($selected['purchasable'] ?? false)) hidden @endif>@if($wsUnavailable){{ $cs['wholesale_unavailable'] }}@elseif(!($selected['purchasable'] ?? false)){{ $cs['sold_out'] }}@endif</span>
</article>
