<x-admin-layout>
    <section class="bw-notif-page">
        <header class="bw-page-head">
            <div class="bw-page-head__meta">
                <h1>{{ __('notifications.notifications') }}</h1>
                <span class="bw-notif-count" aria-label="{{ __('notifications.unread') }}">{{ $unreadCount }}</span>
            </div>
            <div class="bw-page-head__actions">
                <form method="post" action="{{ route('admin.notifications.read_all') }}">
                    @csrf
                    <button type="submit" class="bw-btn bw-btn--sm bw-btn--outline">{{ __('notifications.mark_all_read') }}</button>
                </form>
                @can('notifications.manage_settings')
                    <a class="bw-btn bw-btn--sm bw-btn--outline" href="{{ route('admin.notifications.preferences') }}">{{ __('notifications.preferences') }}</a>
                    <a class="bw-btn bw-btn--sm bw-btn--outline" href="{{ route('admin.outbound-messages.index') }}">{{ __('notifications.outbound_messages') }}</a>
                @endcan
            </div>
        </header>

        <form class="bw-filter-bar" method="get" action="{{ route('admin.notifications.index') }}">
            <select name="state" aria-label="{{ __('ui.common.all') }}">
                <option value="">{{ __('ui.common.all') }}</option>
                <option value="unread" @selected(request('state') === 'unread')>{{ __('notifications.unread') }}</option>
                <option value="read" @selected(request('state') === 'read')>{{ __('notifications.read') }}</option>
            </select>
            <input name="type" value="{{ request('type') }}" placeholder="{{ __('ui.common.type') }}" aria-label="{{ __('ui.common.type') }}">
            <button type="submit" class="bw-btn bw-btn--sm bw-btn--primary">{{ __('catalog.filter') }}</button>
        </form>

        <ul class="bw-notif-list">
            @forelse ($notifications as $notification)
                <li class="bw-notif-item {{ $notification->read_at ? '' : 'bw-notif-item--unread' }}">
                    <span class="bw-notif-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                        @unless ($notification->read_at)
                            <span class="bw-notif-dot"></span>
                        @endunless
                    </span>

                    <div class="bw-notif-body">
                        <bdi class="bw-notif-message" dir="auto">{{ $notification->localizedMessage() }}</bdi>
                        <div class="bw-notif-meta">
                            @unless ($notification->read_at)
                                <span class="bw-notif-state">{{ __('notifications.unread') }}</span>
                            @else
                                <span>{{ __('notifications.read') }}</span>
                            @endunless
                            <span aria-hidden="true">·</span>
                            <time datetime="{{ $notification->created_at->toIso8601String() }}">
                                <bdi dir="ltr">{{ $notification->created_at->timezone(config('app.business_timezone', 'Asia/Hebron'))->format('Y-m-d H:i') }}</bdi>
                            </time>
                        </div>
                    </div>

                    <div class="bw-notif-actions">
                        @if (($url = $notification->targetUrl()) && ($notification->required_permission === null || auth()->user()->can($notification->required_permission)))
                            <a class="bw-btn bw-btn--sm bw-btn--outline" href="{{ $url }}">{{ __('catalog.view') }}</a>
                        @endif
                        @if ($notification->read_at === null)
                            <form method="post" action="{{ route('admin.notifications.read', $notification) }}">
                                @csrf
                                <button type="submit" class="bw-btn bw-btn--sm bw-btn--primary">{{ __('notifications.mark_read') }}</button>
                            </form>
                        @endif
                    </div>
                </li>
            @empty
                <li class="bw-notif-empty">{{ __('accounts.empty') }}</li>
            @endforelse
        </ul>

        {{ $notifications->links() }}
    </section>
</x-admin-layout>
