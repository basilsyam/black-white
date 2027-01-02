<div class="f16-detail-card" data-customer-id="{{ $customer->id }}">
    <header class="f16-detail-head">
        <div>
            <h2>{{ $customer->name }}</h2>
            <span class="f16-status-pill {{ $customer->active ? 'is-active' : 'is-suspended' }}">
                {{ $customer->active ? __('f16.staff.status_active') : __('f16.staff.status_suspended') }}
            </span>
        </div>
    </header>

    <dl class="f16-dl">
        <div>
            <dt>{{ __('f16.staff.col_phone') }}</dt>
            <dd>
                <bdi dir="ltr">{{ $validE164 ?? ($customer->phone ?? '—') }}</bdi>
                <span class="f16-verify-pill {{ $customer->phone_verified_at ? 'is-verified' : '' }}">
                    {{ $customer->phone_verified_at ? __('f16.profile.verified') : __('f16.profile.unverified') }}
                </span>
            </dd>
        </div>
        <div>
            <dt>{{ __('f16.staff.col_email') }}</dt>
            <dd>
                <bdi dir="ltr">{{ $customer->email ?? '—' }}</bdi>
                <span class="f16-verify-pill {{ $customer->email_verified_at ? 'is-verified' : '' }}">
                    {{ $customer->email_verified_at ? __('f16.profile.verified') : __('f16.profile.unverified') }}
                </span>
            </dd>
        </div>
        <div><dt>{{ __('f16.staff.orders_count') }}</dt><dd>{{ $customer->customer_orders_count }}</dd></div>
        <div><dt>{{ __('f16.staff.addresses_count') }}</dt><dd>{{ $customer->addresses_count }}</dd></div>
        <div><dt>{{ __('f16.staff.col_created') }}</dt><dd><bdi dir="ltr">{{ $customer->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi></dd></div>
        @if (! $customer->active && $customer->suspended_reason)
            <div><dt>{{ __('f16.staff.reason_label') }}</dt><dd>{{ $customer->suspended_reason }}</dd></div>
        @endif
    </dl>

    <div class="f16-contact-actions">
        @if ($validE164)
            <a class="f16-staff-btn-secondary" href="{{ $telUrl }}">{{ __('f16.staff.call') }}</a>
            <a class="f16-staff-btn-secondary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer">{{ __('f16.staff.whatsapp') }}</a>
            <button type="button" class="f16-staff-btn-secondary" data-copy-text="{{ $validE164 }}">{{ __('f16.staff.copy_phone') }}</button>
        @else
            <p class="f15-hint">{{ __('f16.staff.invalid_phone_note') }}</p>
        @endif
    </div>

    @can('customers.issue_recovery')
        <section class="f16-staff-box">
            <h3>{{ __('f16.staff.recovery_section') }}</h3>
            <p class="f16-warning-box" role="note">{{ __('f16.staff.recovery_warning') }}</p>

            @if (session('recovery_link_once'))
                @php($once = session('recovery_link_once'))
                <div class="f16-once-box" data-f16-once-box>
                    <strong>{{ __('f16.staff.one_time_link_title') }}</strong>
                    <p class="f15-hint">{{ __('f16.staff.one_time_link_warning') }}</p>
                    <input type="text" readonly dir="ltr" value="{{ $once['url'] }}" data-once-url>
                    <div class="f16-once-actions">
                        <button type="button" class="f16-staff-btn-primary" data-copy-text="{{ $once['url'] }}">{{ __('f16.staff.copy_link') }}</button>
                        <span>{{ __('f16.staff.expires_at') }}: <bdi dir="ltr">{{ $once['expires_at'] }}</bdi></span>
                    </div>
                </div>
            @endif

            <div class="f16-once-box" data-f16-once-dynamic hidden>
                <strong>{{ __('f16.staff.one_time_link_title') }}</strong>
                <p class="f15-hint">{{ __('f16.staff.one_time_link_warning') }}</p>
                <input type="text" readonly dir="ltr" value="" data-once-url>
                <div class="f16-once-actions">
                    <button type="button" class="f16-staff-btn-primary" data-copy-once>{{ __('f16.staff.copy_link') }}</button>
                    <span>{{ __('f16.staff.expires_at') }}: <bdi dir="ltr" data-once-expires></bdi></span>
                </div>
            </div>

            @if ($customer->active)
                <form class="f16-staff-form" method="post" action="{{ route('admin.customers.recovery', $customer) }}" data-f16-staff-recovery>
                    @csrf
                    <label>
                        <span>{{ __('f16.staff.verification_method') }}</span>
                        <select name="verification_method" required>
                            @foreach ($verificationMethods as $method)
                                <option value="{{ $method }}">{{ __('f16.staff.methods.'.$method) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span>{{ __('f16.staff.verification_outcome') }}</span>
                        <select name="verification_outcome" required>
                            <option value="verified">{{ __('f16.staff.outcomes.verified') }}</option>
                            <option value="unverified">{{ __('f16.staff.outcomes.unverified') }}</option>
                            <option value="uncertain">{{ __('f16.staff.outcomes.uncertain') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('f16.staff.reason_label') }}</span>
                        <input type="text" name="reason" maxlength="255" required>
                    </label>
                    <label>
                        <span>{{ __('f16.staff.staff_password') }}</span>
                        <input type="password" name="staff_password" autocomplete="current-password" required>
                    </label>
                    <button type="submit" class="f16-staff-btn-primary">{{ __('f16.staff.issue_recovery_btn') }}</button>
                </form>
            @else
                <p class="f15-hint">{{ __('f15.recovery.account_suspended') }}</p>
            @endif
        </section>
    @endcan

    @can('customers.edit')
        <section class="f16-staff-box">
            <h3>{{ __('f16.staff.edit_section') }}</h3>
            <form class="f16-staff-form" method="post" action="{{ route('admin.customers.update', $customer) }}" data-f16-staff-mutation>
                @csrf
                @method('PATCH')
                <label>
                    <span>{{ __('f15.register.full_name') }}</span>
                    <input type="text" name="name" maxlength="100" value="{{ $customer->name }}" required>
                </label>
                <button type="submit" class="f16-staff-btn-secondary">{{ __('f16.staff.save_profile') }}</button>
            </form>
        </section>
    @endcan

    @can('customers.set_activation')
        <section class="f16-staff-box">
            <h3>{{ __('f16.staff.activation_section') }}</h3>
            @if ($customer->active)
                <p class="f15-hint">{{ __('f16.staff.suspend_confirm') }}</p>
            @endif
            <form class="f16-staff-form" method="post" action="{{ route('admin.customers.activation', $customer) }}" data-f16-staff-mutation>
                @csrf
                @method('PATCH')
                <input type="hidden" name="active" value="{{ $customer->active ? '0' : '1' }}">
                <label>
                    <span>{{ __('f16.staff.reason_label') }}</span>
                    <input type="text" name="reason" maxlength="255" required>
                </label>
                <label>
                    <span>{{ __('f16.staff.staff_password') }}</span>
                    <input type="password" name="staff_password" autocomplete="current-password" required>
                </label>
                <button type="submit" class="{{ $customer->active ? 'f16-staff-btn-danger' : 'f16-staff-btn-primary' }}">
                    {{ $customer->active ? __('f16.staff.suspend_btn') : __('f16.staff.reactivate_btn') }}
                </button>
            </form>
        </section>
    @endcan

    @if ($audits !== null)
        <section class="f16-staff-box">
            <h3>{{ __('f16.staff.audit_title') }}</h3>
            @if ($audits->isEmpty())
                <p class="f15-muted">{{ __('f16.staff.audit_empty') }}</p>
            @else
                <ul class="f16-timeline">
                    @foreach ($audits as $entry)
                        <li>
                            <div class="f16-timeline-head">
                                <strong>{{ $entry->actionLabel() }}</strong>
                                <span class="f16-meta">
                                    {{ $entry->actor?->name ?? '—' }} ·
                                    <bdi dir="ltr">{{ $entry->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi>
                                </span>
                            </div>
                            @if (! empty($entry->changes['reason']))
                                <p class="f16-timeline-reason">{{ $entry->changes['reason'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                {{ $audits->links() }}
            @endif
        </section>
    @endif
    @include('admin.loyalty.partials.account-card', ['accountUser' => $customer])
</div>
