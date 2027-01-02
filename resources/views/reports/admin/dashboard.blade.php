<x-admin-layout :title="__('reports.dashboard')">
    <div class="admin-dashboard-heading">
        <div>
            <h1>{{ __('reports.dashboard') }}</h1>
            <p>{{ $metrics['range']['from_local'] }} → {{ $metrics['range']['to_local'] }} · Asia/Hebron</p>
        </div>
        <div class="admin-dashboard-actions">
            @can('orders.create_manual')
                <a href="{{ route('admin.orders.create') }}">{{ __('order.workflow.manual_order') }}</a>
            @endcan
            @can('catalog.manage_products')
                <a href="{{ route('admin.products.create') }}">{{ __('catalog.create') }}</a>
            @endcan
            @can('reports.view')
                <a href="{{ route('admin.reports.orders') }}">{{ __('ui.common.orders_report') }}</a>
            @endcan
        </div>
    </div>

    <form class="admin-dashboard-filter" method="get" action="{{ route('admin.dashboard') }}" data-dashboard-filter>
        <label>{{ __('ui.common.period') }}
            <select name="period">
                @foreach (['today', 'yesterday', 'this_week', 'this_month', 'this_year', 'custom'] as $period)
                    <option value="{{ $period }}" @selected($metrics['range']['preset'] === $period)>{{ __('reports.periods.'.$period) }}</option>
                @endforeach
            </select>
        </label>
        <label data-dashboard-date>{{ __('ui.common.min') }}
            <input type="date" name="date_from" value="{{ request('date_from', $metrics['range']['from_local']) }}" dir="ltr">
        </label>
        <label data-dashboard-date>{{ __('ui.common.max') }}
            <input type="date" name="date_to" value="{{ request('date_to', $metrics['range']['to_local']) }}" dir="ltr">
        </label>
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <section class="admin-panel admin-storefront-controls" aria-label="{{ __('reports.storefront_controls') }}">
        <div class="admin-storefront-heading">
            <h2>{{ __('reports.storefront_controls') }}</h2>
            <p>{{ __('reports.storefront_controls_hint') }}</p>
        </div>
        <div class="admin-storefront-links">
            <a href="{{ route('home') }}"><strong>{{ __('reports.preview_storefront') }}</strong><span>{{ __('reports.preview_storefront_hint') }}</span></a>
            @can('settings.manage_home_picks')
                <a href="{{ route('admin.picks.index') }}"><strong>{{ __('f08.picks.nav_title') }}</strong><span>{{ __('reports.picks_hint') }}</span></a>
            @endcan
            @can('promotions.manage_discounts')
                <a href="{{ route('admin.offers.index') }}"><strong>{{ __('ui.common.offers') }}</strong><span>{{ __('reports.offers_hint') }}</span></a>
            @endcan
            @can('settings.manage_price_filters')
                <a href="{{ route('admin.price-filters.index') }}"><strong>{{ __('f08.price.title') }}</strong><span>{{ __('reports.price_hint') }}</span></a>
            @endcan
            @can('catalog.manage_products')
                <a href="{{ route('admin.products.index') }}"><strong>{{ __('catalog.products') }}</strong><span>{{ __('reports.products_hint') }}</span></a>
            @endcan
        </div>
    </section>

    <section class="admin-kpi-grid" aria-label="{{ __('reports.dashboard') }}">
        @can('payments.view')
            <article class="admin-kpi">
                <span class="admin-kpi-label">{{ __('ui.common.completed_sales') }}</span>
                <strong class="admin-kpi-value">{{ \App\Support\Money::fromAgorot($metrics['orders']['completed_sales_agorot']) }} ILS</strong>
                <span class="admin-kpi-detail">{{ __('ui.common.paid') }} · {{ __('ui.common.delivered') }}</span>
            </article>
        @endcan
        <article class="admin-kpi">
            <span class="admin-kpi-label">{{ __('ui.common.orders') }}</span>
            <strong class="admin-kpi-value">{{ number_format($metrics['orders']['total_submitted']) }}</strong>
            <span class="admin-kpi-detail">{{ $metrics['overview']['pending_orders'] }} {{ __('ui.common.attention') }}</span>
        </article>
        @can('payments.view')
        <article class="admin-kpi">
            <span class="admin-kpi-label">{{ __('reports.submitted_value') }}</span>
            <strong class="admin-kpi-value">{{ \App\Support\Money::fromAgorot($metrics['orders']['submitted_value_agorot']) }} ILS</strong>
            <span class="admin-kpi-detail">{{ __('reports.submitted_value_hint') }}</span>
        </article>
        @endcan
        <article class="admin-kpi">
            <span class="admin-kpi-label">{{ __('ui.common.customer') }}</span>
            <strong class="admin-kpi-value">{{ number_format($metrics['overview']['customers']) }}</strong>
            <span class="admin-kpi-detail">{{ __('ui.common.phone') }}</span>
        </article>
        @can('merchants.view')
            <article class="admin-kpi">
                <span class="admin-kpi-label">{{ __('accounts.merchants') }}</span>
                <strong class="admin-kpi-value">{{ number_format($metrics['merchants']['active']) }}</strong>
                <span class="admin-kpi-detail">{{ $metrics['merchants']['pending'] }} {{ __('accounts.pending') }}</span>
            </article>
        @endcan
        @can('catalog.manage_products')
            <article class="admin-kpi">
                <span class="admin-kpi-label">{{ __('catalog.products') }}</span>
                <strong class="admin-kpi-value">{{ number_format($metrics['overview']['published_products']) }}</strong>
                <span class="admin-kpi-detail">{{ __('catalog.statuses.published') }}</span>
            </article>
        @endcan
        @can('stock.view')
            <article class="admin-kpi">
                <span class="admin-kpi-label">{{ __('ui.common.low_stock') }}</span>
                <strong class="admin-kpi-value">{{ number_format($metrics['overview']['low_stock_products']) }}</strong>
                <span class="admin-kpi-detail">{{ __('catalog.stock_display_quantity') }}</span>
            </article>
        @endcan
        @can('payments.view')
            <article class="admin-kpi">
                <span class="admin-kpi-label">{{ __('ui.common.refunds') }}</span>
                <strong class="admin-kpi-value">{{ number_format($metrics['financial']['pending_refund_reviews_count']) }}</strong>
                <span class="admin-kpi-detail">{{ \App\Support\Money::fromAgorot($metrics['financial']['pending_refund_reviews_amount_agorot']) }} ILS</span>
            </article>
        @endcan
    </section>

    <div class="admin-dashboard-grid">
        <section class="admin-panel">
            <h2>{{ __('ui.common.by_status') }}</h2>
            @if ($metrics['orders']['by_status'] !== [])
                @php($statusTotal = array_sum($metrics['orders']['by_status']))
                <div class="admin-status-bars">
                    @foreach ($metrics['orders']['by_status'] as $status => $count)
                        <div class="admin-status-bar">
                            <span>{{ \App\Models\OrderStatus::labelFor($status) }}</span>
                            <span class="admin-status-bar-track" aria-hidden="true">
                                <span style="width: {{ $statusTotal > 0 ? round(($count / $statusTotal) * 100, 1) : 0 }}%"></span>
                            </span>
                            <strong>{{ number_format($count) }}</strong>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="admin-empty">{{ __('ui.common.no_orders') }}</p>
            @endif
        </section>

        <section class="admin-panel">
            <h2>{{ __('ui.common.current_balances') }}</h2>
            @can('payments.view')
                <dl>
                    <div><dt>{{ __('ui.common.net_received') }}</dt><dd>{{ \App\Support\Money::fromAgorot($metrics['financial']['net_received_agorot']) }} ILS</dd></div>
                    <div><dt>{{ __('ui.common.outstanding') }}</dt><dd>{{ \App\Support\Money::fromAgorot($metrics['financial']['outstanding_collectible_agorot']) }} ILS</dd></div>
                    <div><dt>{{ __('ui.common.excess') }}</dt><dd>{{ \App\Support\Money::fromAgorot($metrics['financial']['excess_review_agorot']) }} ILS</dd></div>
                    <div><dt>{{ __('ui.common.refunded') }}</dt><dd>{{ \App\Support\Money::fromAgorot($metrics['financial']['refunded_agorot']) }} ILS</dd></div>
                </dl>
            @else
                <p class="admin-empty">{{ __('ui.common.no_orders') }}</p>
            @endcan
        </section>
    </div>

    <section class="admin-panel">
        <h2>{{ __('ui.admin_ui.insights') }}</h2>
        @if ($metrics['overview']['recent_activities'] !== [])
            <div class="admin-table-scroll" role="region" aria-label="{{ __('ui.admin_ui.insights') }}" tabindex="0">
                <table>
                    <thead><tr><th>{{ __('ui.common.type') }}</th><th>{{ __('ui.common.name') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.created_at') }}</th></tr></thead>
                    <tbody>
                        @foreach ($metrics['overview']['recent_activities'] as $activity)
                            @if ($activity['type'] === 'merchant')
                                @can('merchants.view')
                                    <tr>
                                        <td>{{ __('accounts.merchants') }}</td>
                                        <td><a href="{{ $activity['url'] }}">{{ $activity['title'] }}</a></td>
                                        <td>{{ __("accounts.{$activity['status']}") }}</td>
                                        <td><bdi dir="ltr">{{ $activity['at'] }}</bdi></td>
                                    </tr>
                                @endcan
                            @else
                                <tr>
                                    <td>{{ __('ui.common.orders') }}</td>
                                    <td><a href="{{ $activity['url'] }}">{{ $activity['title'] }}</a></td>
                                    <td>{{ \App\Models\OrderStatus::labelFor($activity['status']) }}</td>
                                    <td><bdi dir="ltr">{{ $activity['at'] }}</bdi></td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="admin-empty">{{ __('ui.common.no_orders') }}</p>
        @endif
    </section>
</x-admin-layout>
