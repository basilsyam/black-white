@php($storeLinks = app(\App\Support\StorefrontLinks::class))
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
            @if(config('promotions.storefront_enabled', true))
                <a href="{{ route('promotional-offers.index') }}">{{ __('promotional_offers.storefront.nav_link') }}</a>
            @endif
        </nav>
        <nav aria-label="{{ __('footer.help') }}">
            <h2>{{ __('footer.help') }}</h2>
            <a href="{{ route('cart.index') }}">{{ __('order.cart') }}</a>
            <a href="{{ route('wishlist.index') }}">{{ __('order.wishlist') }}</a>
            <a href="{{ route('orders.track') }}">{{ __('phone.track_title') }}</a>
            <a href="{{ route('info.contact') }}">{{ __('info.contact.title') }}</a>
            <a href="{{ route('info.returns') }}">{{ __('info.returns.title') }}</a>
            @guest
                <a href="{{ route('login') }}">{{ __('f15.nav.login') }}</a>
                <a href="{{ route('register') }}">{{ __('f15.nav.register') }}</a>
            @else
                <a href="{{ route(in_array(auth()->user()->account_type, ['customer', 'merchant'], true) ? 'account.overview' : 'profile') }}">{{ __('f15.nav.account') }}</a>
            @endguest
        </nav>
        <nav aria-label="{{ __('info.company') }}">
            <h2>{{ __('info.company') }}</h2>
            <a href="{{ route('info.about') }}">{{ __('info.about.title') }}</a>
            <a href="{{ route('info.privacy') }}">{{ __('info.privacy.title') }}</a>
            <a href="{{ route('info.terms') }}">{{ __('info.terms.title') }}</a>
            <a href="{{ route('merchant.apply') }}">{{ __('f17.entry_cta') }}</a>
        </nav>
        <nav aria-label="{{ __('info.contact.title') }}">
            <h2>{{ __('info.contact.title') }}</h2>
            @if ($storeLinks->get('whatsapp'))<a href="https://wa.me/{{ ltrim($storeLinks->get('whatsapp'), '+') }}" rel="noopener noreferrer" target="_blank"><x-f01-icon name="whatsapp" /><span>{{ __('footer.whatsapp') }}</span></a>@endif
            @if ($storeLinks->get('instagram'))<a href="{{ $storeLinks->get('instagram') }}" rel="noopener noreferrer" target="_blank"><x-f01-icon name="instagram" /><span>{{ __('footer.instagram') }}</span></a>@endif
            @if ($storeLinks->get('facebook'))<a href="{{ $storeLinks->get('facebook') }}" rel="noopener noreferrer" target="_blank"><x-f01-icon name="facebook" /><span>{{ __('footer.facebook') }}</span></a>@endif
        </nav>
    </div>
    <div class="store-footer-bottom">
        <span>© {{ date('Y') }} <bdi>{{ 'Black & White' }}</bdi></span>
        <span>{{ __('footer.rights') }}</span>
    </div>
</footer>
