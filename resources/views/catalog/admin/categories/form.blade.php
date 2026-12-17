<x-admin-layout>
    <h2>{{ $category ? __('catalog.edit') : __('catalog.create') }} — {{ __('catalog.categories') }}</h2>
    <form method="post" action="{{ $category ? route('admin.categories.update', $category) : route('admin.categories.store') }}">
        @csrf
        @if ($category) @method('PATCH') @endif

        <label for="parent_id">{{ __('catalog.parent_category') }}</label>
        <select id="parent_id" name="parent_id">
            <option value="">—</option>
            @foreach ($parents as $parent)
                <option value="{{ $parent->id }}" @selected(old('parent_id', $category?->parent_id) == $parent->id)>
                    {{ $parent->localized('name') }}
                </option>
            @endforeach
        </select>

        @include('catalog.admin._localized_fields', ['record' => $category])

        <label>
            <input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $category?->is_visible ?? true))>
            {{ __('catalog.is_visible') }}
        </label>

        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
