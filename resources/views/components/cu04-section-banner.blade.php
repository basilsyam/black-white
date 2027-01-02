@props(['section', 'eager' => false])
@if($section->banner_mode !== 'title')
    @php
        $desktop = $section->desktopMedia ?? $section->darkDesktopMedia ?? $section->tabletMedia ?? $section->darkTabletMedia ?? $section->mobileMedia ?? $section->darkMobileMedia;
        $tablet = $section->tabletMedia ?? $section->darkTabletMedia ?? $desktop;
        $mobile = $section->mobileMedia ?? $section->darkMobileMedia ?? $tablet;
        $tagline = $section->tagline();
        $overlayText = $tagline !== '' ? $tagline : ($section->banner_mode === 'both' ? $section->title() : '');
    @endphp
    @if($desktop)
        <div class="home-section-banner home-section-banner--dark cu04-banner-unified">
            <picture class="cu04-picture">
                <source media="(max-width: 600px)" srcset="{{ $mobile->url('card') }}">
                <source media="(max-width: 1024px)" srcset="{{ $tablet->url('detail') }}">
                <img class="home-section-banner__image" src="{{ $desktop->url('gallery') }}" width="2172" height="724" alt="" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async">
            </picture>
            @if($overlayText !== '')
                <div class="home-section-banner__copy cu04-banner-tagline" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
                    <p>{{ $overlayText }}</p>
                </div>
            @endif
        </div>
    @elseif(in_array($section->system_key, ['perfumes', 'bakhoor', 'gift_boxes', 'offers', 'picks'], true))
        <x-home-section-banner :kind="$section->system_key" :phrase="$overlayText" />
    @elseif($overlayText !== '')
        <p>{{ $overlayText }}</p>
    @endif
@endif
