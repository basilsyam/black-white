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
                <div class="f16-contact-actions">
                    <button type="button" class="f16-staff-btn-approve"
                        data-f16-open-action-modal
                        data-action-type="approve"
                        data-action-url="{{ route('admin.merchant-applications.decide', $application) }}"
                        data-action-decision="approved"
                        data-action-version="{{ $application->version }}"
                        data-action-business="{{ $application->business_name }}"
                        data-action-reference="{{ $application->reference }}"
                        data-action-title="{{ __('f17.admin.approve_modal_title') }}"
                        data-action-confirm-label="{{ __('f17.admin.confirm_approve_btn') }}"
                        data-action-btn-class="f16-staff-btn-approve"
                        data-action-show-reason="0"
                        data-action-require-reason="0">
                        {{ __('f17.admin.approve_btn') }}
                    </button>
                    <button type="button" class="f16-staff-btn-danger"
                        data-f16-open-action-modal
                        data-action-type="reject"
                        data-action-url="{{ route('admin.merchant-applications.decide', $application) }}"
                        data-action-decision="rejected"
                        data-action-version="{{ $application->version }}"
                        data-action-business="{{ $application->business_name }}"
                        data-action-reference="{{ $application->reference }}"
                        data-action-title="{{ __('f17.admin.reject_modal_title') }}"
                        data-action-reason-label="{{ __('f17.admin.reject_reason_label') }}"
                        data-action-reason-note="{{ __('f17.admin.reject_reason_note') }}"
                        data-action-confirm-label="{{ __('f17.admin.confirm_reject_btn') }}"
                        data-action-btn-class="f16-staff-btn-danger"
                        data-action-show-reason="1"
                        data-action-require-reason="1">
                        {{ __('f17.admin.reject_btn') }}
                    </button>
                </div>
            </section>
        @elseif ($application->user && $application->user->merchant_status === 'approved')
            <section class="f16-staff-box">
                <button type="button" class="f16-staff-btn-warning"
                    data-f16-open-action-modal
                    data-action-type="suspend"
                    data-action-url="{{ route('admin.merchants.suspend_entitlement', $application->user) }}"
                    data-action-decision=""
                    data-action-version=""
                    data-action-business="{{ $application->business_name }}"
                    data-action-reference="{{ $application->reference }}"
                    data-action-title="{{ __('f17.admin.suspend_modal_title') }}"
                    data-action-reason-label="{{ __('f17.admin.action_reason_label') }}"
                    data-action-reason-note=""
                    data-action-confirm-label="{{ __('f17.admin.confirm_suspend_btn') }}"
                    data-action-btn-class="f16-staff-btn-warning"
                    data-action-show-reason="1"
                    data-action-require-reason="1">
                    {{ __('f17.admin.suspend_btn') }}
                </button>
            </section>
        @elseif ($application->user && $application->user->merchant_status === 'suspended')
            <section class="f16-staff-box">
                <button type="button" class="f16-staff-btn-approve"
                    data-f16-open-action-modal
                    data-action-type="reactivate"
                    data-action-url="{{ route('admin.merchants.reactivate_entitlement', $application->user) }}"
                    data-action-decision=""
                    data-action-version=""
                    data-action-business="{{ $application->business_name }}"
                    data-action-reference="{{ $application->reference }}"
                    data-action-title="{{ __('f17.admin.reactivate_modal_title') }}"
                    data-action-reason-label="{{ __('f17.admin.action_reason_label') }}"
                    data-action-reason-note=""
                    data-action-confirm-label="{{ __('f17.admin.confirm_reactivate_btn') }}"
                    data-action-btn-class="f16-staff-btn-approve"
                    data-action-show-reason="1"
                    data-action-require-reason="1">
                    {{ __('f17.admin.reactivate_btn') }}
                </button>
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
