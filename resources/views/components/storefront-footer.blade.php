<footer class="store-footer">
    <div class="store-footer-inner">
        <div class="store-footer-brand">
            <a href="{{ route('home') }}" aria-label="Black &amp; White">
                <img src="{{ Vite::asset('resources/images/bw-logo.webp') }}" alt="Black &amp; White" width="145" height="90" loading="lazy">
            </a>
            <p>{{ __('footer.intro') }}</p>
        </div>
        <nav aria-label="{{ __('footer.shop') }}">
            <h2>{{ __('footer.shop') }}</h2>
            <a href="{{ route('catalog.perfumes') }}">{{ __('catalog.perfumes') }}</a>
            <a href="{{ route('catalog.bakhoor') }}">{{ __('catalog.bakhoor') }}</a>
            <a href="{{ route('catalog.gift_boxes') }}">{{ __('catalog.gift_boxes') }}</a>
            <a href="{{ route('catalog.offers') }}">{{ __('catalog.offers') }}</a>
        </nav>
        <nav aria-label="{{ __('footer.help') }}">
            <h2>{{ __('footer.help') }}</h2>
            <a href="{{ route('cart.index') }}">{{ __('order.cart') }}</a>
            <a href="{{ route('wishlist.index') }}">{{ __('order.wishlist') }}</a>
            @guest
                <a href="{{ route('login') }}">{{ __('accounts.login') }}</a>
                <a href="{{ route('merchant.register') }}">{{ __('accounts.register') }}</a>
            @else
                <a href="{{ route('profile') }}">{{ __('accounts.profile') }}</a>
            @endguest
        </nav>
        <div class="store-footer-place">
            <h2>{{ __('footer.location') }}</h2>
            <p>{{ __('storefront.palestine') }}</p>
            <p>{{ __('footer.online') }}</p>
        </div>
    </div>
    <div class="store-footer-bottom">
        <span>© {{ date('Y') }} <bdi>{{ 'Black & White' }}</bdi></span>
        <span>{{ __('footer.rights') }}</span>
    </div>
</footer>
