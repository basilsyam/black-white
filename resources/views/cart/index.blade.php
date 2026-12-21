<x-layout :title="__('order.cart')">
    <section data-cart-page
        data-quote-url="{{ route('cart.quote') }}"
        data-csrf="{{ csrf_token() }}"
        data-checkout-url="{{ route('checkout.index') }}"
        data-error-text="{{ __('ui.common.error') }}"
        data-remove-text="{{ __('ui.common.remove') }}"
    >
        <h1>{{ __('order.cart') }}</h1>
        <div data-cart-empty hidden>{{ __('order.cart_empty') }}</div>
        <div data-cart-items></div>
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
