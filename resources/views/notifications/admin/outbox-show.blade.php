<x-admin-layout>
    <h2>{{ __('notifications.outbound_messages') }} — <bdi dir="ltr">{{ $message->message_uuid }}</bdi> ({{ $message->channel }})</h2>
    @php($channelEnabled = $message->channel === 'telegram' ? ($telegramEnabled ?? false) : $whatsappEnabled)
    <p>{{ $channelEnabled ? __('notifications.provider_enabled') : __('notifications.provider_disabled') }}</p>
    <p>{{ __('ui.common.order') }}: <a href="{{ route('admin.orders.show', $message->order_id) }}">{{ $message->order?->order_number }}</a> | {{ __('ui.common.status') }}: {{ $message->status }} | {{ __('ui.common.attempts') }}: {{ $message->attempt_count }}</p>
    @if ($message->last_error)
        <x-alert type="error" :message="$message->last_error" />
    @endif

    <pre dir="auto">{{ $message->rendered_body }}</pre>

    @if ($channelEnabled)
        @if ($message->requires_review && ! $message->approved_for_historical_send)
            <form method="post" action="{{ route('admin.outbound-messages.approve_historical', $message) }}">
                @csrf
                <button type="submit">{{ __('ui.common.approve_send_historical') }}</button>
            </form>
        @elseif (in_array($message->status, ['pending', 'retryable_failure', 'permanent_failure', 'awaiting_provider_configuration'], true))
            <form method="post" action="{{ route('admin.outbound-messages.retry', $message) }}">
                @csrf
                <button type="submit">{{ __('ui.common.retry') }}</button>
            </form>
        @endif
    @endif
</x-admin-layout>
