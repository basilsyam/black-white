@props([
    'type' => 'info',
    'message' => null,
    'dismissible' => true,
])
@php
    $normalized = in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info';
    $isUrgent = in_array($normalized, ['error', 'warning'], true);
@endphp
<div {{ $attributes->merge([
    'class' => 'bw-alert bw-alert--'.$normalized,
    'role' => $isUrgent ? 'alert' : 'status',
    'aria-live' => $isUrgent ? 'assertive' : 'polite',
    'data-bw-alert' => '',
]) }}>
    <span class="bw-alert__icon" aria-hidden="true">
        @if ($normalized === 'success')
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
        @elseif ($normalized === 'error')
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/></svg>
        @elseif ($normalized === 'warning')
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l9 16H3z"/><path d="M12 9v4M12 17h.01"/></svg>
        @else
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg>
        @endif
    </span>
    <div class="bw-alert__body">
        <strong class="bw-alert__label">{{ __('ui.alerts.'.$normalized) }}:</strong>
        @if ($message !== null)
            <span>{{ $message }}</span>
        @else
            {{ $slot }}
        @endif
    </div>
    @if ($dismissible)
        <button type="button" class="bw-alert__dismiss" data-bw-alert-dismiss aria-label="{{ __('ui.alerts.dismiss') }}">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    @endif
</div>
