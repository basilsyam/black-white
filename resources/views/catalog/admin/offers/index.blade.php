<x-admin-layout>
    <h2>{{ __('pricing.offers') }}</h2>
    <p>
        <a href="{{ route('admin.offers.create') }}">{{ __('catalog.create') }}</a>
        @can('reports.view_audit')
            | <a href="{{ route('admin.offers.history') }}">{{ __('pricing.offer_history') }}</a>
        @endcan
    </p>

    <form data-offer-filter method="get" action="{{ route('admin.offers.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}">
        <select name="status">
            <option value=""> {{ __('ui.common.all') }}</option>
            <option value="active" @selected(request('status') === 'active')>{{ __('ui.common.active') }}</option>
            <option value="stopped" @selected(request('status') === 'stopped')>{{ __('ui.common.stopped') }}</option>
            <option value="draft" @selected(request('status') === 'draft')>{{ __('f07.draft') }}</option>
            <option value="scheduled" @selected(request('status') === 'scheduled')>{{ __('f07.scheduled') }}</option>
            <option value="expired" @selected(request('status') === 'expired')>{{ __('f07.expired') }}</option>
        </select>
        <select name="placement"><option value="">{{ __('f07.placement') }}</option>@foreach(['offers_only','home_and_offers'] as $place)<option value="{{ $place }}" @selected(request('placement') === $place)>{{ __('f07.'.$place) }}</option>@endforeach</select>
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <div data-offer-results>@include('catalog.admin.offers.rows')</div>
</x-admin-layout>
