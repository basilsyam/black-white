@php
    $promoCartStrings = [
        'gift_badge' => __('promotional_offers.cart.gift_badge'),
        'free_price' => __('promotional_offers.cart.free_price'),
        'linked_to_offer' => __('promotional_offers.cart.linked_to_offer', ['offer' => '__OFFER__']),
        'qualifying_segment' => __('promotional_offers.cart.qualifying_segment', ['offer' => '__OFFER__']),
        'regular_segment' => __('promotional_offers.cart.regular_segment'),
        'saved_badge' => __('promotional_offers.cart.saved_badge', ['amount' => '__AMOUNT__']),
        'applied_offers_heading' => __('promotional_offers.cart.applied_offers_heading'),
        'choose_gift_heading' => __('promotional_offers.cart.choose_gift_heading'),
        'choose_gift_button' => __('promotional_offers.cart.choose_gift_button'),
        'competing_offers_heading' => __('promotional_offers.cart.competing_offers_heading'),
        'select_this_offer' => __('promotional_offers.cart.select_this_offer'),
        'continue_without_offer' => __('promotional_offers.cart.continue_without_offer'),
        'restore_declined_offers' => __('promotional_offers.cart.restore_declined_offers'),
        'coupon_accepted' => __('promotional_offers.cart.coupon_accepted', ['code' => '__CODE__', 'amount' => '__AMOUNT__']),
        'coupon_reasons' => __('promotional_offers.cart.coupon_reasons'),
        'subtotal_label' => __('phone.subtotal'),
        'discount_label' => __('phone.discount'),
        'delivery_label' => __('phone.delivery'),
        'total_label' => __('order.total'),
    ];
@endphp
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
        data-promo-strings="{{ json_encode($promoCartStrings, JSON_THROW_ON_ERROR) }}"
    >
        <h1>{{ __('order.cart') }}</h1>
        <div data-cart-empty hidden>{{ __('order.cart_empty') }}</div>
        <div data-cart-items class="po-cart-items"></div>
        <div data-cart-gifts class="po-cart-gifts"></div>
        <div data-cart-promo-controls class="po-cart-controls" aria-live="polite"></div>
        <div class="f18-min-box" data-cart-wholesale-min hidden aria-live="polite"></div>
        <label>
            {{ __('order.coupon_code') }}
            <input name="coupon" data-cart-coupon>
        </label>
        <button type="button" data-cart-add-coupon>{{ __('order.apply_coupon') }}</button>
        <div data-cart-coupons></div>
        <div data-cart-coupon-feedback aria-live="polite"></div>
        <label>
            {{ __('order.delivery_region') }}
            <select data-cart-region>
                @foreach ($regions as $region)
                    <option value="{{ $region->identifier }}">{{ $region->localized('name') }} — {{ \App\Support\Money::fromAgorot($region->delivery_fee_agorot) }} ₪</option>
                @endforeach
            </select>
        </label>
        <div data-cart-summary class="po-cart-summary" aria-live="polite"></div>
        <button type="button" data-cart-clear>{{ __('order.clear_cart') }}</button>
        <a href="{{ route('checkout.index') }}" data-cart-checkout>{{ __('order.proceed_checkout') }}</a>
    </section>
</x-layout>
