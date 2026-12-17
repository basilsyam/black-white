<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), ['ar', 'he'], true) ? 'rtl' : 'ltr' }}">
<head>
    @php($seo = app(\App\Support\StorefrontSeo::class)->page(request()))
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-account-loading="{{ __('accounts.loading') }}">
<header>
    <a href="{{ route('home') }}">{{ config('app.name') }}</a>
    <nav aria-label="{{ __('ui.navigation') }}">
        <a href="{{ route('home') }}">{{ __('ui.home') }}</a>
        <a href="{{ route('catalog.index') }}">{{ __('catalog.catalog') }}</a>
        <a href="{{ route('cart.index') }}">{{ __('order.cart') }}</a>
        <a href="{{ route('wishlist.index') }}">{{ __('order.wishlist') }}</a>
        @guest
            <a href="{{ route('login') }}">{{ __('accounts.login') }}</a>
        @else
            <a href="{{ route('profile') }}">{{ __('accounts.profile') }}</a>
            @if (auth()->user()->account_type === 'merchant')
                <a href="{{ route('merchant.status') }}">{{ __('accounts.application_status') }}</a>
            @endif
            @can('catalog.manage_products')<a href="{{ route('admin.products.index') }}">{{ __('catalog.products') }}</a>@endcan
            @can('catalog.manage_brands')<a href="{{ route('admin.brands.index') }}">{{ __('catalog.brands') }}</a>@endcan
            @can('catalog.manage_categories')<a href="{{ route('admin.categories.index') }}">{{ __('catalog.categories') }}</a>@endcan
            @can('stock.view')<a href="{{ route('admin.inventory.index') }}">{{ __('catalog.inventory') }}</a>@endcan
            @can('reports.view')<a href="{{ route('admin.dashboard') }}">{{ __('reports.dashboard') }}</a>@endcan
            @can('reports.view')<a href="{{ route('admin.reports.orders') }}">{{ __('reports.reports') }}</a>@endcan
            @can('backups.view')<a href="{{ route('admin.backups.index') }}">{{ __('reports.backups') }}</a>@endcan
            @can('orders.view')<a href="{{ route('admin.orders.index') }}">{{ __('order.orders') }}</a>@endcan
            @can('notifications.read_own')
                <a href="{{ route('admin.notifications.index') }}" data-notification-bell data-poll-url="{{ route('admin.notifications.poll') }}" data-interval="15000">
                    {{ __('notifications.notifications') }} (<span data-notification-count>{{ \App\Models\AdminNotification::where('recipient_id', auth()->id())->whereNull('read_at')->count() }}</span>)
                </a>
            @endcan
            @can('notifications.manage_settings')<a href="{{ route('admin.outbound-messages.index') }}">{{ __('notifications.outbound_messages') }}</a>@endcan
            @can('payments.manage_accounts')<a href="{{ route('admin.transfer-accounts.index') }}">{{ __('financial.transfer_accounts') }}</a>@endcan
            @can('promotions.manage_discounts')<a href="{{ route('admin.offers.index') }}">{{ __('pricing.offers') }}</a>@endcan
            @can('settings.manage_delivery_fees')<a href="{{ route('admin.delivery-regions.index') }}">{{ __('order.delivery_regions') }}</a>@endcan
            @can('settings.manage_banners')<a href="{{ route('admin.banners.index') }}">{{ __('media.banners') }}</a>@endcan
            @can('settings.manage_search_suggestions')<a href="{{ route('admin.suggestions.index') }}">{{ __('media.search_suggestions') }}</a>@endcan
            @can('merchants.view')<a href="{{ route('admin.merchants.index') }}">{{ __('accounts.merchants') }}</a>@endcan
            @can('employees.view')<a href="{{ route('admin.employees.index') }}">{{ __('accounts.employees') }}</a>@endcan
            @can('reports.view_audit')<a href="{{ route('admin.audit.index') }}">{{ __('accounts.audit') }}</a>@endcan
            <form method="post" action="{{ route('logout') }}" data-account-form>
                @csrf
                <button type="submit">{{ __('accounts.logout') }}</button>
            </form>
        @endguest
    </nav>
    @if ($seo)
        <nav aria-label="{{ __('storefront.country') }}">
            <span aria-current="true">🇵🇸 {{ __('storefront.palestine') }}</span>
            <a href="{{ config('services.egypt_storefront.url') }}" rel="noreferrer">🇪🇬 {{ __('storefront.egypt') }}</a>
        </nav>
        <nav aria-label="{{ __('ui.language') }}">
            @foreach (['ar' => 'العربية', 'en' => 'English', 'he' => 'עברית'] as $code => $label)
                <a href="{{ $seo['alternates'][$code] }}" lang="{{ $code }}" @if(app()->getLocale() === $code) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <button type="button" data-install-pwa hidden>{{ __('storefront.install') }}</button>
        <details>
            <summary>{{ __('storefront.install_help') }}</summary>
            <p>{{ __('storefront.install_instructions') }}</p>
        </details>
    @else
    <form method="post" action="{{ route('locale.update') }}">
        @csrf
        <label for="locale">{{ __('ui.language') }}</label>
        <select name="locale" id="locale">
            @foreach (['ar' => 'العربية', 'en' => 'English', 'he' => 'עברית'] as $code => $label)
                <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit">{{ __('ui.change') }}</button>
    </form>
    @endif
    <p data-offline role="status" tabindex="-1" hidden>{{ __('storefront.offline') }}</p>
</header>
<main>
    @if (session('notice'))<p role="status">{{ session('notice') }}</p>@endif
    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    {{ $slot }}
</main>
</body>
</html>
