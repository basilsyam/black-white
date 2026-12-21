<x-admin-layout>
    <div class="f08-admin-price" data-price-admin data-version="{{ $config->version }}" data-reorder-url="{{ route('admin.price-filters.reorder') }}" data-error="{{ __('ui.common.error') }}">
        <h2>{{ __('f08.price.admin_title') }}</h2>
        <div data-price-status role="status" aria-live="polite" hidden></div>

        <form method="post" action="{{ route('admin.price-filters.section') }}" data-price-section-form>
            @csrf
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $config->version }}">
            <label>
                <input type="checkbox" name="is_enabled" value="1" @checked($config->is_enabled)>
                {{ __('f08.price.section_enabled') }}
            </label>
            <button type="submit">{{ __('catalog.save') }}</button>
        </form>

        <section aria-label="{{ __('f08.price.preview_title') }}">
            <h3>{{ __('f08.price.preview_title') }}</h3>
            <div class="f10-filters" style="--f10-count: {{ max(1, $filters->where('is_active', true)->count()) }}">
                @foreach($filters->where('is_active', true) as $active)
                    <div class="f10-filter-btn" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $active->displayLabel() }}</div>
                @endforeach
            </div>
        </section>

        @if($filters->count() < \App\Services\HomePriceFilterService::MAX_FILTERS)
            <form method="post" action="{{ route('admin.price-filters.store') }}" data-price-add-form>
                @csrf
                <input type="hidden" name="version" value="{{ $config->version }}">
                <fieldset>
                    <legend>{{ __('f08.price.add_filter') }}</legend>
                    <label>{{ __('f08.price.threshold_ils') }} <input name="threshold" type="number" step="0.01" min="0.01" required></label>
                    <label>{{ __('f08.price.label_ar') }} <input name="label_ar" maxlength="100"></label>
                    <label>{{ __('f08.price.label_en') }} <input name="label_en" maxlength="100"></label>
                    <label>{{ __('f08.price.label_he') }} <input name="label_he" maxlength="100"></label>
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
                    <th>{{ __('f08.price.label_ar') }}</th>
                    <th>{{ __('f08.price.label_en') }}</th>
                    <th>{{ __('f08.price.label_he') }}</th>
                    <th>{{ __('f08.price.active') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody data-price-tbody>
                @foreach($filters as $filter)
                    <tr data-price-row data-id="{{ $filter->id }}">
                        <td>{{ $filter->sort_order }}</td>
                        <td colspan="5">
                            <form method="post" action="{{ route('admin.price-filters.update', $filter) }}" data-price-update-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="version" value="{{ $config->version }}">
                                <input name="threshold" type="number" step="0.01" min="0.01" value="{{ number_format($filter->threshold_agorot / 100, $filter->threshold_agorot % 100 === 0 ? 0 : 2, '.', '') }}" required aria-label="{{ __('f08.price.threshold_ils') }}">
                                <input name="label_ar" value="{{ $filter->label_ar }}" placeholder="{{ __('f08.price.label_ar') }}" aria-label="{{ __('f08.price.label_ar') }}">
                                <input name="label_en" value="{{ $filter->label_en }}" placeholder="{{ __('f08.price.label_en') }}" aria-label="{{ __('f08.price.label_en') }}">
                                <input name="label_he" value="{{ $filter->label_he }}" placeholder="{{ __('f08.price.label_he') }}" aria-label="{{ __('f08.price.label_he') }}">
                                <label><input type="checkbox" name="is_active" value="1" @checked($filter->is_active)> {{ __('f08.price.active') }}</label>
                                <button type="submit">{{ __('catalog.save') }}</button>
                            </form>
                        </td>
                        <td>
                            <button type="button" data-price-move="up" aria-label="{{ __('f08.picks.move_up') }}">↑</button>
                            <button type="button" data-price-move="down" aria-label="{{ __('f08.picks.move_down') }}">↓</button>
                            <form method="post" action="{{ route('admin.price-filters.destroy', $filter) }}" style="display:inline" data-price-delete-form data-confirm="{{ __('f08.price.confirm_delete') }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="version" value="{{ $config->version }}">
                                <button type="submit">{{ __('ui.common.remove') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-admin-layout>
