<x-layout :title="__('order.checkout')">
    <section data-checkout
        data-quote-url="{{ route('cart.quote') }}"
        data-submit-url="{{ route('checkout.store') }}"
        data-csrf="{{ csrf_token() }}"
        data-error-text="{{ __('ui.common.error') }}"
        data-network-error-text="{{ __('ui.common.network_error') }}"
    >
        <h1>{{ __('order.checkout') }}</h1>
        <div data-checkout-summary aria-live="polite"></div>
        <form method="post" action="{{ route('checkout.store') }}" data-checkout-form>
            @csrf
            <input type="hidden" name="cart" data-checkout-cart>
            <input type="hidden" name="quote_fingerprint" data-checkout-fingerprint>
            <input type="hidden" name="idempotency_key" data-checkout-idempotency>

            <label>{{ __('order.full_name') }} <input name="full_name" value="{{ old('full_name', $merchant?->name) }}" required></label>
            <label>{{ __('order.country_calling_code') }} <input name="country_calling_code" value="{{ old('country_calling_code', '+970') }}" required dir="ltr"></label>
            <label>{{ __('order.phone') }} <input name="phone" value="{{ old('phone', $merchant?->phone) }}" required dir="ltr"></label>
            <label>{{ __('order.delivery_region') }}
                <select name="delivery_region_id" data-checkout-region required>
                    @foreach ($regions as $region)
                        <option value="{{ $region->identifier }}" @selected(old('delivery_region_id') === $region->identifier)>{{ $region->localized('name') }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('order.governorate') }} <input name="governorate" value="{{ old('governorate') }}" required></label>
            <label>{{ __('order.street') }} <input name="street" value="{{ old('street') }}" required></label>
            <label>{{ __('order.building_identifier') }} <input name="building_identifier" value="{{ old('building_identifier') }}" required></label>
            <label>{{ __('order.additional_address') }} <textarea name="additional_address">{{ old('additional_address') }}</textarea></label>
            <label>{{ __('order.delivery_instructions') }} <textarea name="delivery_instructions">{{ old('delivery_instructions') }}</textarea></label>
            <label>{{ __('order.customer_notes') }} <textarea name="customer_notes">{{ old('customer_notes') }}</textarea></label>

            <div data-quote-reconfirm hidden>
                <label><input type="checkbox" name="reconfirm" value="1"> {{ __('order.reconfirm_quote') }}</label>
            </div>
            <button type="submit" data-checkout-submit>{{ __('order.submit_order') }}</button>
            <p data-checkout-error role="alert"></p>
        </form>
    </section>
</x-layout>
