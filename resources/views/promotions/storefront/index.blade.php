@php
    $isWholesale = $audience === 'wholesale';
    $pageTitle = $isWholesale ? __('promotional_offers.storefront.wholesale_title') : __('promotional_offers.storefront.retail_title');
    $subtitle = $isWholesale ? __('promotional_offers.storefront.wholesale_subtitle') : __('promotional_offers.storefront.retail_subtitle');
    $emptyText = $isWholesale ? __('promotional_offers.storefront.empty_wholesale') : __('promotional_offers.storefront.empty_retail');
@endphp
<x-layout :title="$pageTitle">
    <div class="po-page" data-promotional-offers-page>
        <nav class="f05-breadcrumb" aria-label="{{ __('ui.admin_ui.breadcrumb') }}">
            <a href="{{ route('home') }}">{{ __('ui.home') }}</a> / <span>{{ $pageTitle }}</span>
        </nav>

        <header class="po-page__header">
            <div>
                <h1>{{ $pageTitle }}</h1>
                <p class="po-section-subtitle">{{ $subtitle }}</p>
            </div>
        </header>

        @unless(config('promotions.cart_calculation_enabled', true))
            <aside class="po-notice" aria-label="{{ __('promotional_offers.storefront.stage2_notice_title') }}">
                <strong>{{ __('promotional_offers.storefront.stage2_notice_title') }}:</strong>
                <span>{{ __('promotional_offers.storefront.stage2_notice_body') }}</span>
            </aside>
        @endunless

        <nav class="po-type-filters" aria-label="{{ __('promotional_offers.storefront.filter_by_type') }}">
            <a href="{{ route('promotional-offers.index') }}" @if($selectedType === null) aria-current="page" @endif>{{ __('promotional_offers.storefront.all_types') }}</a>
            @foreach(\App\Models\PromotionalOffer::TYPES as $type)
                <a href="{{ route('promotional-offers.index', ['type' => $type]) }}" @if($selectedType === $type) aria-current="page" @endif>{{ __('promotional_offers.types.'.$type) }}</a>
            @endforeach
        </nav>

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

            {{ $offers->links() }}
        @endif
    </div>
</x-layout>
