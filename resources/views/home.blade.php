@php($seoHelper = app(\App\Support\StorefrontSeo::class))
<x-layout :title="__('ui.home')" :seo-metadata="$seoHelper->homeMetadata()" :structured="$seoHelper->homeStructuredData()">
    <x-f01-hero />
    @if($homepageSections !== null)
        @foreach($homepageSections as $section)
            @switch($section->system_key)
                @case('offers')
                    <div data-home-offers data-url="{{ route('catalog.home_offers') }}" data-next="{{ $offerBoundary ?? '' }}" data-server-now="{{ now()->getTimestampMs() }}">
                        <x-featured-perfumes collection="offers" :items="($homeOffers ?? collect())->take($section->product_limit)" :section="$section" />
                    </div>
                    @if(($promotionalOffersEnabled ?? false) && ($homePromotionalOffers ?? collect())->isNotEmpty())
                        <x-home-promotional-offers :offers="($homePromotionalOffers ?? collect())->take($section->product_limit)" :audience="$currentAudience ?? 'retail'" :show-banner="($homeOffers ?? collect())->isEmpty()" :section="$section" />
                    @endif
                    @break
                @case('promotions')
                    @break
                @case('picks')
                    <x-home-picks :items="$homePicks['items'] ?? collect()" :has-more="$homePicks['has_more'] ?? false" :section="$section" />
                    @break
                @case('price')
                    <x-home-price :filters="$homePrice['filters']" :selected-filter="$homePrice['selected']" :items="$homePrice['items']" :paginator="$homePrice['paginator']" :has-any-qualifying="$homePrice['has_any']" :hide-when-empty="true" :per-page="$homePrice['per_page']" :section="$section" />
                    @break
                @default
                    <x-dynamic-home-section :section="$section" :items="$dynamicItems->get($section->id, collect())" />
            @endswitch
        @endforeach
    @else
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
    @endif
</x-layout>
