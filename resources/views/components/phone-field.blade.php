@props(['value' => null, 'required' => true, 'label' => null, 'showExample' => false, 'stripCode' => false])
@php
    $regions = \App\Support\PhoneNumber::regions();
    $selected = old('phone_region', \App\Support\PhoneNumber::regionFor($value));
    if (! isset($regions[$selected])) {
        $selected = 'PS';
    }
    $displayValue = $stripCode
        ? \App\Support\PhoneNumber::nationalInput($value)
        : $value;
@endphp
<div class="phone-field" data-phone-field>
    <div class="phone-field__pair" dir="ltr">
        <label class="phone-field__col">
            <span class="phone-field__label" dir="auto">{{ __('phone.calling_code_label') }}</span>
            <select name="phone_region" data-phone-region dir="ltr" aria-label="{{ __('phone.calling_code_label') }}">
                @foreach ($regions as $region => $code)
                    @php $country = \Locale::getDisplayRegion('und-'.$region, app()->getLocale()) ?: $region; @endphp
                    <option value="{{ $region }}" data-code="{{ $code }}" @selected($selected === $region)>{{ $code }} · {{ $country }}</option>
                @endforeach
            </select>
        </label>
        <input type="hidden" name="country_calling_code" value="{{ $regions[$selected] }}" data-phone-code>
        <label class="phone-field__col">
            <span class="phone-field__label" dir="auto">{{ $label ?? __('phone.mobile_label') }}</span>
            <input name="phone" type="tel" inputmode="tel" autocomplete="tel-national" dir="ltr" value="{{ old('phone', $displayValue) }}" placeholder="599982722" @required($required) maxlength="32">
        </label>
    </div>
    @if ($showExample)
        <p class="phone-field__hint"><bdi dir="auto">{{ __('phone.example') }}</bdi></p>
    @endif
</div>
