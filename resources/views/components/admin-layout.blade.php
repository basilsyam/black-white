@props(['title' => null])
@php
    $locale = app()->getLocale();
    $isRtl = in_array($locale, ['ar', 'he'], true);
    $pageTitle = $title ?? __('ui.admin');
    $unreadNotifications = request()->user()?->can('notifications.read_own')
        ? \App\Models\AdminNotification::where('recipient_id', request()->user()->id)
            ->whereNull('read_at')
            ->whereNull('dismissed_at')
            ->count()
        : 0;
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <meta name="color-scheme" content="light dark">
    <title>{{ $pageTitle }} | {{ config('app.name') }}</title>
    <script src="{{ Vite::asset('resources/js/theme-init.js') }}"></script>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="admin-body" data-admin>
    <a href="#admin-main" class="admin-skip-link">{{ __('ui.skip_to_content') }}</a>

    <div class="admin-shell" data-admin-shell>
        <aside class="admin-sidebar" data-admin-sidebar aria-label="{{ __('ui.navigation') }}">
            <div class="admin-brand">
                <a href="{{ route('admin.dashboard') }}" aria-label="{{ config('app.name') }}">
                    <span class="admin-brand-mark" aria-hidden="true"><img src="{{ asset('favicon.svg') }}" width="36" height="36" alt=""></span>
                    <span class="admin-brand-name">{{ config('app.name') }}</span>
                </a>
                <button type="button" class="admin-icon-button admin-sidebar-collapse" data-admin-sidebar-toggle
                    aria-label="{{ __('ui.admin_ui.collapse') }}" aria-expanded="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                </button>
            </div>
            <x-admin-nav />
            <div class="admin-sidebar-footer">
                <a href="{{ route('home') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l9-8 9 8v9a1 1 0 01-1 1h-5v-7H9v7H4a1 1 0 01-1-1z"/></svg>
                    <span>{{ __('ui.home') }}</span>
                </a>
            </div>
        </aside>

        <div class="admin-workspace">
            <header class="admin-topbar">
                <button type="button" class="admin-icon-button admin-desktop-sidebar-toggle" data-admin-sidebar-toggle
                    aria-label="{{ __('ui.admin_ui.collapse') }}" aria-expanded="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/></svg>
                </button>

                <button type="button" class="admin-icon-button admin-mobile-menu" data-admin-drawer-open
                    aria-label="{{ __('ui.admin_ui.open_menu') }}" aria-controls="admin-mobile-drawer" aria-expanded="false">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>

                @can('orders.view')
                    <form class="admin-global-search" method="get" action="{{ route('admin.orders.index') }}" role="search">
                        <label for="admin-global-search">{{ __('ui.admin_ui.search') }}</label>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M16 16l5 5"/></svg>
                        <input id="admin-global-search" type="search" name="q" maxlength="160"
                            value="{{ request('q') }}" placeholder="{{ __('ui.admin_ui.search') }}" autocomplete="off">
                    </form>
                @endcan

                <div class="admin-topbar-actions">
                    <details class="admin-country-menu">
                        <summary aria-label="{{ __('storefront.country') }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>
                            <span>{{ __('storefront.palestine') }}</span>
                        </summary>
                        <div class="admin-popover"><x-f01-country /></div>
                    </details>

                    <form class="admin-language-menu" method="post" action="{{ route('locale.update') }}">
                        @csrf
                        <label for="admin-locale">{{ __('ui.language') }}</label>
                        <select id="admin-locale" name="locale" onchange="this.form.submit()">
                            @foreach (['ar', 'en', 'he'] as $availableLocale)
                                <option value="{{ $availableLocale }}" @selected($locale === $availableLocale)>
                                    {{ __('f01.languages.'.$availableLocale) }}
                                </option>
                            @endforeach
                        </select>
                    </form>

                    <button type="button" class="admin-icon-button" data-admin-theme
                        aria-label="{{ __('ui.admin_ui.theme') }}" aria-pressed="false">
                        <svg class="admin-theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.66 6.34l1.41-1.41"/></svg>
                        <svg class="admin-theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15.2A9 9 0 118.8 3a7 7 0 0012.2 12.2z"/></svg>
                    </button>

                    @can('notifications.read_own')
                        <a class="admin-icon-button admin-notification-button" href="{{ route('admin.notifications.index') }}"
                            aria-label="{{ __('notifications.notifications') }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 10-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                            @if ($unreadNotifications > 0)
                                <span aria-label="{{ $unreadNotifications }} {{ __('notifications.unread') }}">{{ $unreadNotifications }}</span>
                            @endif
                        </a>
                    @endcan

                    <details class="admin-account-menu">
                        <summary>
                            <span class="admin-avatar" aria-hidden="true">{{ mb_substr(request()->user()->name, 0, 1) }}</span>
                            <span>{{ request()->user()->name }}</span>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </summary>
                        <div class="admin-popover">
                            <a href="{{ route('profile') }}">{{ __('accounts.profile') }}</a>
                            <form method="post" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit">{{ __('accounts.logout') }}</button>
                            </form>
                        </div>
                    </details>
                </div>
            </header>

            <main id="admin-main" class="admin-main" tabindex="-1">
                <nav class="admin-breadcrumb" aria-label="{{ __('ui.admin_ui.breadcrumb') }}">
                    <a href="{{ route('admin.dashboard') }}">{{ __('reports.dashboard') }}</a>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">{{ $pageTitle }}</span>
                </nav>

                @if (session('notice'))
                    <x-alert type="success" :message="session('notice')" />
                @endif
                @if (session('warning'))
                    <x-alert type="warning" :message="session('warning')" />
                @endif
                @if (session('error'))
                    <x-alert type="error" :message="session('error')" />
                @endif
                @if ($errors->any())
                    <x-alert type="error">
                        <ul class="bw-alert__list">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </x-alert>
                @endif

                <div class="admin-content">
                    <x-demo-notice />
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>

    <x-confirm-dialog />

    <dialog id="admin-mobile-drawer" class="admin-mobile-drawer" aria-label="{{ __('ui.navigation') }}">
        <div class="admin-mobile-drawer-header">
            <span class="admin-brand-mark" aria-hidden="true"><img src="{{ asset('favicon.svg') }}" width="36" height="36" alt=""></span>
            <button type="button" class="admin-icon-button" data-admin-drawer-close
                aria-label="{{ __('ui.admin_ui.close') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <x-admin-nav mobile />
    </dialog>
</body>
</html>
