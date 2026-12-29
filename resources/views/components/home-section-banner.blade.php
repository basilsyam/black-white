@props(['kind', 'phrase', 'href' => null, 'label' => null])
@php
    $assetName = match ($kind) {
        'gift_boxes' => 'gift-boxes',
        'picks' => 'selected-products',
        default => $kind,
    };
    $base = 'media/banners/final-v1/'.$assetName.'/'.$assetName.'-';
    $sources = collect([480, 720, 960, 1200, 1440, 1920, 2172])
        ->map(fn ($width) => asset($base.$width.'.webp').' '.$width.'w')->implode(', ');
    $tone = in_array($kind, ['offers', 'picks'], true) ? 'light' : 'dark';
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }}
    class="home-section-banner home-section-banner--{{ $tone }}{{ $href ? ' home-section-banner--link' : '' }}"
    data-home-banner="{{ $kind }}"
    @if($href) href="{{ $href }}" aria-label="{{ $label ?: $phrase }}" @endif
>
    <img class="home-section-banner__image" src="{{ asset($base.'960.webp') }}"
        srcset="{{ $sources }}" sizes="(min-width: 1500px) 1440px, (min-width: 800px) 96vw, calc(100vw - 32px)"
        width="2172" height="724" alt="" loading="lazy" decoding="async">
    <div class="home-section-banner__copy">
        <p>{{ $phrase }}</p>
    </div>
</{{ $tag }}>
