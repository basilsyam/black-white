    @foreach(['retail','wholesale'] as $aud)
        <fieldset><legend>{{ __('pricing.'.$aud.'_offer') }}</legend>
            <input type="hidden" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_enabled{{ $fieldSuffix ?? '' }}" value="0"><label><input type="checkbox" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_enabled{{ $fieldSuffix ?? '' }}" value="1" @checked(old($aud.'_enabled', $offer?->{$aud.'_enabled'}))>{{ __('ui.common.enable') }}</label>
            <input type="hidden" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_active{{ $fieldSuffix ?? '' }}" value="1">
            <label>{{ __('pricing.method') }}<select name="{{ $fieldPrefix ?? '' }}{{ $aud }}_method{{ $fieldSuffix ?? '' }}">@foreach(\App\Models\Offer::METHODS as $method)<option value="{{ $method }}" @selected(old($aud.'_method', $offer?->{$aud.'_method'}) === $method)>{{ __('pricing.methods.'.$method) }}</option>@endforeach</select></label>
            <label>{{ __('pricing.amount') }}<input name="{{ $fieldPrefix ?? '' }}{{ $aud }}_amount{{ $fieldSuffix ?? '' }}" inputmode="decimal" value="{{ old($aud.'_amount', $offer?->{$aud.'_value'} !== null ? \App\Support\Money::fromAgorot($offer->{$aud.'_value'}) : '') }}"></label>
            @foreach(['starts_at','ends_at'] as $suffix)<label>{{ __('media.'.$suffix) }}<input type="datetime-local" name="{{ $fieldPrefix ?? '' }}{{ $aud }}_{{ $suffix }}{{ $fieldSuffix ?? '' }}" value="{{ old($aud.'_'.$suffix, $offer?->{$aud.'_'.$suffix}?->timezone('Asia/Hebron')->format('Y-m-d\TH:i')) }}"></label>@endforeach
        </fieldset>
    @endforeach


