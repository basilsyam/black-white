@props(['items', 'banner' => null, 'collection' => 'perfumes'])
@if($items->isNotEmpty())
    @php
        $desktop = $banner?->desktopMedia?->url('desktop');
        $mobile = $banner?->mobileMedia?->url('mobile');
        $base = match ($collection) {
            'bakhoor' => 'media/banners/bakhoor/',
            'gift_boxes' => 'media/banners/giftboxes/',
            'offers' => 'media/banners/offers/',
            default => 'media/banners/featured-perfumes/perfume-1-',
        };
        $title = $collection === 'offers' ? __('f07.title') : ($collection === 'perfumes' ? __('f02.title') : __("f03.{$collection}.title"));
        $phrase = $collection === 'offers' ? __('f07.phrase') : ($collection === 'perfumes' ? __('f02.phrase') : __("f03.{$collection}.phrase"));
        $label = $collection === 'offers' ? __('f07.all') : ($collection === 'perfumes' ? __('f02.all') : __("f03.{$collection}.all"));
        $sectionId = 'featured-'.$collection;
        $desktopDimensions = $banner?->desktopMedia?->variants['desktop'] ?? [];
        $mobileDimensions = $banner?->mobileMedia?->variants['mobile'] ?? [];
        $defaultDesktopHeight = $collection === 'offers' ? 724 : ($collection === 'perfumes' ? 480 : 640);
    @endphp
    <section class="f02-section f02-{{ $collection }}" data-product-rail aria-labelledby="{{ $sectionId }}">
        <div class="f02-heading">
            <h2 id="{{ $sectionId }}">{{ $banner?->localized('title') ?: $title }}</h2>
            <a href="{{ route('catalog.'.$collection) }}" class="f02-all">{{ $banner?->localized('button_text') ?: $label }} <span aria-hidden="true">↗</span></a>
        </div>
        <div class="f02-banner">
            <picture>
                <source media="(max-width: 599px)" srcset="{{ $mobile ?: ($desktop ?: asset($base.'mobile.webp')) }}" width="{{ $mobile ? ($mobileDimensions['width'] ?? 800) : ($desktop ? ($desktopDimensions['width'] ?? 1600) : 1080) }}" height="{{ $mobile ? ($mobileDimensions['height'] ?? 400) : ($desktop ? ($desktopDimensions['height'] ?? 800) : ($collection === 'offers' ? 360 : 540)) }}">
                <source media="(max-width: 1023px)" srcset="{{ $desktop ?: asset($base.'tablet.webp') }}" width="{{ $desktop ? ($desktopDimensions['width'] ?? 1600) : ($collection === 'offers' ? 1440 : 1200) }}" height="{{ $desktop ? ($desktopDimensions['height'] ?? 800) : ($collection === 'offers' ? 480 : 400) }}">
                <img src="{{ $desktop ?: asset($base.'desktop.webp') }}" alt="" width="{{ $desktop ? ($desktopDimensions['width'] ?? 1600) : ($collection === 'offers' ? 2172 : 1920) }}" height="{{ $desktop ? ($desktopDimensions['height'] ?? 800) : $defaultDesktopHeight }}" loading="lazy" decoding="async">
            </picture>
            <p>{{ $banner?->localized('description') ?: $phrase }}</p>
        </div>
        <div class="f02-controls" hidden>
            <button type="button" data-rail-step="-1" aria-label="{{ __('f02.previous') }}"><span aria-hidden="true">‹</span></button>
            <button type="button" data-rail-step="1" aria-label="{{ __('f02.next') }}"><span aria-hidden="true">›</span></button>
        </div>
        <div class="f02-rail" tabindex="0" aria-label="{{ $title }}">
            @foreach($items as $item)
                <x-product-card :item="$item" :home-offer="$collection === 'offers'" />
            @endforeach
        </div>
    </section>
@endif
