<x-admin-layout>
    <div class="f08-admin-picks" data-picks-admin
        data-version="{{ $config->version }}"
        data-index-url="{{ route('admin.picks.index') }}"
        data-picker-url="{{ route('admin.picks.picker') }}"
        data-reorder-url="{{ route('admin.picks.reorder') }}"
        data-bulk-url="{{ route('admin.picks.bulk_destroy') }}"
        data-error="{{ __('ui.common.error') }}">
        <header class="cu04-header-bar">
            <h2>{{ __('f08.picks.title') }}</h2>
            <button type="button" class="promo-btn promo-btn-primary" data-open-picker>{{ __('f08.picks.add_products') }}</button>
        </header>

        <div class="cu04-card" style="margin-block-end:1rem;">
            <div style="display:flex; flex-wrap:wrap; gap:.65rem;">
                <span class="cu04-badge">{{ __('ui.common.total') }}: <b data-picks-stat="total">{{ $summary['total'] ?? $items->total() }}</b></span>
                <span class="cu04-badge cu04-badge--visible">{{ __('f08.picks.visible_count') }}: <b data-picks-stat="visible">{{ $summary['visible'] ?? 0 }}</b></span>
                <span class="cu04-badge cu04-badge--hidden">{{ __('f08.picks.hidden_count') }}: <b data-picks-stat="hidden">{{ $summary['hidden'] ?? 0 }}</b></span>
            </div>
        </div>

        <div data-picks-status role="status" aria-live="polite" class="bw-alert" hidden style="margin-block-end:.75rem;"></div>

        <form method="get" action="{{ route('admin.picks.index') }}" data-picks-filter-form style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin-block-end:1rem;">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('f08.picks.search_placeholder') }}" aria-label="{{ __('f08.picks.search_placeholder') }}">
            <select name="type" aria-label="{{ __('f08.picks.select_type') }}">
                <option value="">{{ __('f08.picks.select_type') }}</option>
                @foreach(\App\Models\Product::TYPES as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ __("catalog.types.{$type}") }}</option>
                @endforeach
            </select>
            <select name="status" aria-label="{{ __('f08.picks.eligibility') }}">
                <option value="">{{ __('f08.picks.eligibility') }}</option>
                <option value="eligible" @selected(($filters['status'] ?? '') === 'eligible')>{{ __('f08.picks.eligible') }}</option>
                <option value="hidden" @selected(($filters['status'] ?? '') === 'hidden')>{{ __('f08.picks.hidden_reason') }}</option>
            </select>
            <button type="submit" class="promo-btn">{{ __('catalog.filter') }}</button>
            <a href="{{ route('admin.picks.index') }}" class="promo-btn" data-picks-clear>{{ __('ui.common.reset') }}</a>
        </form>

        <div data-picks-list-container>
            @include('catalog.admin.picks._list')
        </div>

        <dialog class="admin-dialog" data-picks-picker-dialog aria-label="{{ __('f08.picks.add_products') }}" style="max-width:52rem; width:94%; border-radius:.85rem; padding:1rem;">
            <header style="display:flex; justify-content:space-between; align-items:center; margin-block-end:.75rem;">
                <h3 style="margin:0;">{{ __('f08.picks.add_products') }}</h3>
                <button type="button" data-close-picker aria-label="{{ __('f01.close') }}">×</button>
            </header>
            <form method="get" action="{{ route('admin.picks.picker') }}" data-picker-search-form style="display:flex; flex-wrap:wrap; gap:.5rem; margin-block-end:.75rem;">
                <input type="search" name="q" placeholder="{{ __('f08.picks.search_placeholder') }}" aria-label="{{ __('f08.picks.search_placeholder') }}">
                <select name="type" aria-label="{{ __('f08.picks.select_type') }}">
                    <option value="">{{ __('f08.picks.select_type') }}</option>
                    @foreach(\App\Models\Product::TYPES as $type)
                        <option value="{{ $type }}">{{ __("catalog.types.{$type}") }}</option>
                    @endforeach
                </select>
                <select name="brand_id" aria-label="{{ __('f08.picks.select_brand') }}">
                    <option value="">{{ __('f08.picks.select_brand') }}</option>
                    @foreach($brands as $brand)
                        <option value="{{ $brand->id }}">{{ $brand->localized('name') }}</option>
                    @endforeach
                </select>
                <select name="status" aria-label="{{ __('f08.picks.select_status') }}">
                    <option value="">{{ __('f08.picks.select_status') }}</option>
                    @foreach(\App\Models\Product::PUBLICATION_STATUSES as $st)
                        <option value="{{ $st }}">{{ __("catalog.statuses.{$st}") }}</option>
                    @endforeach
                </select>
                <button type="submit" class="promo-btn">{{ __('catalog.filter') }}</button>
            </form>
            <div data-picker-results aria-live="polite"></div>
        </dialog>
    </div>
</x-admin-layout>
