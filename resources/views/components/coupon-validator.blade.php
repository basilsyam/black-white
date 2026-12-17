@props(['endpoint' => route('coupons.validate'), 'lines' => [], 'deliveryFeeAgorot' => 0, 'deliveryRegion' => null])
<form data-coupon-validator data-endpoint="{{ $endpoint }}" data-lines="{{ json_encode($lines, JSON_HEX_APOS | JSON_HEX_QUOT) }}">
    @csrf
    <label>{{ __('coupon.enter_code') }} <input name="code" autocomplete="off"></label>
    <input type="hidden" name="delivery_fee_agorot" value="{{ $deliveryFeeAgorot }}">
    <input type="hidden" name="delivery_region" value="{{ $deliveryRegion }}">
    <button type="submit">{{ __('coupon.apply') }}</button>
    <div data-coupon-results aria-live="polite"></div>
</form>
