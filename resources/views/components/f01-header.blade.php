@props(['seo' => null])
@php
    $links = ['perfumes', 'bakhoor', 'gift_boxes'];
    $logo = Vite::asset('resources/images/bw-logo.webp');
    $languageLabel = __('f01.languages.'.app()->getLocale());
    $accountUrl = route(auth()->check() ? (auth()->user()->account_type === 'customer' ? 'account.overview' : 'profile') : 'login');
@endphp
<header class="f01-header" data-f01-header data-catalog="{{ route('catalog.index') }}" data-brands="{{ route('catalog.brands') }}" data-quote="{{ route('cart.quote') }}" data-product="{{ route('catalog.product', ['product' => '__ID__']) }}" data-csrf="{{ csrf_token() }}" data-error="{{ __('ui.common.error') }}" data-loading="{{ __('f01.loading') }}" data-empty-cart="{{ __('order.cart_empty') }}" data-empty-wishlist="{{ __('order.wishlist_empty') }}" data-remove="{{ __('ui.common.remove') }}" data-add="{{ __('order.add_to_cart') }}" data-region-required="{{ __('f01.region_required') }}" data-unavailable="{{ __('f01.unavailable') }}">
    <div class="f01-top">
        <div class="f01-group f01-start">
            <x-f01-trigger panel="menu" :label="__('ui.navigation')" icon="menu" class="f01-mobile" />
            <x-f01-trigger panel="country" :label="__('storefront.palestine')" class="f01-desktop" />
            <x-f01-trigger panel="language" :label="$languageLabel" class="f01-desktop" />
            <x-f01-trigger panel="search" :label="__('catalog.search')" icon="search" />
            <button type="button" class="f01-trigger f01-desktop" data-f01-theme aria-label="{{ __('f01.theme') }}" aria-pressed="false"><x-f01-icon name="theme" /></button>
        </div>
        <a class="f01-logo" href="{{ route('home') }}"><img src="{{ $logo }}" alt="{{ config('app.name') }}" width="140" height="88"></a>
        <div class="f01-group f01-end">
            <x-f01-trigger panel="account" :label="__('f01.account')" icon="account" class="f01-desktop" :href="$accountUrl" />
            <x-f01-trigger panel="wishlist" :label="__('order.wishlist')" icon="wishlist" class="f01-desktop" :href="route('wishlist.index')" />
            <x-f01-trigger panel="cart" :label="__('order.cart')" icon="cart" :href="route('cart.index')" />
            <button type="button" class="f01-trigger f01-mobile" data-f01-theme aria-label="{{ __('f01.theme') }}" aria-pressed="false"><x-f01-icon name="theme" /></button>
        </div>
    </div>
    <nav class="f01-nav" aria-label="{{ __('ui.navigation') }}">
        <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif><x-f01-icon name="home" /><span>{{ __('ui.home') }}</span></a>
        <a href="{{ route('catalog.index') }}" @if(request()->routeIs('catalog.index')) aria-current="page" @endif><x-f01-icon name="products" /><span>{{ __('catalog.all_products') }}</span></a>
        @foreach($links as $link)
            <a href="{{ route('catalog.'.$link) }}" @if(request()->routeIs('catalog.'.$link)) aria-current="page" @endif><x-f01-icon :name="$link === 'gift_boxes' ? 'gift' : $link" /><span>{{ __('catalog.'.$link) }}</span></a>
        @endforeach
        <a href="{{ route('catalog.offers') }}" @if(request()->routeIs('catalog.offers', 'catalog.daily_offers')) aria-current="page" @endif><x-f01-icon name="offers" /><span>{{ __('catalog.offers') }}</span></a>
        @if(config('promotions.storefront_enabled', true))
            <a href="{{ route('promotional-offers.index') }}" @if(request()->routeIs('promotional-offers.*')) aria-current="page" @endif><x-f01-icon name="gift" /><span>{{ __('promotional_offers.storefront.nav_link') }}</span></a>
        @endif
    </nav>
    <p data-offline role="status" tabindex="-1" hidden>{{ __('storefront.offline') }}</p>
</header>
<div class="f01-overlays" data-f01-overlays>
    <dialog id="f01-search" class="f01-panel f01-search" aria-label="{{ __('catalog.search') }}">
        <div class="f01-panel-title"><img loading="lazy" decoding="async" src="{{ $logo }}" class="f01-mobile f01-logo-image" alt="{{ config('app.name') }}"><h2>{{ __('catalog.search') }}</h2><x-f01-close /></div>
        <form action="{{ route('catalog.index') }}" method="get" data-f01-search data-suggestions="{{ route('search.suggestions') }}" data-autocomplete="{{ route('search.autocomplete') }}">
            <div class="f01-search-field"><x-f01-icon name="search" /><input name="q" type="search" maxlength="120" placeholder="{{ __('catalog.search') }}" aria-label="{{ __('catalog.search') }}"><button type="submit">{{ __('f01.view_all') }}</button></div>
            <div data-f01-suggestions class="f01-suggestions"></div>
            <div data-f01-results class="f01-results" aria-live="polite"></div>
        </form>
    </dialog>
    <dialog id="f01-menu" class="f01-panel f01-drawer f01-leading" aria-label="{{ __('ui.navigation') }}">
        <div class="f01-panel-title"><img loading="lazy" decoding="async" src="{{ $logo }}" class="f01-logo-image" alt="{{ config('app.name') }}"><x-f01-close /></div>
        <div class="f01-list f01-scroll">
            <a href="{{ route('home') }}">{{ __('ui.home') }}</a>
            <a href="{{ route('catalog.index') }}">{{ __('catalog.all_products') }}</a>
            @foreach($links as $link)
                <a href="{{ route('catalog.'.$link) }}">{{ __('catalog.'.$link) }}</a>
            @endforeach
            <a href="{{ route('catalog.offers') }}">{{ __('catalog.offers') }}</a>
            @if(config('promotions.storefront_enabled', true))
                <a href="{{ route('promotional-offers.index') }}">{{ __('promotional_offers.storefront.nav_link') }}</a>
            @endif
            <a href="{{ route('orders.track') }}">{{ __('phone.track_title') }}</a>
            @foreach(['account' => 'f01.account', 'wishlist' => 'order.wishlist', 'cart' => 'order.cart'] as $panel => $label)
                <button type="button" data-f01-open="{{ $panel }}" aria-controls="f01-{{ $panel }}" aria-expanded="false"><x-f01-icon :name="$panel" />{{ __($label) }}</button>
            @endforeach
            <details><summary>{{ __('ui.language') }}</summary><x-f01-languages :seo="$seo" /></details>
            <details><summary>{{ __('storefront.country') }}</summary><x-f01-country /></details>
            <button type="button" data-f01-theme aria-pressed="false"><x-f01-icon name="theme" />{{ __('f01.theme') }}</button>
            <button type="button" data-reduce-motion-toggle aria-pressed="false" data-on-label="{{ __('f19.motion.on') }}" data-off-label="{{ __('f19.motion.off') }}">{{ __('f19.motion.toggle') }}</button>
            @if($seo)<button type="button" data-install-pwa hidden>{{ __('storefront.install') }}</button><details><summary>{{ __('storefront.install_help') }}</summary><p>{{ __('storefront.install_instructions') }}</p></details>@endif
        </div>
    </dialog>
    <dialog id="f01-language" class="f01-panel f01-dropdown" aria-label="{{ __('ui.language') }}"><x-f01-languages :seo="$seo" /></dialog>
    <dialog id="f01-country" class="f01-panel f01-dropdown" aria-label="{{ __('storefront.country') }}"><x-f01-country /></dialog>
    <dialog id="f01-account" class="f01-panel f01-dropdown f01-sheet" aria-label="{{ __('f01.account') }}">
        <div class="f01-panel-title"><h2>{{ auth()->check() ? __('f01.account') : __('f01.welcome') }}</h2><x-f01-close /></div>
        @if(app(\App\Support\PricingAudience::class)->resolve(auth()->user()) === 'wholesale')
            <span class="f01-approved">{{ __('f01.approved') }}</span>
            <a href="{{ route('catalog.index') }}">{{ __('f01.wholesale') }}</a>
        @endif
        <div class="f01-list f01-scroll"><x-f01-account />
            <a href="{{ route('orders.track') }}">{{ __('phone.track_title') }}</a>
            @guest<a href="{{ route('merchant.register') }}">{{ __('accounts.register') }}</a>@endguest
            <button type="button" data-reduce-motion-toggle aria-pressed="false" data-on-label="{{ __('f19.motion.on') }}" data-off-label="{{ __('f19.motion.off') }}">{{ __('f19.motion.toggle') }}</button>
            @auth<a href="{{ route('wishlist.index') }}">{{ __('order.wishlist') }}</a>@endauth
            @if($seo)<button type="button" data-install-pwa hidden>{{ __('storefront.install') }}</button><details><summary>{{ __('storefront.install_help') }}</summary><p>{{ __('storefront.install_instructions') }}</p></details>@endif
        </div>
    </dialog>
    @foreach(['cart', 'wishlist'] as $panel)
        <dialog id="f01-{{ $panel }}" class="f01-panel f01-drawer f01-sheet" aria-label="{{ __('order.'.$panel) }}">
            <div class="f01-panel-title"><h2>{{ __('order.'.$panel) }} @if($panel === 'cart')<span data-f01-count hidden></span>@endif</h2><x-f01-close /></div>
            <div class="f01-scroll" data-f01-items aria-live="polite"></div>
            <div class="f01-panel-footer">
                @if($panel === 'cart')
                    <div class="f01-subtotal"><strong>{{ __('f01.subtotal') }}</strong><bdi data-f01-total>—</bdi></div>
                    <p>{{ __('f01.shipping_later') }}</p>
                    <a class="f01-action" href="{{ route('checkout.index') }}">{{ __('order.proceed_checkout') }}</a>
                @endif
                <a class="f01-action-secondary" href="{{ route($panel.'.index') }}">{{ __('f01.view_all') }} — {{ __('order.'.$panel) }}</a>
            </div>
        </dialog>
    @endforeach
</div>

