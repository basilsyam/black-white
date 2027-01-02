<x-admin-layout>
    <h2>{{ __('catalog.categories') }}</h2>
    <p><a href="{{ route('admin.categories.create') }}">{{ __('catalog.create') }}</a></p>

    <form method="get" action="{{ route('admin.categories.index') }}">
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
                <th>{{ __('catalog.parent_category') }}</th>
                <th>{{ __('catalog.sort_order') }}</th>
                <th>{{ __('catalog.is_visible') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($categories as $category)
                <tr>
                    <td>{{ $category->internal_code }}</td>
                    <td>{{ $category->name_ar }}</td>
                    <td>{{ $category->name_en }}</td>
                    <td><bdi dir="auto">{{ $category->name_he }}</bdi></td>
                    <td>{{ $category->parent?->localized('name') ?? '—' }}</td>
                    <td>{{ $category->sort_order }}</td>
                    <td>{{ $category->is_visible ? '✓' : '—' }}</td>
                    <td>
                        @if ($category->trashed())
                            @can('catalog.archive_restore')
                                <form method="post" action="{{ route('admin.categories.restore', $category->id) }}">
                                    @csrf
                                    <button type="submit">{{ __('catalog.restore') }}</button>
                                </form>
                                <form method="post" action="{{ route('admin.categories.destroy', $category->id) }}" onsubmit="return confirm('{{ __('catalog.confirm_delete') }}')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">{{ __('catalog.delete') }}</button>
                                </form>
                            @endcan
                        @else
                            <a href="{{ route('admin.categories.edit', $category) }}">{{ __('catalog.edit') }}</a>
                            @can('catalog.archive_restore')
                                <form method="post" action="{{ route('admin.categories.archive', $category) }}" onsubmit="return confirm('{{ __('catalog.confirm_archive') }}')">
                                    @csrf
                                    <button type="submit">{{ __('catalog.archive') }}</button>
                                </form>
                                <form method="post" action="{{ route('admin.categories.destroy', $category->id) }}" onsubmit="return confirm('{{ __('catalog.confirm_delete') }}')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">{{ __('catalog.delete') }}</button>
                                </form>
                            @endcan
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $categories->links() }}
</x-admin-layout>
