<x-admin-layout>
    <h2>Orders Report</h2>

    <form method="get" action="{{ route('admin.reports.orders') }}">
        <input name="q" value="{{ request('q') }}" placeholder="{{ __('order.search_orders') }}">
        <input type="date" name="date_from" value="{{ request('date_from') }}">
        <input type="date" name="date_to" value="{{ request('date_to') }}">
        <select name="status">
            <option value="">Status</option>
            @foreach ($statuses as $st)
                <option value="{{ $st->code }}" @selected(request('status') === $st->code)>{{ $st->localized('name') }}</option>
            @endforeach
        </select>
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    @can('reports.export_excel')
        <p>
            <a href="{{ route('admin.reports.orders.export', request()->query()) }}">{{ __('reports.export_filtered') }}</a>
        </p>
    @endcan

    <form method="get" action="{{ route('admin.reports.orders.export') }}">
        <table>
            <thead>
                <tr>
                    <th></th>
                    <th>{{ __('order.order_number') }}</th>
                    <th>{{ __('order.full_name') }}</th>
                    <th>{{ __('order.status') }}</th>
                    <th>Payment</th>
                    <th>{{ __('order.total') }}</th>
                    <th>Net Received</th>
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
                        <td>{{ $order->payment_status }}</td>
                        <td>{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</td>
                        <td>{{ \App\Support\Money::fromAgorot($order->paid_amount_agorot) }} ILS</td>
                        <td>{{ $order->submitted_at }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @can('reports.export_excel')
            <button type="submit">{{ __('reports.export_selected') }}</button>
        @endcan
    </form>

    {{ $orders->links() }}
</x-admin-layout>
