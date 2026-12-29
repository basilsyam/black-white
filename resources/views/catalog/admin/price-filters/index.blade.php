<x-admin-layout>
    <div class="f08-admin-price" data-price-admin data-index-url="{{ route('admin.price-filters.index') }}" data-version="{{ $config->version }}" data-reorder-url="{{ route('admin.price-filters.reorder') }}" data-error="{{ __('ui.common.error') }}">
        <h2>{{ __('f08.price.admin_title') }}</h2>
        <div data-price-status role="status" aria-live="polite" hidden></div>

        <form class="admin-order-summary" method="post" action="{{ route('admin.price-filters.section') }}" data-price-section-form>
            @csrf
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $config->version }}">
            <input type="hidden" name="hide_when_empty_present" value="1">
            <label>
                <input type="checkbox" name="is_enabled" value="1" @checked($config->is_enabled)>
                {{ __('f08.price.section_enabled') }}
            </label>
            <label>
                <input type="checkbox" name="hide_when_empty" value="1" @checked($hideWhenEmpty ?? false)>
                {{ __('f08.price.hide_when_empty') }}
            </label>
            <button type="submit">{{ __('catalog.save') }}</button>
        </form>

        <section class="admin-order-summary" aria-label="{{ __('f08.price.preview_title') }}">
            <h3>{{ __('f08.price.preview_title') }}</h3>
            <div data-price-preview>
                @include('catalog.admin.price-filters._preview', ['filters' => $filters])
            </div>
        </section>

        @if($filters->count() < \App\Services\HomePriceFilterService::MAX_FILTERS)
            <form method="post" action="{{ route('admin.price-filters.store') }}" data-price-add-form>
                @csrf
                <input type="hidden" name="version" value="{{ $config->version }}">
                <fieldset>
                    <legend>{{ __('f08.price.add_filter') }}</legend>
                    <label>{{ __('f08.price.threshold_ils') }} <input name="threshold" type="number" step="0.01" min="0.01" required></label>
                    <label><input type="checkbox" name="is_active" value="1" checked> {{ __('f08.price.active') }}</label>
                    <button type="submit">{{ __('f08.price.add_filter') }}</button>
                </fieldset>
            </form>
        @endif

        <table aria-label="{{ __('f08.price.title') }}">
            <thead>
                <tr>
                    <th>{{ __('f08.picks.order_col') }}</th>
                    <th>{{ __('f08.price.threshold_ils') }}</th>
                    <th>{{ __('f08.price.auto_label') }}</th>
                    <th>{{ __('f08.price.active') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody data-price-tbody>
                @include('catalog.admin.price-filters._rows', ['config' => $config, 'filters' => $filters])
            </tbody>
        </table>
    </div>
</x-admin-layout>
