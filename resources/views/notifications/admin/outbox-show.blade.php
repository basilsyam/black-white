<x-admin-layout>
    <h2>{{ __('notifications.outbound_messages') }} — <bdi dir="ltr">{{ $message->message_uuid }}</bdi></h2>
    <p>{{ $whatsappEnabled ? __('notifications.provider_enabled') : __('notifications.provider_disabled') }}</p>
    <p>Order: <a href="{{ route('admin.orders.show', $message->order_id) }}">{{ $message->order?->order_number }}</a> | Status: {{ $message->status }} | Attempts: {{ $message->attempt_count }}</p>
    @if ($message->last_error)
        <p role="alert">{{ $message->last_error }}</p>
    @endif

    <pre dir="auto">{{ $message->rendered_body }}</pre>

    @if ($whatsappEnabled)
        @if ($message->requires_review && ! $message->approved_for_historical_send)
            <form method="post" action="{{ route('admin.outbound-messages.approve_historical', $message) }}">
                @csrf
                <button type="submit">Approve &amp; Send Historical Receipt</button>
            </form>
        @elseif (in_array($message->status, ['pending', 'retryable_failure', 'permanent_failure', 'awaiting_provider_configuration'], true))
            <form method="post" action="{{ route('admin.outbound-messages.retry', $message) }}">
                @csrf
                <button type="submit">Retry</button>
            </form>
        @endif
    @endif
</x-admin-layout>
