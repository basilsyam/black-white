<x-admin-layout>
    <h2>{{ __('media.search_suggestions') }}</h2>

    <form method="post" action="{{ route('admin.suggestions.store') }}">
        @csrf
        <input name="term_ar" placeholder="{{ __('catalog.name_ar') }}" required>
        <input name="term_en" placeholder="{{ __('catalog.name_en') }}" required>
        <input name="term_he" placeholder="{{ __('catalog.name_he') }}" required>
        <select name="target_type">
            @foreach (\App\Models\SearchSuggestion::TARGET_TYPES as $type)
                <option value="{{ $type }}">{{ $type }}</option>
            @endforeach
        </select>
        <input type="number" name="target_id" placeholder="{{ __('ui.common.target_id') }}">
        <input type="number" name="sort_order" value="0">
        <input type="hidden" name="is_active" value="1">
        <button type="submit">{{ __('catalog.create') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>{{ __('catalog.name_ar') }}</th>
                <th>{{ __('catalog.name_en') }}</th>
                <th>{{ __('catalog.name_he') }}</th>
                <th>{{ __('ui.common.type') }}</th>
                <th>{{ __('catalog.is_active') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($suggestions as $suggestion)
                <tr>
                    <td>{{ $suggestion->term_ar }}</td>
                    <td>{{ $suggestion->term_en }}</td>
                    <td>{{ $suggestion->term_he }}</td>
                    <td>{{ $suggestion->target_type }} {{ $suggestion->target_id }}</td>
                    <td>{{ $suggestion->is_active ? '✓' : '—' }}</td>
                    <td>
                        <form method="post" action="{{ route('admin.suggestions.destroy', $suggestion) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit">{{ __('media.delete') }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $suggestions->links() }}
</x-admin-layout>
