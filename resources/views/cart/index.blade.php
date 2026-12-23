<x-layout :title="__('order.cart')">
    <section data-cart-page
        data-quote-url="{{ route('cart.quote') }}"
        data-csrf="{{ csrf_token() }}"
        data-checkout-url="{{ route('checkout.index') }}"
        data-error-text="{{ __('ui.common.error') }}"
        data-remove-text="{{ __('ui.common.remove') }}"
        data-min-title="{{ __('f18.minimum.title') }}"
        data-min-current="{{ __('f18.minimum.current') }}"
        data-min-threshold="{{ __('f18.minimum.threshold') }}"
        data-min-remaining="{{ __('f18.minimum.remaining') }}"
        data-min-reached="{{ __('f18.minimum.reached') }}"
        data-min-basis="{{ __('f18.minimum.basis_note') }}"
        data-min-continue="{{ __('f18.minimum.continue_shopping') }}"
        data-catalog-url="{{ route('catalog.index') }}"
        data-wholesale-unavailable="{{ __('f18.wholesale_unavailable') }}"
    >
        <h1>{{ __('order.cart') }}</h1>
        <div data-cart-empty hidden>{{ __('order.cart_empty') }}</div>
        <div data-cart-items></div>
        <div class="f18-min-box" data-cart-wholesale-min hidden aria-live="polite"></div>
        <label>
            {{ __('order.coupon_code') }}
            <input name="coupon" data-cart-coupon>
        </label>
        <button type="button" data-cart-add-coupon>{{ __('order.apply_coupon') }}</button>
        <div data-cart-coupons></div>
        <label>
            {{ __('order.delivery_region') }}
            <select data-cart-region>
                @foreach ($regions as $region)
                    <option value="{{ $region->identifier }}">{{ $region->localized('name') }} — {{ \App\Support\Money::fromAgorot($region->delivery_fee_agorot) }} ILS</option>
                @endforeach
            </select>
        </label>
        <div data-cart-summary aria-live="polite"></div>
        <button type="button" data-cart-clear>{{ __('order.clear_cart') }}</button>
        <a href="{{ route('checkout.index') }}" data-cart-checkout>{{ __('order.proceed_checkout') }}</a>
    </section>
</x-layout>
