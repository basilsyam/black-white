        @guest
            <a href="{{ route('login') }}">{{ __('f15.nav.login') }}</a>
            <a href="{{ route('register') }}">{{ __('f15.nav.register') }}</a>
        @else
            @if (in_array(auth()->user()->account_type, ['customer', 'merchant'], true))
                <a href="{{ route('account.overview') }}">{{ __('f16.nav.overview') }}</a>
                <a href="{{ route('account.orders') }}">{{ __('f16.nav.orders') }}</a>
                <a href="{{ route('account.profile') }}">{{ __('f16.nav.profile') }}</a>
                <a href="{{ route('account.favorites') }}">{{ __('f16.nav.favorites') }}</a>
                <a href="{{ route('merchant.apply') }}">{{ auth()->user()->merchant_status ? __('f17.nav_label') : __('f17.entry_cta') }}</a>
            @else
                <a href="{{ route('profile') }}">{{ __('accounts.profile') }}</a>
            @endif
            @if (auth()->user()->account_type === 'merchant')
                <a href="{{ route('merchant.status') }}">{{ __('accounts.application_status') }}</a>
            @endif
            @can('catalog.manage_products')<a href="{{ route('admin.products.index') }}">{{ __('catalog.products') }}</a>@endcan
            @can('catalog.manage_brands')<a href="{{ route('admin.brands.index') }}">{{ __('catalog.brands') }}</a>@endcan
            @can('catalog.manage_categories')<a href="{{ route('admin.categories.index') }}">{{ __('catalog.categories') }}</a>@endcan
            @can('stock.view')<a href="{{ route('admin.inventory.index') }}">{{ __('catalog.inventory') }}</a>@endcan
            @can('reports.view')<a href="{{ route('admin.dashboard') }}">{{ __('reports.dashboard') }}</a>@endcan
            @can('reports.view')<a href="{{ route('admin.reports.orders') }}">{{ __('reports.reports') }}</a>@endcan
            @can('backups.view')<a href="{{ route('admin.backups.index') }}">{{ __('reports.backups') }}</a>@endcan
            @can('orders.view')<a href="{{ route('admin.orders.index') }}">{{ __('order.orders') }}</a>@endcan
            @can('notifications.read_own')
                <a href="{{ route('admin.notifications.index') }}" data-notification-bell data-poll-url="{{ route('admin.notifications.poll') }}" data-interval="15000">
                    {{ __('notifications.notifications') }} (<span data-notification-count>{{ \App\Models\AdminNotification::where('recipient_id', auth()->id())->whereNull('read_at')->count() }}</span>)
                </a>
            @endcan
            @can('notifications.manage_settings')<a href="{{ route('admin.outbound-messages.index') }}">{{ __('notifications.outbound_messages') }}</a>@endcan
            @can('payments.manage_accounts')<a href="{{ route('admin.transfer-accounts.index') }}">{{ __('financial.transfer_accounts') }}</a>@endcan
            @can('promotions.manage_discounts')<a href="{{ route('admin.offers.index') }}">{{ __('pricing.offers') }}</a>@endcan
            @can('settings.manage_delivery_fees')<a href="{{ route('admin.delivery-regions.index') }}">{{ __('order.delivery_regions') }}</a>@endcan
            @can('settings.manage_banners')<a href="{{ route('admin.banners.index') }}">{{ __('media.banners') }}</a>@endcan
            @can('settings.manage_search_suggestions')<a href="{{ route('admin.suggestions.index') }}">{{ __('media.search_suggestions') }}</a>@endcan
            @can('merchants.view')<a href="{{ route('admin.merchants.index') }}">{{ __('accounts.merchants') }}</a>@endcan
            @can('employees.view')<a href="{{ route('admin.employees.index') }}">{{ __('accounts.employees') }}</a>@endcan
            @can('reports.view_audit')<a href="{{ route('admin.audit.index') }}">{{ __('accounts.audit') }}</a>@endcan
            <form method="post" action="{{ route('logout') }}" data-account-form>
                @csrf
                <button type="submit">{{ __('accounts.logout') }}</button>
            </form>
        @endguest
