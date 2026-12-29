@props(['item', 'homeOffer' => false, 'maxPriceAgorot' => null])
@php
    $variants = collect($item['variants']);
    $selected = $variants->firstWhere('purchasable', true) ?? $variants->first();
    if ($homeOffer) {
        $selected = $variants->first(fn ($variant) => ($variant['has_discount'] ?? false) && ($variant['offer_placement'] ?? '') === 'home_and_offers' && $variant['purchasable'])
            ?? $variants->first(fn ($variant) => ($variant['has_discount'] ?? false) && ($variant['offer_placement'] ?? '') === 'home_and_offers') ?? $selected;
    } elseif ($maxPriceAgorot !== null) {
        $qualifying = $variants->filter(fn ($variant) => $variant['price_agorot'] < $maxPriceAgorot);
        $qualifyingPurchasable = $qualifying->filter(fn ($variant) => $variant['purchasable']);
        $selected = ($qualifyingPurchasable->isNotEmpty() ? $qualifyingPurchasable : $qualifying)
            ->sortBy('price_agorot')
            ->first() ?? $selected;
    }
    $images = collect($item['images'])->filter(fn ($image) => $image['card_url'])->values();
    $primary = $images->first();
    $url = route('catalog.product', $item['id']);
@endphp
<article class="f02-card" data-product-card data-product-id="{{ $item['id'] }}" data-variant-id="{{ $selected['id'] ?? '' }}" data-added="{{ __('f02.added') }}" data-error="{{ __('ui.common.error') }}" data-sold-out="{{ __('catalog.sold_out') }}" data-available="{{ __('catalog.available') }}" data-wholesale-unavailable="{{ __('f18.wholesale_unavailable') }}">
    <div class="f02-photo">
        <a href="{{ $url }}" data-card-photo>
            @if($primary)
                <img src="{{ $primary['card_url'] }}" alt="{{ $primary['alt'] }}" width="400" height="400" loading="lazy" decoding="async">
            @else
                <span>{{ __('f02.no_image') }}</span>
            @endif
        </a>
        <button type="button" class="f02-heart" data-card-wish aria-label="{{ __('order.wishlist') }}" aria-pressed="false"><x-f01-icon name="wishlist" /></button>
        @if($images->count() > 1)
            <div class="f02-dots">
                @foreach($images as $index => $image)
                    <button type="button" data-card-image="{{ $image['card_url'] }}" data-image-alt="{{ $image['alt'] }}" data-image-variant="{{ $image['variant_id'] }}" aria-label="{{ __('f02.image', ['number' => $index+1]) }}" aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"><span></span></button>
                @endforeach
            </div>
        @endif
    </div>
    <div class="f02-meta"><span>{{ __('catalog.types.'.$item['product_type']) }}</span>
        @if($item['brand'])<a href="{{ route('catalog.index', ['brands' => [$item['brand']['id']]]) }}"><bdi>{{ $item['brand']['name'] }}</bdi></a>@endif
    </div>
    <a class="f02-name" href="{{ $url }}"><bdi>{{ $item['name'] }}</bdi></a>
    <div class="f02-sizes" aria-label="{{ __('order.variant') }}">
        @foreach($variants as $variant)
            @php($ineligiblePrice = $maxPriceAgorot !== null && $variant['price_agorot'] >= $maxPriceAgorot)
            <button type="button" data-card-size data-offer-end="{{ $variant['offer_ends_at'] ?? '' }}" data-id="{{ $variant['id'] }}" data-price="{{ $variant['price'] }}" data-original="{{ $variant['original_price'] }}" data-discount="{{ $variant['has_discount'] ? $variant['discount_percentage'] : '' }}" data-available="{{ $variant['purchasable'] ? '1' : '0' }}" data-wholesale-unavailable="{{ !empty($variant['wholesale_unavailable']) ? '1' : '0' }}" aria-pressed="{{ $variant['id'] === ($selected['id'] ?? null) ? 'true' : 'false' }}" @disabled($ineligiblePrice) @if($ineligiblePrice) data-f10-ineligible="1" title="{{ __('f08.price.ineligible_variant') }}" @endif><bdi>{{ $variant['label'] }}</bdi></button>
        @endforeach
    </div>
    @php($wsUnavailable = (bool) ($selected['wholesale_unavailable'] ?? false))
    <div class="f02-price">
        <div class="f02-amount" aria-live="polite">
            <strong><bdi data-card-price>{{ $wsUnavailable ? __('f18.wholesale_unavailable') : (($selected['price'] ?? '').' ₪') }}</bdi></strong>
            <del data-card-old @if($wsUnavailable || !($selected['has_discount'] ?? false)) hidden @endif><bdi>{{ $selected['original_price'] ?? '' }} ₪</bdi></del>
            <span data-card-discount @if($wsUnavailable || !($selected['has_discount'] ?? false)) hidden @endif>{{ $selected['discount_percentage'] ?? '' }}%</span>
        </div>
        <button type="button" class="f02-bag" data-card-add aria-label="{{ __('order.add_to_cart') }}" @disabled($wsUnavailable || !($selected['purchasable'] ?? false))><x-f01-icon name="cart" /></button>
    </div>
    <span class="f02-status" data-card-status aria-live="polite">@if($wsUnavailable){{ __('f18.wholesale_unavailable') }}@elseif(!($selected['purchasable'] ?? false)){{ __('catalog.sold_out') }}@endif</span>
    <span class="f07-countdown" data-offer-countdown data-end="{{ $selected['offer_ends_at'] ?? '' }}" data-server-now="{{ now()->getTimestampMs() }}" data-prefix="{{ __('f07.remaining') }}" data-expired="{{ __('f07.expired_refresh') }}" data-day="{{ __('f07.day') }}" data-hour="{{ __('f07.hour') }}" data-minute="{{ __('f07.minute') }}" @if(empty($selected['offer_ends_at'])) hidden @endif></span>
</article>

