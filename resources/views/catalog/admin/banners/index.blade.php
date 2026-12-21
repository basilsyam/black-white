<x-admin-layout>
    <h2>{{ __('media.banners') }}</h2>
    <p><a href="{{ route('admin.banners.create') }}">{{ __('catalog.create') }}</a></p>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.id') }}</th>
                <th>{{ __('catalog.name_ar') }}</th>
                <th>{{ __('catalog.sort_order') }}</th>
                <th>{{ __('catalog.is_active') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($banners as $banner)
                <tr>
                    <td>{{ $banner->id }}</td>
                    <td>{{ $banner->localized('title') ?? '—' }}</td>
                    <td>{{ $banner->sort_order }}</td>
                    <td>{{ $banner->is_active ? '✓' : '—' }}</td>
                    <td>
                        @if ($banner->trashed())
                            <form method="post" action="{{ route('admin.banners.restore', $banner->id) }}">
                                @csrf
                                <button type="submit">{{ __('catalog.restore') }}</button>
                            </form>
                        @else
                            <a href="{{ route('admin.banners.edit', $banner) }}">{{ __('catalog.edit') }}</a>
                            <form method="post" action="{{ route('admin.banners.toggle', $banner) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit">{{ $banner->is_active ? 'Disable' : 'Enable' }}</button>
                            </form>
                            <form method="post" action="{{ route('admin.banners.archive', $banner) }}">
                                @csrf
                                <button type="submit">{{ __('catalog.archive') }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $banners->links() }}
</x-admin-layout>
