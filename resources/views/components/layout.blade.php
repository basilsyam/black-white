<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), ['ar', 'he'], true) ? 'rtl' : 'ltr' }}">
<head>
    @php
        $seoService = app(\App\Support\StorefrontSeo::class);
        $seo = $seoService->page(request());
        $currentLocale = app()->getLocale();
        $resolvedTitle = $seoMetadata['title'] ?? $structured['name'] ?? $title ?? __('ui.brand_name');
        $resolvedDescription = $seoMetadata['description'] ?? $structured['description'] ?? null;
        $resolvedImage = $seoMetadata['image'] ?? $structured['image'] ?? $seoService->absoluteUrl('og-default.png');
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FFFFFF" data-bw-theme-color>
    <link rel="icon" type="image/svg+xml" sizes="any" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('pwa-192.png') }}">
    <title>{{ $seoMetadata['title'] ?? $title ?? __('ui.shop') }} | {{ __('ui.brand_name') }}</title>
    @if ($seo)
        <meta name="robots" content="{{ $seo['robots'] }}">
        <link rel="canonical" href="{{ $seo['canonical'] }}">
        @if ($seo['robots'] === 'index, follow')
            @foreach ($seo['alternates'] as $locale => $href)
                <link rel="alternate" hreflang="{{ $locale }}" href="{{ $href }}">
            @endforeach
            <link rel="alternate" hreflang="x-default" href="{{ $seo['x_default'] }}">
        @endif
        @if ($resolvedDescription)
            <meta name="description" content="{{ $resolvedDescription }}">
        @endif
        <meta property="og:type" content="{{ $seo['og_type'] ?? 'website' }}">
        <meta property="og:site_name" content="{{ __('ui.brand_name') }}">
        <meta property="og:locale" content="{{ $seoService->ogLocale($currentLocale) }}">
        @foreach ($seo['alternates'] as $altLocale => $altHref)
            @if ($altLocale !== $currentLocale)
                <meta property="og:locale:alternate" content="{{ $seoService->ogLocale($altLocale) }}">
            @endif
        @endforeach
        <meta property="og:url" content="{{ $seo['canonical'] }}">
        <meta property="og:title" content="{{ $resolvedTitle }}">
        @if ($resolvedDescription)
            <meta property="og:description" content="{{ $resolvedDescription }}">
        @endif
        @if ($resolvedImage)
            <meta property="og:image" content="{{ $resolvedImage }}">
            @if (!empty($seoMetadata['image_width']) && !empty($seoMetadata['image_height']))
                <meta property="og:image:width" content="{{ $seoMetadata['image_width'] }}">
                <meta property="og:image:height" content="{{ $seoMetadata['image_height'] }}">
            @endif
        @endif
        <meta name="twitter:card" content="{{ !empty($structured['image']) ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title" content="{{ $resolvedTitle }}">
        @if ($resolvedDescription)
            <meta name="twitter:description" content="{{ $resolvedDescription }}">
        @endif
        @if ($resolvedImage)
            <meta name="twitter:image" content="{{ $resolvedImage }}">
        @endif
        @if (!empty($structured))
            <script type="application/ld+json">{!! json_encode($structured, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
        @endif
    @else
        <meta name="robots" content="noindex, nofollow">
    @endif
    @if ($seo)
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    @endif
    <script src="{{ Vite::asset('resources/js/theme-init.js') }}"></script>
    @php
        $entries = ['resources/css/app.css', 'resources/js/app.js'];
        if (request()->routeIs('home')) {
            $entries[] = 'resources/js/f08-home.js';
        }
        if (request()->routeIs('catalog.*')) {
            $entries[] = 'resources/js/f05.js';
        }
        if (request()->routeIs('checkout.index')) {
            $entries[] = 'resources/js/checkout.js';
        }
        if (request()->routeIs('orders.track')) {
            $entries[] = 'resources/js/order-tracking.js';
        }
    @endphp
    @vite($entries)
</head>
<body class="f01-body {{ request()->routeIs('home') ? 'f01-home' : '' }}"
    data-account-loading="{{ __('accounts.loading') }}"
    data-f19-offline="{{ __('f19.offline.title') }}"
    data-f19-reconnected="{{ __('f19.offline.reconnected') }}"
    data-f19-dismiss="{{ __('f19.actions.dismiss') }}">
<a href="#main-content" class="skip-link">{{ __('ui.skip_to_content') }}</a>
<x-f01-header :seo="$seo" />
<x-demo-notice />
<main id="main-content" tabindex="-1">
    @if (session('notice'))<x-alert type="success" :message="session('notice')" />@endif
    @if (session('warning'))<x-alert type="warning" :message="session('warning')" />@endif
    @if (session('error'))<x-alert type="error" :message="session('error')" />@endif
    @if (isset($errors) && $errors->any())
        <x-alert type="error">
            <ul class="bw-alert__list">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </x-alert>
    @endif
    {{ $slot }}
</main>
<x-storefront-footer />
<button type="button" class="bw-back-to-top" data-bw-back-to-top aria-label="{{ __('ui.back_to_top') }}" hidden>
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 15l-6-6-6 6"/></svg>
</button>
<x-confirm-dialog />
</body>
</html>
