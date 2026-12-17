<x-admin-layout>
    <h2>{{ $offer ? __('catalog.edit') : __('catalog.create') }} — {{ __('pricing.offers') }}</h2>
    <form method="post" action="{{ $offer ? route('admin.offers.update', $offer) : route('admin.offers.store') }}">
        @csrf
        @if ($offer)
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $offer->version }}">
        @endif

        @foreach (['ar', 'en', 'he'] as $loc)
            <label>
                {{ __("catalog.name_{$loc}") }}
                <input name="name_{{ $loc }}" value="{{ old("name_{$loc}", $offer?->{"name_{$loc}"}) }}" required>
            </label>
        @endforeach

        <label>
            {{ __('pricing.collection_type') }}
            <select name="collection_type">
                @foreach (\App\Models\Offer::COLLECTION_TYPES as $col)
                    <option value="{{ $col }}" @selected(old('collection_type', $offer?->collection_type ?? 'offer') === $col)>{{ __("pricing.collections.{$col}") }}</option>
                @endforeach
            </select>
        </label>

        <label>
            {{ __('pricing.scope_type') }}
            <select name="scope_type">
                @foreach (\App\Models\Offer::SCOPE_TYPES as $scope)
                    <option value="{{ $scope }}" @selected(old('scope_type', $offer?->scope_type ?? 'all') === $scope)>{{ __("pricing.scopes.{$scope}") }}</option>
                @endforeach
            </select>
        </label>

        @foreach (['retail', 'wholesale'] as $aud)
            @php
                $rawVal = '';
                if ($offer && $offer->{"{$aud}_value"} !== null) {
                    $rawVal = \App\Support\Money::fromAgorot((int) $offer->{"{$aud}_value"});
                }
            @endphp
            <fieldset>
                <legend>{{ __("pricing.{$aud}_offer") }}</legend>
                <label>
                    <input type="checkbox" name="{{ $aud }}_enabled" value="1" @checked(old("{$aud}_enabled", $offer?->{"{$aud}_enabled"}))>
                    Enable
                </label>
                <label>
                    {{ __('pricing.method') }}
                    <select name="{{ $aud }}_method">
                        @foreach (\App\Models\Offer::METHODS as $method)
                            <option value="{{ $method }}" @selected(old("{$aud}_method", $offer?->{"{$aud}_method"}) === $method)>{{ __("pricing.methods.{$method}") }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    {{ __('pricing.amount') }}
                    <input name="{{ $aud }}_amount" value="{{ old("{$aud}_amount", $rawVal) }}">
                </label>
                <label>
                    <input type="checkbox" name="{{ $aud }}_active" value="1" @checked(old("{$aud}_active", $offer?->{"{$aud}_active"} ?? true))>
                    {{ __('catalog.is_active') }}
                </label>
                <label>
                    {{ __('media.starts_at') }}
                    <input type="datetime-local" name="{{ $aud }}_starts_at" value="{{ old("{$aud}_starts_at", $offer?->{"{$aud}_starts_at"}?->format('Y-m-d\TH:i')) }}">
                </label>
                <label>
                    {{ __('media.ends_at') }}
                    <input type="datetime-local" name="{{ $aud }}_ends_at" value="{{ old("{$aud}_ends_at", $offer?->{"{$aud}_ends_at"}?->format('Y-m-d\TH:i')) }}">
                </label>
            </fieldset>
        @endforeach

        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
