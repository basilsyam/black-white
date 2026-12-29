@php($seoHelper = app(\App\Support\StorefrontSeo::class))
<x-layout :title="__('ui.home')" :seo-metadata="$seoHelper->homeMetadata()" :structured="$seoHelper->homeStructuredData()">
    <x-f01-hero />
    <div data-home-offers data-url="{{ route('catalog.home_offers') }}" data-next="{{ $offerBoundary ?? '' }}" data-server-now="{{ now()->getTimestampMs() }}">
        <x-featured-perfumes collection="offers" :items="$homeOffers ?? collect()" />
    </div>
    @if($promotionalOffersEnabled ?? false)
        <x-home-promotional-offers :offers="$homePromotionalOffers ?? collect()" :audience="$currentAudience ?? 'retail'" :show-banner="($homeOffers ?? collect())->isEmpty()" />
    @endif
    <x-home-picks :items="$homePicks['items'] ?? collect()" :has-more="$homePicks['has_more'] ?? false" />
    <x-featured-perfumes collection="perfumes" :items="$sections['perfumes']['items'] ?? collect()" />
    <x-featured-perfumes collection="gift_boxes" :items="$sections['gift_boxes']['items'] ?? collect()" />
    <x-home-price :filters="$homePrice['filters']" :selected-filter="$homePrice['selected']" :items="$homePrice['items']" :paginator="$homePrice['paginator']" :has-any-qualifying="$homePrice['has_any']" :hide-when-empty="$homePrice['hide_when_empty'] ?? false" :per-page="$homePrice['per_page']" />
    <x-featured-perfumes collection="bakhoor" :items="$sections['bakhoor']['items'] ?? collect()" />
</x-layout>
