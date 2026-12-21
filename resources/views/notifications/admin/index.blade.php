<x-admin-layout>
    <h2>{{ __('notifications.notifications') }} ({{ $unreadCount }})</h2>
    <p>
        <form method="post" action="{{ route('admin.notifications.read_all') }}">
            @csrf
            <button type="submit">{{ __('notifications.mark_all_read') }}</button>
        </form>
        @can('notifications.manage_settings')
            <a href="{{ route('admin.notifications.preferences') }}">{{ __('notifications.preferences') }}</a>
            | <a href="{{ route('admin.outbound-messages.index') }}">{{ __('notifications.outbound_messages') }}</a>
        @endcan
    </p>

    <form method="get" action="{{ route('admin.notifications.index') }}">
        <select name="state">
            <option value=""> {{ __('ui.common.all') }}</option>
            <option value="unread" @selected(request('state') === 'unread')>{{ __('notifications.unread') }}</option>
            <option value="read" @selected(request('state') === 'read')>{{ __('notifications.read') }}</option>
        </select>
        <input name="type" value="{{ request('type') }}" placeholder="{{ __('ui.common.type') }}">
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <ul>
        @foreach ($notifications as $notification)
            <li>
                <strong>[{{ $notification->read_at ? __('notifications.read') : __('notifications.unread') }}]</strong>
                <bdi dir="auto">{{ $notification->localizedMessage() }}</bdi>
                @if (($url = $notification->targetUrl()) && ($notification->required_permission === null || auth()->user()->can($notification->required_permission)))
                    <a href="{{ $url }}">{{ __('catalog.view') }}</a>
                @endif
                @if ($notification->read_at === null)
                    <form method="post" action="{{ route('admin.notifications.read', $notification) }}">
                        @csrf
                        <button type="submit">{{ __('notifications.mark_read') }}</button>
                    </form>
                @endif
                <small>{{ $notification->created_at }}</small>
            </li>
        @endforeach
    </ul>

    {{ $notifications->links() }}
</x-admin-layout>
