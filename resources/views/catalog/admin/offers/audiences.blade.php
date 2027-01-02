@foreach(['retail','wholesale'] as $aud)
    @php
        $withDirectVal = old($aud.'_with_direct_discount', ($offer && $offer->exists) ? ($offer->{$aud.'_with_direct_discount'} ? '1' : '0') : '0');
        $curMethod = old($aud.'_method', $offer?->{$aud.'_method'} ?? 'percentage');
    @endphp
    <fieldset class="cu04-card" data-offer-audience="{{ $aud }}" style="margin:0;">
        <legend style="font-weight:700; padding:0 .35rem;">{{ __('pricing.'.$aud.'_offer') }}</legend>
        <input type="hidden" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_enabled{{ $fieldSuffix ?? '' }}" value="0">
        <label class="cu04-check" style="margin-bottom:.75rem;">
            <input type="checkbox" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_enabled{{ $fieldSuffix ?? '' }}" value="1" @checked(old($aud.'_enabled', $offer?->{$aud.'_enabled'})) data-audience-toggle>
            <span>{{ __('ui.common.enable') }}</span>
        </label>
        <div data-offer-audience-fields style="display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:.85rem;">
            <input type="hidden" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_active{{ $fieldSuffix ?? '' }}" value="1">
            <label>
                <span>{{ __('pricing.method') }}</span>
                <select name="{{ $fieldPrefix ?? '' }}{{ $aud }}_method{{ $fieldSuffix ?? '' }}" data-offer-method>
                    @foreach(\App\Models\Offer::METHODS as $method)
                        <option value="{{ $method }}" @selected($curMethod === $method)>{{ __('pricing.methods.'.$method) }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span style="white-space:nowrap;">
                    <span data-amount-label
                          data-pct-label="{{ __('f07.discount_pct_label') }}"
                          data-fixed-label="{{ __('f07.fixed_price_label') }}">{{ $curMethod === 'fixed_price' ? __('f07.fixed_price_label') : __('f07.discount_pct_label') }}</span> (<bdi dir="ltr" data-amount-unit>{{ $curMethod === 'fixed_price' ? '₪' : '%' }}</bdi>)
                </span>
                <input name="{{ $fieldPrefix ?? '' }}{{ $aud }}_amount{{ $fieldSuffix ?? '' }}" inputmode="decimal"
                    value="{{ old($aud.'_amount', $offer?->{$aud.'_value'} !== null ? \App\Support\Money::fromAgorot($offer->{$aud.'_value'}) : '') }}"
                    placeholder="{{ $curMethod === 'fixed_price' ? __('pricing.final_price_placeholder') : __('pricing.discount_pct_placeholder') }}"
                    data-pct-placeholder="{{ __('pricing.discount_pct_placeholder') }}"
                    data-fixed-placeholder="{{ __('pricing.final_price_placeholder') }}">
            </label>
            <label style="grid-column:1 / -1;">
                <span>{{ __('pricing.direct_discount_mode') }}</span>
                <select name="{{ $fieldPrefix ?? '' }}{{ $aud }}_with_direct_discount{{ $fieldSuffix ?? '' }}">
                    <option value="0" @selected((string) $withDirectVal === '0')>{{ __('pricing.without_direct_discount') }}</option>
                    <option value="1" @selected((string) $withDirectVal === '1')>{{ __('pricing.with_direct_discount') }}</option>
                </select>
            </label>
            @foreach(['starts_at','ends_at'] as $suffix)
                <label>
                    <span>{{ __('media.'.$suffix) }}</span>
                    <input type="datetime-local" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_{{ $suffix }}{{ $fieldSuffix ?? '' }}" value="{{ old($aud.'_'.$suffix, \App\Support\BusinessTime::toDateTimeLocalInput($offer?->{$aud.'_'.$suffix})) }}">
                </label>
            @endforeach
        </div>
    </fieldset>
@endforeach
