@props(['offers', 'audience' => 'retail', 'showBanner' => true, 'section' => null])
@php
    $isWholesale = $audience === 'wholesale';
    $heading = $isWholesale ? __('promotional_offers.storefront.wholesale_title') : __('promotional_offers.storefront.retail_title');
    $subtitle = $isWholesale ? __('promotional_offers.storefront.wholesale_subtitle') : __('promotional_offers.storefront.retail_subtitle');
    $emptyText = $isWholesale ? __('promotional_offers.storefront.empty_wholesale') : __('promotional_offers.storefront.empty_retail');
@endphp
<section class="f02-section po-home-section" data-home-promotional-offers aria-labelledby="home-promotional-offers-heading">
    <div class="f02-heading">
        @if(! $section || $section->show_title)
            <h2 id="home-promotional-offers-heading">{{ $section?->title() ?? $heading }}</h2>
        @endif
        @unless($showBanner)
            <a href="{{ route('catalog.offers') }}" class="f02-all">{{ __('promotional_offers.storefront.view_all') }} <span aria-hidden="true">↗</span></a>
        @endunless
    </div>
    <p class="po-section-subtitle">{{ $subtitle }}</p>
    @if($section)
        <x-cu04-section-banner :section="$section" />
    @elseif($showBanner)
        <x-home-section-banner kind="offers" :phrase="__('f07.phrase')" :href="route('catalog.offers')" :label="__('promotional_offers.storefront.view_all')" />
    @endif

    @if($offers->isEmpty())
        <div class="po-empty" role="status">
            <p>{{ $emptyText }}</p>
            <a class="po-btn-outline" href="{{ route('catalog.index') }}">{{ __('promotional_offers.storefront.browse_catalog') }}</a>
        </div>
    @else
        <div class="po-grid">
            @foreach($offers as $offer)
                <x-promotional-offer-card :offer="$offer" />
            @endforeach
        </div>
    @endif
</section>
