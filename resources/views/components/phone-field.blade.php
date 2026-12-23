@props(['value' => null, 'required' => true, 'label' => null])
@php
    $regions = \App\Support\PhoneNumber::regions();
    $selected = old('phone_region', \App\Support\PhoneNumber::regionFor($value));
    if (! isset($regions[$selected])) $selected = 'PS';
@endphp
<div class="phone-field" data-phone-field>
    <label>{{ __('phone.country') }}
        <input type="search" data-phone-search autocomplete="off" placeholder="{{ __('phone.search') }}" aria-label="{{ __('phone.search') }}">
    </label>
    <select name="phone_region" data-phone-region aria-label="{{ __('phone.country') }}">
        @foreach ($regions as $region => $code)
            @php $country = \Locale::getDisplayRegion('und-'.$region, app()->getLocale()) ?: $region; @endphp
            <option value="{{ $region }}" data-code="{{ $code }}" @selected($selected === $region)>{{ $country }} · {{ $code }}</option>
        @endforeach
    </select>
    <input type="hidden" name="country_calling_code" value="{{ $regions[$selected] }}" data-phone-code>
    <label>{{ $label ?? __('order.phone') }}
        <input name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" value="{{ old('phone', $value) }}" @required($required) maxlength="32">
    </label>
</div>
