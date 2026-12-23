<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), ['ar', 'he'], true) ? 'rtl' : 'ltr' }}">
<head>
    @php($seo = app(\App\Support\StorefrontSeo::class)->page(request()))
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" sizes="any" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <title>{{ $seoMetadata['title'] ?? $title ?? __('ui.shop') }} | {{ config('app.name') }}</title>
    @if ($seo)
        <link rel="canonical" href="{{ $seo['canonical'] }}">
        @foreach ($seo['alternates'] as $locale => $href)
            <link rel="alternate" hreflang="{{ $locale }}" href="{{ $href }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ $seo['alternates']['ar'] }}">
        <meta property="og:url" content="{{ $seo['canonical'] }}">
        <meta property="og:title" content="{{ $seoMetadata['title'] ?? $structured['name'] ?? $title ?? config('app.name') }}">
        @php($description = $seoMetadata['description'] ?? $structured['description'] ?? null)
        @if ($description)
            <meta name="description" content="{{ $description }}">
            <meta property="og:description" content="{{ $description }}">
        @endif
        @if (!empty($structured['image']))
            <meta property="og:image" content="{{ $structured['image'] }}">
        @endif
        @if (!empty($structured))
            <script type="application/ld+json">{!! json_encode($structured, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
        @endif
    @else
        <meta name="robots" content="noindex, nofollow">
    @endif
    @if ($seo)
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <meta name="theme-color" content="#151515">
        <link rel="apple-touch-icon" href="{{ asset('pwa-192.png') }}">
    @endif
    <script src="{{ Vite::asset('resources/js/theme-init.js') }}"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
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
    @if (session('notice'))<p role="status">{{ session('notice') }}</p>@endif
    @if (isset($errors) && $errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    {{ $slot }}
</main>
<x-storefront-footer />
</body>
</html>
