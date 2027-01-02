<div class="f16-detail-card" data-application-id="{{ $application->id }}">
    <header class="f16-detail-head">
        <div>
            <h2>{{ $application->business_name }}</h2>
            <p class="f16-meta"><bdi dir="ltr">{{ $application->reference }}</bdi></p>
            @php
                $pillClass = match ($application->status) {
                    'approved' => 'is-active',
                    'pending' => 'is-pending',
                    'rejected' => 'is-rejected',
                    'suspended' => 'is-suspended',
                    default => '',
                };
            @endphp
            <span class="f16-status-pill {{ $pillClass }}">
                {{ __('f17.statuses.'.$application->status) }}
            </span>
        </div>
    </header>

    <dl class="f16-dl">
        <div><dt>{{ __('f17.fields.responsible_name') }}</dt><dd>{{ $application->responsible_name }}</dd></div>
        <div><dt>{{ __('f17.fields.phone') }}</dt><dd><bdi dir="ltr">{{ $validE164 ?? $application->business_phone }}</bdi></dd></div>
        <div><dt>{{ __('f17.fields.email') }}</dt><dd><bdi dir="ltr">{{ $application->business_email }}</bdi></dd></div>
        <div><dt>{{ __('f17.fields.country') }}</dt><dd>{{ $application->country }}</dd></div>
        <div><dt>{{ __('f17.fields.city') }}</dt><dd>{{ $application->city }}</dd></div>
        <div><dt>{{ __('f17.fields.business_address') }}</dt><dd>{{ $application->business_address }}</dd></div>
        <div><dt>{{ __('f17.pending_card.date') }}</dt><dd><bdi dir="ltr">{{ $application->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi></dd></div>
        @if ($application->rejection_reason)
            <div><dt>{{ __('f17.rejected_card.reason_label') }}</dt><dd>{{ $application->rejection_reason }}</dd></div>
        @endif
        @if ($application->suspension_reason)
            <div><dt>{{ __('f17.admin.reason_label') }}</dt><dd>{{ $application->suspension_reason }}</dd></div>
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

    @if ($isAdmin)
        @if ($application->status === 'pending')
            <section class="f16-staff-box">
                <form class="f16-staff-form" method="post" action="{{ route('admin.merchant-applications.decide', $application) }}" data-f16-staff-mutation autocomplete="off">
                    @csrf
                    <input type="hidden" name="version" value="{{ $application->version }}">
                    <input type="hidden" name="decision" value="approved">
                    <label>
                        <span>{{ __('f16.staff.staff_password') }}</span>
                        <input type="password" name="staff_password" autocomplete="current-password" required>
                    </label>
                    <div class="f16-contact-actions">
                        <button type="submit" class="f16-staff-btn-approve">{{ __('f17.admin.approve_btn') }}</button>
                        <button type="button" class="f16-staff-btn-danger"
                            data-f16-open-reject-modal
                            data-reject-url="{{ route('admin.merchant-applications.decide', $application) }}"
                            data-reject-version="{{ $application->version }}"
                            data-reject-business="{{ $application->business_name }}"
                            data-reject-reference="{{ $application->reference }}">
                            {{ __('f17.admin.reject_btn') }}
                        </button>
                    </div>
                </form>
            </section>
        @elseif ($application->user && $application->user->merchant_status === 'approved')
            <section class="f16-staff-box">
                <form class="f16-staff-form" method="post" action="{{ route('admin.merchants.suspend_entitlement', $application->user) }}" data-f16-staff-mutation autocomplete="off">
                    @csrf
                    <label>
                        <span>{{ __('f17.admin.reason_label') }}</span>
                        <input type="text" name="reason" maxlength="300" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" required>
                    </label>
                    <label>
                        <span>{{ __('f16.staff.staff_password') }}</span>
                        <input type="password" name="staff_password" autocomplete="current-password" required>
                    </label>
                    <button type="submit" class="f16-staff-btn-warning">{{ __('f17.admin.suspend_btn') }}</button>
                </form>
            </section>
        @elseif ($application->user && $application->user->merchant_status === 'suspended')
            <section class="f16-staff-box">
                <form class="f16-staff-form" method="post" action="{{ route('admin.merchants.reactivate_entitlement', $application->user) }}" data-f16-staff-mutation autocomplete="off">
                    @csrf
                    <label>
                        <span>{{ __('f17.admin.reason_label') }}</span>
                        <input type="text" name="reason" maxlength="300" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" required>
                    </label>
                    <label>
                        <span>{{ __('f16.staff.staff_password') }}</span>
                        <input type="password" name="staff_password" autocomplete="current-password" required>
                    </label>
                    <button type="submit" class="f16-staff-btn-approve">{{ __('f17.admin.reactivate_btn') }}</button>
                </form>
            </section>
        @endif

        @if ($audits->isNotEmpty())
            <section class="f16-staff-box">
                <h3>{{ __('f16.staff.audit_title') }}</h3>
                <ul class="f16-timeline">
                    @foreach ($audits as $entry)
                        <li>
                            <div class="f16-timeline-head">
                                <strong>{{ $entry->actionLabel() }}</strong>
                                <span class="f16-meta">{{ $entry->actor?->name ?? '—' }} · <bdi dir="ltr">{{ $entry->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi></span>
                            </div>
                            @if (! empty($entry->changes['reason']))
                                <p class="f16-timeline-reason">{{ $entry->changes['reason'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endif
</div>
