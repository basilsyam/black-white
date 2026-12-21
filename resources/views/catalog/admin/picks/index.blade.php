<x-admin-layout>
    <div class="f08-admin-picks" data-picks-admin data-version="{{ $config->version }}" data-index-url="{{ route('admin.picks.index') }}" data-picker-url="{{ route('admin.picks.picker') }}" data-reorder-url="{{ route('admin.picks.reorder') }}" data-bulk-url="{{ route('admin.picks.bulk_destroy') }}" data-error="{{ __('ui.common.error') }}">
        <header class="admin-section-head">
            <h2>{{ __('f08.picks.title') }}</h2>
            <button type="button" data-open-picker>{{ __('f08.picks.add_products') }}</button>
        </header>

        <div data-picks-status role="status" aria-live="polite" hidden></div>

        <form method="get" action="{{ route('admin.picks.index') }}" data-picks-filter-form>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('catalog.search') }}" aria-label="{{ __('catalog.search') }}">
            <select name="type" aria-label="{{ __('catalog.product_type') }}">
                <option value="">{{ __('catalog.product_type') }}</option>
                @foreach(\App\Models\Product::TYPES as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ __("catalog.types.{$type}") }}</option>
                @endforeach
            </select>
            <select name="status" aria-label="{{ __('f08.picks.eligibility') }}">
                <option value="">{{ __('f08.picks.eligibility') }}</option>
                <option value="eligible" @selected(($filters['status'] ?? '') === 'eligible')>{{ __('f08.picks.eligible') }}</option>
                <option value="hidden" @selected(($filters['status'] ?? '') === 'hidden')>{{ __('f08.picks.hidden_reason') }}</option>
            </select>
            <button type="submit">{{ __('catalog.filter') }}</button>
            <a href="{{ route('admin.picks.index') }}" data-picks-clear>{{ __('ui.common.reset') }}</a>
        </form>

        <div data-picks-list-container>
            @include('catalog.admin.picks._list')
        </div>

        <dialog class="admin-dialog" data-picks-picker-dialog aria-label="{{ __('f08.picks.add_products') }}">
            <header>
                <h3>{{ __('f08.picks.add_products') }}</h3>
                <button type="button" data-close-picker aria-label="{{ __('f01.close') }}">×</button>
            </header>
            <form method="get" action="{{ route('admin.picks.picker') }}" data-picker-search-form>
                <input type="search" name="q" placeholder="{{ __('catalog.search') }}" aria-label="{{ __('catalog.search') }}">
                <select name="type" aria-label="{{ __('catalog.product_type') }}">
                    <option value="">{{ __('catalog.product_type') }}</option>
                    @foreach(\App\Models\Product::TYPES as $type)
                        <option value="{{ $type }}">{{ __("catalog.types.{$type}") }}</option>
                    @endforeach
                </select>
                <button type="submit">{{ __('catalog.filter') }}</button>
            </form>
            <div data-picker-results aria-live="polite"></div>
        </dialog>
    </div>
</x-admin-layout>
