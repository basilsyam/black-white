<x-admin-layout :title="($brand ? __('catalog.edit') : __('catalog.create')).' — '.__('catalog.brands')">
    <h2>{{ $brand ? __('catalog.edit') : __('catalog.create') }} — {{ __('catalog.brands') }}</h2>
    <p><a href="{{ route('admin.brands.index') }}">{{ __('catalog.brands') }}</a></p>
    <p data-brand-save-status role="status" aria-live="polite" tabindex="-1" hidden></p>
    <form class="admin-catalog-form" method="post" action="{{ $brand ? route('admin.brands.update', $brand) : route('admin.brands.store') }}" data-catalog-prefix="BR" data-brand-ajax data-brand-create="{{ $brand ? '0' : '1' }}" data-success-text="{{ __('catalog.saved') }}" data-error-text="{{ __('ui.common.error') }}" data-network-text="{{ __('ui.common.network_error') }}">
        @csrf
        @if ($brand) @method('PATCH') @endif

        @include('catalog.admin._localized_fields', ['record' => $brand])

        <div class="admin-catalog-footer">
            <label class="admin-visibility-toggle">
                <input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $brand?->is_visible ?? true))>
                <span>{{ __('catalog.is_visible') }}</span>
            </label>

            <button type="submit">{{ __('catalog.save') }}</button>
        </div>
    </form>
</x-admin-layout>
