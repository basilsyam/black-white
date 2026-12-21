<x-admin-layout>
    <h2>{{ __('ui.common.orders_report') }}</h2>

    <form method="get" action="{{ route('admin.reports.orders') }}">
        <input name="q" value="{{ request('q') }}" placeholder="{{ __('order.search_orders') }}">
        <input type="date" name="date_from" value="{{ request('date_from') }}">
        <input type="date" name="date_to" value="{{ request('date_to') }}">
        <select name="status">
            <option value=""> {{ __('ui.common.status') }}</option>
            @foreach ($statuses as $st)
                <option value="{{ $st->code }}" @selected(request('status') === $st->code)>{{ $st->localized('name') }}</option>
            @endforeach
        </select>
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    @if (auth()->user()->can('reports.export_excel') && auth()->user()->can('payments.view'))
        <p>
            <a href="{{ route('admin.reports.orders.export', request()->query()) }}">{{ __('reports.export_filtered') }}</a>
        </p>
    @endif

    <form method="get" action="{{ route('admin.reports.orders.export') }}">
        @foreach (request()->only(['q', 'date_from', 'date_to', 'status', 'payment_status', 'delivery_region_id', 'customer_audience', 'source', 'responsible_employee_id', 'product_id', 'brand_id', 'category_id', 'coupon_id', 'refund_review_status']) as $filter => $value)
            @if (is_scalar($value))
                <input type="hidden" name="{{ $filter }}" value="{{ $value }}">
            @endif
        @endforeach
        <table>
            <thead>
                <tr>
                    <th></th>
                    <th>{{ __('order.order_number') }}</th>
                    <th>{{ __('order.full_name') }}</th>
                    <th>{{ __('order.status') }}</th>
                    @can('payments.view')<th>{{ __('ui.common.payment') }}</th>@endcan
                    <th>{{ __('order.total') }}</th>
                    @can('payments.view')<th>{{ __('ui.common.net_received') }}</th>@endcan
                    <th>{{ __('order.created_at') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td><input type="checkbox" name="selected_ids[]" value="{{ $order->id }}"></td>
                        <td><a href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a></td>
                        <td>{{ $order->customer_name }}</td>
                        <td>{{ $order->status }}</td>
                        @can('payments.view')<td>{{ $order->payment_status }}</td>@endcan
                        <td>{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</td>
                        @can('payments.view')<td>{{ \App\Support\Money::fromAgorot($order->paid_amount_agorot) }} ILS</td>@endcan
                        <td>{{ $order->submitted_at }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if (auth()->user()->can('reports.export_excel') && auth()->user()->can('payments.view'))
            <button type="submit">{{ __('reports.export_selected') }}</button>
        @endif
    </form>

    {{ $orders->links() }}
</x-admin-layout>
