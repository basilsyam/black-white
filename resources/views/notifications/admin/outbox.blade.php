<x-admin-layout>
    <h2>{{ __('notifications.outbound_messages') }}</h2>
    <p role="status">
        {{ $whatsappEnabled ? __('notifications.provider_enabled') : __('notifications.provider_disabled') }}
        · Telegram: {{ ($telegramEnabled ?? false) ? __('notifications.provider_enabled') : __('notifications.provider_disabled') }}
    </p>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.uuid') }}</th>
                <th>{{ __('ui.common.channel') }}</th>
                <th>{{ __('ui.common.order') }}</th>
                <th>{{ __('ui.common.phone') }}</th>
                <th>{{ __('ui.common.language') }}</th>
                <th>{{ __('ui.common.status') }}</th>
                <th>{{ __('ui.common.attempts') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($messages as $msg)
                <tr>
                    <td><bdi dir="ltr">{{ $msg->message_uuid }}</bdi></td>
                    <td>{{ $msg->channel }}</td>
                    <td><a href="{{ route('admin.orders.show', $msg->order_id) }}">{{ $msg->order?->order_number }}</a></td>
                    <td><bdi dir="ltr">{{ $msg->recipient_phone }}</bdi></td>
                    <td>{{ $msg->language }}</td>
                    <td>{{ $msg->status }}</td>
                    <td>{{ $msg->attempt_count }}</td>
                    <td><a href="{{ route('admin.outbound-messages.show', $msg) }}">{{ __('catalog.view') }}</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $messages->links() }}
</x-admin-layout>
