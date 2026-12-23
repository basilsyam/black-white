<x-admin-layout :title="__('f17.admin.title')">
    <section class="f16-staff-page" data-f16-staff
        data-list-url="{{ route('admin.merchant-applications.index') }}"
        data-csrf="{{ csrf_token() }}"
        data-copied-text="{{ __('f16.staff.copied') }}">
        <header class="f16-staff-header">
            <div>
                <h1>{{ __('f17.admin.title') }}</h1>
                <p class="f16-staff-sub">{{ __('f17.admin.subtitle') }}</p>
            </div>
            @if ($isAdmin)
                <a class="f16-staff-btn-secondary" href="{{ route('admin.wholesale-settings.index') }}">{{ __('f18.settings.nav_title') }}</a>
            @endif
        </header>

        <p class="f16-warning-box" role="note">{{ $isAdmin ? __('f17.admin.admin_only_note') : __('f17.admin.sales_only_note') }}</p>
        <div class="f16-toast" data-f16-staff-toast role="status" aria-live="polite" hidden></div>

        <div class="f16-filter-pills">
            @foreach (['all', 'pending', 'approved', 'rejected', 'suspended'] as $key)
                <a href="{{ route('admin.merchant-applications.index', ['status' => $key, 'q' => $q]) }}"
                    @class(['f16-pill', 'is-active' => $status === $key])>
                    {{ $key === 'all' ? __('f17.admin.filter_all') : __('f17.statuses.'.$key) }} ({{ $counts[$key] }})
                </a>
            @endforeach
        </div>

        <form class="f16-staff-filters" method="get" action="{{ route('admin.merchant-applications.index') }}" data-f16-staff-search-form>
            <input type="search" name="q" value="{{ $q }}" maxlength="120"
                placeholder="{{ __('f17.admin.search_placeholder') }}"
                aria-label="{{ __('f17.admin.search_placeholder') }}"
                data-f16-staff-q autocomplete="off">
            <select name="status" aria-label="{{ __('f16.staff.col_status') }}" data-f16-staff-status>
                <option value="all" @selected($status === 'all')>{{ __('f17.admin.filter_all') }}</option>
                @foreach (['pending', 'approved', 'rejected', 'suspended'] as $st)
                    <option value="{{ $st }}" @selected($status === $st)>{{ __('f17.statuses.'.$st) }}</option>
                @endforeach
            </select>
            <button type="submit" class="f16-staff-btn-secondary">{{ __('catalog.search') }}</button>
        </form>

        <div class="f16-staff-grid">
            <div class="f16-staff-list-pane" data-f16-staff-list>
                @include('merchants.admin.applications-list', ['applications' => $applications])
            </div>

            <aside class="f16-staff-detail-pane" data-f16-staff-detail aria-live="polite">
                @if ($selected)
                    @include('merchants.admin.application-detail', $selected)
                @else
                    <p class="f16-staff-empty-detail">{{ __('f17.admin.select_prompt') }}</p>
                @endif
            </aside>
        </div>

        @if ($isAdmin && $pendingChanges->isNotEmpty())
            <section class="f16-staff-list-pane">
                <h2>{{ __('f17.admin.pending_changes_title') }}</h2>
                @foreach ($pendingChanges as $change)
                    <article class="f16-staff-box">
                        <p><strong>{{ $change->business_name }}</strong> ({{ $change->responsible_name }}) — <bdi dir="ltr">{{ $change->business_phone }}</bdi> · {{ $change->country }} / {{ $change->city }}</p>
                        <p class="f15-hint">{{ $change->business_address }}</p>
                        <form class="f16-staff-form" method="post" action="{{ route('admin.merchant-profile-changes.review', $change) }}">
                            @csrf
                            <label>
                                <span>{{ __('f17.admin.reason_label') }}</span>
                                <input type="text" name="reason" maxlength="300">
                            </label>
                            <label>
                                <span>{{ __('f16.staff.staff_password') }}</span>
                                <input type="password" name="staff_password" autocomplete="current-password" required>
                            </label>
                            <div class="f16-contact-actions">
                                <button type="submit" name="decision" value="approved" class="f16-staff-btn-primary">{{ __('f17.admin.approve_btn') }}</button>
                                <button type="submit" name="decision" value="rejected" class="f16-staff-btn-danger">{{ __('f17.admin.reject_btn') }}</button>
                            </div>
                        </form>
                    </article>
                @endforeach
            </section>
        @endif
    </section>
</x-admin-layout>
