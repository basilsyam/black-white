@props(['offer'])
<article class="po-card" data-promo-offer-card data-offer-id="{{ $offer['id'] }}" data-offer-type="{{ $offer['offer_type'] }}">
    <a class="po-card__media" href="{{ $offer['url'] }}" tabindex="-1" aria-hidden="true">
        @if(!empty($offer['image']['card_url']))
            <img src="{{ $offer['image']['card_url'] }}" alt="{{ $offer['image']['alt'] }}" width="400" height="400" loading="lazy" decoding="async">
        @else
            <div class="po-card__fallback">
                <x-f01-icon name="offers" />
                <span>{{ $offer['offer_type_label'] }}</span>
            </div>
        @endif
    </a>

    <div class="po-card__body">
        <div class="po-card__badges">
            <span class="po-pill po-pill--gold">{{ $offer['offer_type_label'] }}</span>
            @if($offer['audience'] === 'wholesale')
                <span class="po-pill po-pill--dark">{{ $offer['audience_label'] }}</span>
            @endif
        </div>

        <h3 class="po-card__title">
            <a href="{{ $offer['url'] }}"><bdi>{{ $offer['name'] }}</bdi></a>
        </h3>

        <p class="po-card__headline"><strong><bdi>{{ $offer['headline'] }}</bdi></strong></p>

        @if($offer['description'] !== '')
            <p class="po-card__desc"><bdi>{{ \Illuminate\Support\Str::limit($offer['description'], 150) }}</bdi></p>
        @endif

        @if($offer['offer_type'] === 'fixed_price_bundle' && !empty($offer['bundle_summary']))
            <div class="po-card__targets">
                <span class="po-card__label">{{ __('promotional_offers.storefront.bundle_includes') }}:</span>
                <div class="po-chips">
                    @foreach(array_slice($offer['bundle_summary'], 0, 4) as $comp)
                        <span class="po-chip"><bdi>{{ $comp['quantity'] }} × {{ $comp['label'] }}</bdi></span>
                    @endforeach
                </div>
            </div>
        @elseif(!empty($offer['qualifying_chips']))
            <div class="po-card__targets">
                <span class="po-card__label">{{ __('promotional_offers.storefront.eligible_items') }}:</span>
                <div class="po-chips">
                    @foreach(array_slice($offer['qualifying_chips'], 0, 4) as $chip)
                        <span class="po-chip"><bdi>{{ $chip['label'] }}</bdi></span>
                    @endforeach
                </div>
            </div>
        @elseif(!empty($offer['qualifying_scope_label']))
            <p class="po-card__scope"><bdi>{{ $offer['qualifying_scope_label'] }}</bdi></p>
        @endif

        @if(!empty($offer['gift_summary']))
            <p class="po-card__gift">
                <strong>{{ __('promotional_offers.storefront.gift_rule') }}:</strong>
                <bdi>{{ $offer['gift_summary']['mode_label'] }}</bdi>
            </p>
        @endif

        <div class="po-card__footer">
            <span class="po-card__date">
                @if(!empty($offer['ends_at_display']))
                    <bdi>{{ __('promotional_offers.storefront.valid_until', ['date' => $offer['ends_at_display']]) }}</bdi>
                @else
                    {{ __('promotional_offers.storefront.ongoing') }}
                @endif
            </span>
            <a class="po-card__cta" href="{{ $offer['url'] }}">{{ __('promotional_offers.storefront.view_details') }}</a>
        </div>
    </div>
</article>
