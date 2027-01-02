@props(['endpoint' => route('coupons.validate'), 'lines' => [], 'deliveryFeeAgorot' => 0, 'deliveryRegion' => null])
<form data-coupon-validator
    data-endpoint="{{ $endpoint }}"
    data-lines="{{ json_encode($lines, JSON_HEX_APOS | JSON_HEX_QUOT) }}"
    data-invalid-text="{{ __('coupon.invalid_coupon') }}"
    data-error-text="{{ __('ui.common.error') }}"
    data-reason-invalid-coupon="{{ __('coupon.invalid_coupon') }}"
    data-reason-expired-coupon="{{ __('coupon.expired_coupon') }}"
    data-reason-future-coupon="{{ __('coupon.future_coupon') }}"
    data-reason-inactive-coupon="{{ __('coupon.inactive_coupon') }}"
    data-reason-usage-limit-reached="{{ __('coupon.usage_limit_reached') }}"
    data-reason-phone-limit-reached="{{ __('coupon.phone_limit_reached') }}"
    data-reason-minimum-order-not-satisfied="{{ __('coupon.minimum_order_not_satisfied') }}"
    data-reason-ineligible-customer-type="{{ __('coupon.ineligible_customer_type') }}"
    data-reason-ineligible-products="{{ __('coupon.ineligible_products') }}"
    data-reason-ineligible-delivery-region="{{ __('coupon.ineligible_delivery_region') }}"
    data-reason-no-actual-discount="{{ __('coupon.no_actual_discount') }}"
    data-reason-blocked-by-promotional-offer="{{ __('coupon.blocked_by_promotional_offer') }}"
    data-reason-superseded-by-better-coupon="{{ __('coupon.superseded_by_better_coupon') }}"
    data-reason-phone-required="{{ __('coupon.phone_required') }}"
    data-accepted-text="{{ __('promotional_offers.cart.coupon_accepted', ['code' => '__CODE__', 'amount' => '__AMOUNT__']) }}"
>
    @csrf
    <label>{{ __('coupon.enter_code') }} <input name="code" autocomplete="off"></label>
    <input type="hidden" name="delivery_fee_agorot" value="{{ $deliveryFeeAgorot }}">
    <input type="hidden" name="delivery_region" value="{{ $deliveryRegion }}">
    <button type="submit">{{ __('coupon.apply') }}</button>
    <div data-coupon-results aria-live="polite"></div>
    <button type="button" data-coupon-remove hidden>{{ __('ui.common.remove') }}</button>
</form>
