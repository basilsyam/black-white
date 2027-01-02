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

        <div class="f16-filter-pills" data-f16-pills>
            @foreach (['all', 'pending', 'approved', 'rejected', 'suspended'] as $key)
                <a href="{{ route('admin.merchant-applications.index', ['status' => $key, 'q' => $q]) }}"
                    data-f16-status-pill="{{ $key }}"
                    @class(['f16-pill', 'is-active' => $status === $key])>
                    <span>{{ $key === 'all' ? __('f17.admin.filter_all') : __('f17.statuses.'.$key) }}</span>
                    (<span data-f16-pill-count>{{ $counts[$key] }}</span>)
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
                <div class="bw-card-grid">
                @foreach ($pendingChanges as $change)
                    <article class="f16-staff-box">
                        <p><strong>{{ $change->business_name }}</strong> ({{ $change->responsible_name }}) — <bdi dir="ltr">{{ $change->business_phone }}</bdi> · {{ $change->country }} / {{ $change->city }}</p>
                        <p class="f15-hint">{{ $change->business_address }}</p>
                        <form class="f16-staff-form" method="post" action="{{ route('admin.merchant-profile-changes.review', $change) }}">
                            @csrf
                            <label>
                                <span>{{ __('f17.admin.reason_label') }}</span>
                                <input type="text" name="reason" maxlength="300" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other">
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
                </div>
            </section>
        @endif

        <dialog class="f16-confirm-dialog f16-reject-dialog" data-f16-action-modal aria-labelledby="f16-action-modal-title">
            <div class="f16-reject-modal-head">
                <div>
                    <h2 id="f16-action-modal-title" data-f16-action-title>{{ __('f17.admin.reject_modal_title') }}</h2>
                    <p class="f16-meta">
                        <strong data-f16-action-business></strong>
                        ·
                        <bdi dir="ltr" data-f16-action-ref></bdi>
                    </p>
                </div>
                <button type="button" class="bw-close-clean" data-f16-action-close aria-label="{{ __('f16.addresses.cancel') }}">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path d="M18 6L6 18M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <form class="f16-staff-form" method="post" action="" data-f16-action-form
                data-reason-required="{{ __('f17.errors.rejection_reason_required') }}"
                autocomplete="off" novalidate>
                @csrf
                <input type="hidden" name="decision" value="" data-f16-action-decision>
                <input type="hidden" name="version" value="" data-f16-action-version>

                <p class="f15-error" data-f16-action-error role="alert" hidden></p>

                <label data-f16-action-reason-wrap>
                    <span><span data-f16-action-reason-label>{{ __('f17.admin.reject_reason_label') }}</span> <span aria-hidden="true">*</span></span>
                    <textarea name="reason" rows="3" maxlength="300"
                        autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other"
                        data-f16-action-reason></textarea>
                    <small class="f15-hint" data-f16-action-reason-note>{{ __('f17.admin.reject_reason_note') }}</small>
                </label>

                <label>
                    <span>{{ __('f16.staff.staff_password') }} <span aria-hidden="true">*</span></span>
                    <input id="f16-action-password" type="password" name="staff_password" autocomplete="current-password" required data-f16-action-password>
                </label>

                <div class="f16-dialog-actions">
                    <button type="submit" class="f16-staff-btn-danger" data-f16-action-submit>{{ __('f17.admin.confirm_reject_btn') }}</button>
                    <button type="button" class="f16-staff-btn-secondary" data-f16-action-close>{{ __('f16.addresses.cancel') }}</button>
                </div>
            </form>
        </dialog>
    </section>
</x-admin-layout>
