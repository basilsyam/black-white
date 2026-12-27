<x-admin-layout>
    <section class="notification-page">
    <h2>{{ __('notifications.notifications') }} <span class="notification-count">{{ $unreadCount }}</span></h2>
    <div class="notification-toolbar">
        <form method="post" action="{{ route('admin.notifications.read_all') }}">
            @csrf
            <button type="submit">{{ __('notifications.mark_all_read') }}</button>
        </form>
        @can('notifications.manage_settings')
            <a href="{{ route('admin.notifications.preferences') }}">{{ __('notifications.preferences') }}</a>
            <a href="{{ route('admin.outbound-messages.index') }}">{{ __('notifications.outbound_messages') }}</a>
        @endcan
    </div>

    <form class="notification-filters" method="get" action="{{ route('admin.notifications.index') }}">
        <select name="state">
            <option value=""> {{ __('ui.common.all') }}</option>
            <option value="unread" @selected(request('state') === 'unread')>{{ __('notifications.unread') }}</option>
            <option value="read" @selected(request('state') === 'read')>{{ __('notifications.read') }}</option>
        </select>
        <input name="type" value="{{ request('type') }}" placeholder="{{ __('ui.common.type') }}">
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <ul class="notification-list">
        @forelse ($notifications as $notification)
            <li class="notification-card {{ $notification->read_at ? '' : 'notification-card--unread' }}">
                <strong class="notification-state">{{ $notification->read_at ? __('notifications.read') : __('notifications.unread') }}</strong>
                <bdi dir="auto">{{ $notification->localizedMessage() }}</bdi>
                <div class="notification-actions">
                @if (($url = $notification->targetUrl()) && ($notification->required_permission === null || auth()->user()->can($notification->required_permission)))
                    <a href="{{ $url }}">{{ __('catalog.view') }}</a>
                @endif
                @if ($notification->read_at === null)
                    <form method="post" action="{{ route('admin.notifications.read', $notification) }}">
                        @csrf
                        <button type="submit">{{ __('notifications.mark_read') }}</button>
                    </form>
                @endif
                </div>
                <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->timezone(config('app.business_timezone', 'Asia/Hebron'))->format('Y-m-d H:i') }}</time>
            </li>
        @empty
            <li class="notification-card">{{ __('accounts.empty') }}</li>
        @endforelse
    </ul>

    {{ $notifications->links() }}
    </section>
    <style>
        .notification-page { min-width: 0; }
        .notification-count { display: inline-grid; place-items: center; min-width: 32px; padding: 3px 9px; border-radius: 30px; background: #bd975c22; color: #967039; font-size: .65em; vertical-align: middle; }
        .notification-toolbar, .notification-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-block: 16px; }
        .notification-toolbar form, .notification-actions form { margin: 0 !important; padding: 0 !important; border: 0 !important; box-shadow: none !important; background: transparent !important; }
        .notification-toolbar > a, .notification-actions > a { display: inline-flex; align-items: center; justify-content: center; min-height: 42px; padding: 8px 14px; border: 1px solid #bd975c66; border-radius: 9px; text-decoration: none; color: inherit; }
        .notification-filters { display: grid !important; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; gap: 12px; align-items: center; }
        .notification-filters > * { min-width: 0; width: 100%; }
        .notification-list { list-style: none; padding: 0; display: grid; gap: 14px; margin-block: 20px; }
        .notification-card { padding: clamp(16px, 3vw, 24px); border: 1px solid #bd975c44; border-radius: 14px; overflow-wrap: anywhere; line-height: 1.8; }
        .notification-card--unread { border-inline-start: 4px solid #bd975c; background: #bd975c09; }
        .notification-state { display: block; font-size: .85rem; color: #967039; margin-block-end: 8px; }
        .notification-card > bdi { display: block; font-size: 1rem; }
        .notification-card time { display: block; font-size: .8rem; opacity: .7; direction: ltr; text-align: end; }
        @media(max-width: 600px) { .notification-filters { grid-template-columns: 1fr; } .notification-toolbar > *, .notification-actions > * { flex: 1 1 150px; } .notification-toolbar button, .notification-actions button { width: 100%; } }
    </style>
</x-admin-layout>
