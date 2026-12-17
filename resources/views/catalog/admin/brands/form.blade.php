<x-admin-layout>
    <h2>{{ $brand ? __('catalog.edit') : __('catalog.create') }} — {{ __('catalog.brands') }}</h2>
    <form method="post" action="{{ $brand ? route('admin.brands.update', $brand) : route('admin.brands.store') }}">
        @csrf
        @if ($brand) @method('PATCH') @endif

        @include('catalog.admin._localized_fields', ['record' => $brand])

        <label>
            <input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $brand?->is_visible ?? true))>
            {{ __('catalog.is_visible') }}
        </label>

        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
