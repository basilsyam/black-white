@php
    $heroMedia = [];
    foreach (['mobile', 'tablet', 'desktop', 'ultrawide'] as $size) {
        foreach (['mp4', 'webm', 'webp'] as $format) {
            $path = "media/hero/bw-{$size}.{$format}";
            $heroMedia[$size][$format] = is_file(public_path($path)) ? asset($path).'?v='.filemtime(public_path($path)) : null;
        }
    }
@endphp
<section class="f01-hero" aria-labelledby="f01-hero-title" data-f01-hero>
    @if($heroMedia['desktop']['webp'])
        <picture>
            @if($heroMedia['mobile']['webp'])<source media="(orientation: portrait) and (max-width: 599px)" srcset="{{ $heroMedia['mobile']['webp'] }}">@endif
            @if($heroMedia['tablet']['webp'])<source media="(orientation: portrait)" srcset="{{ $heroMedia['tablet']['webp'] }}">@endif
            @if($heroMedia['ultrawide']['webp'])<source media="(min-aspect-ratio: 2/1)" srcset="{{ $heroMedia['ultrawide']['webp'] }}">@endif
            <img class="f01-poster" src="{{ $heroMedia['desktop']['webp'] }}" alt="" width="1920" height="1080" fetchpriority="high">
        </picture>
    @endif
    <video class="f01-video" width="1920" height="1080" muted loop playsinline preload="none" aria-hidden="true" data-media="{{ json_encode($heroMedia) }}"></video>
    <div class="f01-hero-copy">
        <h1 id="f01-hero-title">{{ __('f01.hero') }}</h1>
        <a class="f01-hero-cta" href="{{ route('catalog.index') }}">{{ __('f01.shop_now') }}</a>
    </div>
    <button class="f01-video-control" type="button" data-f01-video-toggle data-play="{{ __('f01.play') }}" data-pause="{{ __('f01.pause') }}" aria-label="{{ __('f01.play') }}" hidden><span aria-hidden="true">▶</span></button>
</section>
