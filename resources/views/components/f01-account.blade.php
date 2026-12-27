@guest
    <a href="{{ route('login') }}">{{ __('f15.nav.login') }}</a>
    <a href="{{ route('register') }}">{{ __('f15.nav.register') }}</a>
@else
    @if (in_array(auth()->user()->account_type, ['customer', 'merchant'], true))
        <a href="{{ route('account.overview') }}">{{ __('f16.nav.overview') }}</a>
        <a href="{{ route('account.orders') }}">{{ __('f16.nav.orders') }}</a>
        <a href="{{ route('account.profile') }}">{{ __('f16.nav.profile') }}</a>
        @if (auth()->user()->account_type === 'customer')
            <a href="{{ route('account.password') }}">{{ __('f16.nav.password') }}</a>
        @endif
        <a href="{{ route('account.favorites') }}">{{ __('f16.nav.favorites') }}</a>
        <a href="{{ route('merchant.apply') }}">{{ auth()->user()->merchant_status ? __('f17.nav_label') : __('f17.entry_cta') }}</a>
        @if (auth()->user()->account_type === 'merchant')
            <a href="{{ route('merchant.status') }}">{{ __('accounts.application_status') }}</a>
        @endif
    @else
        @can('reports.view')
            <a href="{{ route('admin.dashboard') }}" class="f01-action">{{ __('reports.dashboard') }}</a>
        @elsecan('orders.view')
            <a href="{{ route('admin.orders.index') }}" class="f01-action">{{ __('ui.admin') }}</a>
        @endcan
        @can('orders.view')
            <a href="{{ route('admin.orders.index') }}">{{ __('order.orders') }}</a>
        @endcan
        @can('notifications.read_own')
            <a href="{{ route('admin.notifications.index') }}" data-notification-bell data-poll-url="{{ route('admin.notifications.poll') }}" data-interval="15000">
                {{ __('notifications.notifications') }} (<span data-notification-count>{{ \App\Models\AdminNotification::where('recipient_id', auth()->id())->whereNull('read_at')->count() }}</span>)
            </a>
        @endcan
        <a href="{{ route('profile') }}">{{ __('accounts.profile') }}</a>
    @endif
    <form method="post" action="{{ route('logout') }}" data-account-form>
        @csrf
        <button type="submit">{{ __('accounts.logout') }}</button>
    </form>
@endguest
