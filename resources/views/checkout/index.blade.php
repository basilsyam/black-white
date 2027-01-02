<x-layout :title="__('order.checkout')">
    <section data-checkout
        data-quote-url="{{ route('cart.quote') }}"
        data-submit-url="{{ route('checkout.store') }}"
        data-csrf="{{ csrf_token() }}"
        data-error-text="{{ __('ui.common.error') }}"
        data-network-error-text="{{ __('ui.common.network_error') }}"
        data-uncertain-text="{{ __('f19.errors.uncertain_checkout') }}"
        data-subtotal-label="{{ __('phone.subtotal') }}"
        data-delivery-label="{{ __('phone.delivery') }}"
        data-discount-label="{{ __('phone.discount') }}"
        data-total-label="{{ __('order.total') }}"
        data-policy-changed-text="{{ __('c01.policy_changed') }}"
    >
        <h1>{{ __('order.checkout') }}</h1>
        <div class="checkout-layout">
        <details class="checkout-summary" open>
            <summary>{{ __('phone.order_summary') }} <strong data-summary-total></strong></summary>
            <div data-checkout-summary aria-live="polite"></div>
            <div style="margin-top:.75rem;padding-top:.75rem;border-top:1px solid var(--border, #e2ddd5);">
                <x-coupon-validator />
            </div>
        </details>
        <form method="post" action="{{ route('checkout.store') }}" data-checkout-form>
            @csrf
            <input type="hidden" name="cart" data-checkout-cart>
            <input type="hidden" name="quote_fingerprint" data-checkout-fingerprint>
            <input type="hidden" name="idempotency_key" data-checkout-idempotency>

            @if (! empty($savedAddresses) && $savedAddresses->isNotEmpty())
                <label>{{ __('f16.addresses.choose_saved') }}
                    <select data-checkout-saved-address>
                        @foreach ($savedAddresses as $saved)
                            <option value="{{ $saved->id }}"
                                data-name="{{ $saved->recipient_name }}"
                                data-phone="{{ $saved->phone }}"
                                data-region="{{ $saved->delivery_region_id }}"
                                data-governorate="{{ $saved->governorate }}"
                                data-street="{{ $saved->street }}"
                                data-building="{{ $saved->building_identifier }}"
                                data-additional="{{ $saved->additional_address ?? '' }}"
                                data-instructions="{{ $saved->delivery_instructions ?? '' }}"
                                @selected($defaultAddress?->id === $saved->id)>
                                {{ $saved->label ?: $saved->governorate }} — {{ $saved->street }}
                            </option>
                        @endforeach
                    </select>
                </label>
            @endif

            <label>{{ __('order.full_name') }} <input name="full_name" value="{{ old('full_name', $defaultAddress?->recipient_name ?? $customer?->name ?? $merchant?->name) }}" placeholder="{{ __('f07.placeholders.full_name') }}" required></label>
            <x-phone-field :value="$defaultAddress?->phone ?? $customer?->phone_canonical ?? $customer?->phone ?? $merchant?->phone" />
            <label>{{ __('order.delivery_region') }}
                <select name="delivery_region_id" data-checkout-region required>
                    @foreach ($regions as $region)
                        <option value="{{ $region->identifier }}" @selected(old('delivery_region_id', $defaultAddress?->delivery_region_id) === $region->identifier)>{{ $region->localized('name') }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('order.governorate') }} <input name="governorate" value="{{ old('governorate', $defaultAddress?->governorate) }}" placeholder="{{ __('f07.placeholders.governorate') }}" required></label>
            <label>{{ __('order.street') }} <input name="street" value="{{ old('street', $defaultAddress?->street) }}" placeholder="{{ __('f07.placeholders.street') }}" required></label>
            <label>{{ __('order.building_identifier') }} <input name="building_identifier" value="{{ old('building_identifier', $defaultAddress?->building_identifier) }}" placeholder="{{ __('f07.placeholders.building') }}" required></label>
            <label>{{ __('order.additional_address') }} <textarea name="additional_address" placeholder="{{ __('f07.placeholders.additional_address') }}">{{ old('additional_address', $defaultAddress?->additional_address) }}</textarea></label>
            <label>{{ __('order.delivery_instructions') }} <textarea name="delivery_instructions" placeholder="{{ __('f07.placeholders.delivery_instructions') }}">{{ old('delivery_instructions', $defaultAddress?->delivery_instructions) }}</textarea></label>
            <label>{{ __('order.customer_notes') }} <textarea name="customer_notes" placeholder="{{ __('f07.placeholders.customer_notes') }}">{{ old('customer_notes') }}</textarea></label>

            <fieldset>
                <legend>{{ __('phone.payment_method') }}</legend>
                @foreach (array_keys(array_filter(config('checkout.payment_methods', []))) as $method)
                    <label><input type="radio" name="payment_method" value="{{ $method }}" @checked(old('payment_method', 'cash_on_delivery') === $method) required> {{ __('phone.payment_methods.'.$method) }}</label>
                @endforeach
            </fieldset>

            <div data-quote-reconfirm hidden>
                <label><input type="checkbox" name="reconfirm" value="1"> {{ __('order.reconfirm_quote') }}</label>
            </div>
            <div class="c01-policy-ack">
                <input type="hidden" name="terms_version" value="{{ $policyVersions['terms'] }}">
                <input type="hidden" name="returns_version" value="{{ $policyVersions['returns'] }}">
                <input type="hidden" name="privacy_version" value="{{ $policyVersions['privacy'] }}">
                <label><input type="checkbox" name="policy_acknowledged" value="1" required @checked(old('policy_acknowledged'))> <span>{{ __('c01.ack_prefix') }} <a href="{{ route('info.terms') }}" target="_blank" rel="noopener noreferrer">{{ __('info.terms.title') }}</a> {{ __('c01.ack_join') }} <a href="{{ route('info.returns') }}" target="_blank" rel="noopener noreferrer">{{ __('info.returns.title') }}</a>، {{ __('c01.ack_privacy') }} <a href="{{ route('info.privacy') }}" target="_blank" rel="noopener noreferrer">{{ __('info.privacy.title') }}</a>.</span></label>
                <p id="policy-ack-help">{{ __('c01.ack_help') }}</p>
            </div>
            <button type="submit" data-checkout-submit>{{ __('order.submit_order') }}</button>
            <p data-checkout-error role="alert"></p>
        </form>
        </div>
    </section>
</x-layout>
