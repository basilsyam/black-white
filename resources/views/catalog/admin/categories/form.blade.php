<x-admin-layout :title="($category ? __('catalog.edit') : __('catalog.create')).' — '.__('catalog.categories')">
    <h2>{{ $category ? __('catalog.edit') : __('catalog.create') }} — {{ __('catalog.categories') }}</h2>
    <p><a href="{{ route('admin.categories.index') }}">{{ __('catalog.categories') }}</a></p>
    <p data-category-save-status role="status" aria-live="polite" tabindex="-1" hidden></p>
    <form class="admin-catalog-form" method="post" action="{{ $category ? route('admin.categories.update', $category) : route('admin.categories.store') }}" data-catalog-prefix="CAT" data-category-ajax data-category-create="{{ $category ? '0' : '1' }}" data-success-text="{{ __('catalog.saved') }}" data-error-text="{{ __('ui.common.error') }}" data-network-text="{{ __('ui.common.network_error') }}">
        @csrf
        @if ($category) @method('PATCH') @endif

        <div class="admin-catalog-parent">
            <label for="parent_id">{{ __('catalog.parent_category') }} <small class="admin-optional">({{ __('catalog.ux.optional') }})</small></label>
            <select id="parent_id" name="parent_id">
                <option value="">—</option>
                @foreach ($parents as $parent)
                    <option value="{{ $parent->id }}" @selected(old('parent_id', $category?->parent_id) == $parent->id)>
                        {{ $parent->localized('name') }}
                    </option>
                @endforeach
            </select>
        </div>

        @include('catalog.admin._localized_fields', ['record' => $category])

        <div class="admin-catalog-footer">
            <label class="admin-visibility-toggle">
                <input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $category?->is_visible ?? true))>
                <span>{{ __('catalog.is_visible') }}</span>
            </label>

            <button type="submit">{{ __('catalog.save') }}</button>
        </div>
    </form>
</x-admin-layout>
