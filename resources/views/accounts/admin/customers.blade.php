<x-admin-layout :title="__('f16.staff.title')">
    <section class="f16-staff-page" data-f16-staff
        data-list-url="{{ route('admin.customers.index') }}"
        data-csrf="{{ csrf_token() }}"
        data-copied-text="{{ __('f16.staff.copied') }}">
        <header class="f16-staff-header">
            <div>
                <h1>{{ __('f16.staff.title') }}</h1>
                <p class="f16-staff-sub">{{ __('f16.staff.subtitle') }}</p>
            </div>
        </header>

        <div class="f16-toast" data-f16-staff-toast role="status" aria-live="polite" hidden></div>

        <form class="f16-staff-filters" method="get" action="{{ route('admin.customers.index') }}" data-f16-staff-search-form>
            <input type="search" name="q" value="{{ $q }}" maxlength="120"
                placeholder="{{ __('f16.staff.search_placeholder') }}"
                aria-label="{{ __('f16.staff.search_placeholder') }}"
                data-f16-staff-q autocomplete="off">
            <select name="status" aria-label="{{ __('f16.staff.col_status') }}" data-f16-staff-status>
                <option value="all" @selected($status === 'all')>{{ __('f16.staff.status_all') }}</option>
                <option value="active" @selected($status === 'active')>{{ __('f16.staff.status_active') }}</option>
                <option value="suspended" @selected($status === 'suspended')>{{ __('f16.staff.status_suspended') }}</option>
            </select>
            <button type="submit" class="f16-staff-btn-secondary">{{ __('catalog.search') }}</button>
        </form>

        <div class="f16-staff-grid">
            <div class="f16-staff-list-pane" data-f16-staff-list>
                @include('accounts.admin.customers-list', ['customers' => $customers, 'q' => $q, 'status' => $status])
            </div>

            <aside class="f16-staff-detail-pane" data-f16-staff-detail aria-live="polite">
                @if ($selected)
                    @include('accounts.admin.customer-detail', $selected)
                @else
                    <p class="f16-staff-empty-detail">{{ __('f16.staff.select_prompt') }}</p>
                @endif
            </aside>
        </div>
    </section>
</x-admin-layout>
