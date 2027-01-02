<x-admin-layout :title="__('pricing.offers')">
    <section class="cu04-page">
        <header style="display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem;">
            <h1 style="margin:0;">{{ __('pricing.offers') }}</h1>
            <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                <a href="{{ route('admin.offers.create') }}" class="cu04-btn-primary">{{ __('catalog.create') }}</a>
                @can('reports.view_audit')
                    <a href="{{ route('admin.offers.history') }}" class="cu04-btn-ghost">{{ __('pricing.offer_history') }}</a>
                @endcan
            </div>
        </header>

        <form data-offer-filter data-no-pending method="get" action="{{ route('admin.offers.index') }}" class="cu04-card" style="padding:.85rem; margin-bottom:1rem;">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:.65rem; align-items:end;">
                <label>
                    <span>{{ __('f07.search') }}</span>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}">
                </label>
                <label>
                    <span>{{ __('ui.common.status') }}</span>
                    <select name="status">
                        <option value="">{{ __('ui.common.all') }}</option>
                        <option value="active" @selected(request('status') === 'active')>{{ __('ui.common.active') }}</option>
                        <option value="stopped" @selected(request('status') === 'stopped')>{{ __('ui.common.stopped') }}</option>
                        <option value="draft" @selected(request('status') === 'draft')>{{ __('f07.draft') }}</option>
                        <option value="scheduled" @selected(request('status') === 'scheduled')>{{ __('f07.scheduled') }}</option>
                        <option value="expired" @selected(request('status') === 'expired')>{{ __('f07.expired') }}</option>
                    </select>
                </label>
                <label>
                    <span>{{ __('f07.placement') }}</span>
                    <select name="placement">
                        <option value="">{{ __('ui.common.all') }}</option>
                        @foreach(['offers_only','home_and_offers'] as $place)
                            <option value="{{ $place }}" @selected(request('placement') === $place)>{{ __('f07.'.$place) }}</option>
                        @endforeach
                    </select>
                </label>
                <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                    <button type="submit" class="cu04-btn-primary">{{ __('catalog.filter') }}</button>
                    @if(request()->hasAny(['q', 'status', 'placement']) && (request('q') || request('status') || request('placement')))
                        <a href="{{ route('admin.offers.index') }}" class="cu04-btn-ghost">{{ __('f07.reset_filters') }}</a>
                    @endif
                </div>
            </div>
        </form>

        <div data-offer-results class="cu04-card">
            @include('catalog.admin.offers.rows')
        </div>
    </section>
</x-admin-layout>
