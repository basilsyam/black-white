<x-admin-layout>
    <h2>{{ __('pricing.offers') }}</h2>
    <p>
        <a href="{{ route('admin.offers.create') }}">{{ __('catalog.create') }}</a>
        @can('reports.view_audit')
            | <a href="{{ route('admin.offers.history') }}">{{ __('pricing.offer_history') }}</a>
        @endcan
    </p>

    <form method="get" action="{{ route('admin.offers.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}">
        <select name="status">
            <option value="">All</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="stopped" @selected(request('status') === 'stopped')>Stopped</option>
        </select>
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>{{ __('catalog.name_ar') }}</th>
                <th>{{ __('pricing.collection_type') }}</th>
                <th>{{ __('pricing.scope_type') }}</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($offers as $offer)
                <tr>
                    <td>{{ $offer->id }}</td>
                    <td>{{ $offer->localized('name') }}</td>
                    <td>{{ __("pricing.collections.{$offer->collection_type}") }}</td>
                    <td>{{ __("pricing.scopes.{$offer->scope_type}") }}</td>
                    <td>{{ $offer->status }}</td>
                    <td>
                        <a href="{{ route('admin.offers.show', $offer) }}">{{ __('catalog.view') }}</a>
                        <a href="{{ route('admin.offers.edit', $offer) }}">{{ __('catalog.edit') }}</a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $offers->links() }}
</x-admin-layout>
