<x-admin-layout>
    <h2>{{ __('reports.dashboard') }} ({{ $metrics['range']['from_local'] }} → {{ $metrics['range']['to_local'] }}, Asia/Hebron)</h2>

    <nav aria-label="{{ __('reports.reports') }}">
        <a href="{{ route('admin.reports.orders') }}">Orders Report</a>
        <a href="{{ route('admin.reports.sales') }}">Product Sales</a>
        @can('stock.view_movements')<a href="{{ route('admin.reports.inventory') }}">Inventory Report</a>@endcan
        @can('payments.view')<a href="{{ route('admin.reports.financial') }}">Financial Report</a>@endcan
        <a href="{{ route('admin.reports.promotions') }}">Promotions Report</a>
        <a href="{{ route('admin.reports.employees') }}">Employee Activity</a>
    </nav>

    <form method="get" action="{{ route('admin.dashboard') }}">
        <select name="period">
            @foreach (['today', 'yesterday', 'this_week', 'this_month', 'this_year', 'custom'] as $p)
                <option value="{{ $p }}" @selected($metrics['range']['preset'] === $p)>{{ $p }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ request('date_from', $metrics['range']['from_local']) }}">
        <input type="date" name="date_to" value="{{ request('date_to', $metrics['range']['to_local']) }}">
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <section>
        <h3>Orders &amp; Sales</h3>
        <ul>
            <li>Total Submitted Orders: {{ $metrics['orders']['total_submitted'] }}</li>
            <li>Submitted Order Value: {{ \App\Support\Money::fromAgorot($metrics['orders']['submitted_value_agorot']) }} ILS</li>
            <li>Confirmed Order Value: {{ \App\Support\Money::fromAgorot($metrics['orders']['confirmed_value_agorot']) }} ILS</li>
            <li>Delivered Order Value: {{ \App\Support\Money::fromAgorot($metrics['orders']['delivered_value_agorot']) }} ILS</li>
            <li>Completed Sales (Delivered + Paid): {{ \App\Support\Money::fromAgorot($metrics['orders']['completed_sales_agorot']) }} ILS</li>
        </ul>
        <h4>By Status</h4>
        <ul>
            @forelse ($metrics['orders']['by_status'] as $st => $cnt)
                <li>{{ $st }}: {{ $cnt }}</li>
            @empty
                <li>No orders in selected period.</li>
            @endforelse
        </ul>
    </section>

    @can('payments.view')
        <section>
            <h3>Financial Cash Flow (by Transaction Date) &amp; Current Balances</h3>
            <ul>
                <li>Gross Received: {{ \App\Support\Money::fromAgorot($metrics['financial']['gross_received_agorot']) }} ILS (Cash: {{ \App\Support\Money::fromAgorot($metrics['financial']['cash_received_agorot']) }}, Transfer: {{ \App\Support\Money::fromAgorot($metrics['financial']['transfer_received_agorot']) }})</li>
                <li>Completed Refunds: {{ \App\Support\Money::fromAgorot($metrics['financial']['refunded_agorot']) }} ILS</li>
                <li>Net Received: {{ \App\Support\Money::fromAgorot($metrics['financial']['net_received_agorot']) }} ILS</li>
                <li>Outstanding Collectible (Active Orders): {{ \App\Support\Money::fromAgorot($metrics['financial']['outstanding_collectible_agorot']) }} ILS</li>
                <li>Excess Received (Active Orders): {{ \App\Support\Money::fromAgorot($metrics['financial']['excess_review_agorot']) }} ILS</li>
                <li>Canceled/No-Agreement Retained: {{ \App\Support\Money::fromAgorot($metrics['financial']['canceled_retained_agorot']) }} ILS</li>
                <li>Pending Refund Reviews: {{ $metrics['financial']['pending_refund_reviews_count'] }} ({{ \App\Support\Money::fromAgorot($metrics['financial']['pending_refund_reviews_amount_agorot']) }} ILS)</li>
            </ul>
        </section>
    @endcan

    <section>
        <h3>Wholesale Merchants</h3>
        <p>Active: {{ $metrics['merchants']['active'] }} | Pending: {{ $metrics['merchants']['pending'] }}</p>
    </section>
</x-admin-layout>
