@props(['banners' => collect()])

@if ($banners->isNotEmpty())
    <section class="banner-slider" data-banner-slider data-interval="3000" tabindex="0">
        @foreach ($banners as $index => $banner)
            @php
                $desktopUrl = $banner->desktopMedia?->url('desktop');
                $mobileUrl = $banner->mobileMedia?->url('mobile');
                $destUrl = $banner->destinationUrl();
                $title = $banner->localized('title');
                $desc = $banner->localized('description');
                $btn = $banner->localized('button_text');
            @endphp
            <div class="banner-slide" data-banner-slide @if ($index > 0) hidden @endif>
                <picture>
                    @if ($mobileUrl)
                        <source media="(max-width: 767px)" srcset="{{ $mobileUrl }}">
                    @endif
                    <img
                        src="{{ $desktopUrl }}"
                        alt="{{ $title ?? config('app.name') }}"
                        width="{{ $banner->desktopMedia?->variants['desktop']['width'] ?? 1600 }}"
                        height="{{ $banner->desktopMedia?->variants['desktop']['height'] ?? 600 }}"
                        @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif
                        decoding="async"
                    >
                </picture>
                @if ($title || $desc || ($destUrl && $btn))
                    <div>
                        @if ($title)<h2>{{ $title }}</h2>@endif
                        @if ($desc)<p>{{ $desc }}</p>@endif
                        @if ($destUrl)<a href="{{ $destUrl }}">{{ $btn ?: __('catalog.view') }}</a>@endif
                    </div>
                @endif
            </div>
        @endforeach

        @if ($banners->count() > 1)
            <div>
                <button type="button" data-banner-prev>{{ __('media.previous') }}</button>
                <button type="button" data-banner-next>{{ __('media.next') }}</button>
                @foreach ($banners as $index => $banner)
                    <button type="button" data-banner-dot aria-current="{{ $index === 0 ? 'true' : 'false' }}">{{ $index + 1 }}</button>
                @endforeach
            </div>
        @endif
    </section>
@else
    <section class="hero-fallback">
        <h1>{{ config('app.name') }}</h1>
        <p>{{ __('ui.coming_soon') }}</p>
        <a href="{{ route('catalog.index') }}">{{ __('catalog.catalog') }}</a>
    </section>
@endif
