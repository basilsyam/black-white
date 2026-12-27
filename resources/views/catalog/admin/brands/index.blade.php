<x-admin-layout>
    <h2>{{ __('catalog.brands') }}</h2>
    <p><a href="{{ route('admin.brands.create') }}">{{ __('catalog.create') }}</a></p>

    <form method="get" action="{{ route('admin.brands.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}">
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>{{ __('catalog.internal_code') }}</th>
                <th>{{ __('catalog.name_ar') }}</th>
                <th>{{ __('catalog.name_en') }}</th>
                <th>{{ __('catalog.name_he') }}</th>
                <th>{{ __('catalog.sort_order') }}</th>
                <th>{{ __('catalog.is_visible') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($brands as $brand)
                <tr>
                    <td>{{ $brand->internal_code }}</td>
                    <td>{{ $brand->name_ar }}</td>
                    <td>{{ $brand->name_en }}</td>
                    <td><bdi dir="auto">{{ $brand->name_he }}</bdi></td>
                    <td>{{ $brand->sort_order }}</td>
                    <td>{{ $brand->is_visible ? '✓' : '—' }}</td>
                    <td>
                        @if ($brand->trashed())
                            @can('catalog.archive_restore')
                                <form method="post" action="{{ route('admin.brands.restore', $brand->id) }}">
                                    @csrf
                                    <button type="submit">{{ __('catalog.restore') }}</button>
                                </form>
                            @endcan
                        @else
                            <a href="{{ route('admin.brands.edit', $brand) }}">{{ __('catalog.edit') }}</a>
                            @can('catalog.archive_restore')
                                <form method="post" action="{{ route('admin.brands.archive', $brand) }}" onsubmit="return confirm('{{ __('catalog.confirm_archive') }}')">
                                    @csrf
                                    <button type="submit">{{ __('catalog.archive') }}</button>
                                </form>
                            @endcan
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $brands->links() }}
</x-admin-layout>
