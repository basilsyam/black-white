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
        <x-data-table :label="__('ui.common.orders_report')">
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
                        <td class="bw-nowrap" dir="ltr"><a href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a></td>
                        <td>{{ $order->customer_name }}</td>
                        <td><x-status-badge :status="$order->status" /></td>
                        @can('payments.view')<td><x-status-badge :status="$order->payment_status" /></td>@endcan
                        <td class="bw-nowrap" dir="ltr">{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ₪</td>
                        @can('payments.view')<td class="bw-nowrap" dir="ltr">{{ \App\Support\Money::fromAgorot($order->paid_amount_agorot) }} ₪</td>@endcan
                        <td class="bw-nowrap" dir="ltr">{{ $order->submitted_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </x-data-table>
        @if (auth()->user()->can('reports.export_excel') && auth()->user()->can('payments.view'))
            <button type="submit">{{ __('reports.export_selected') }}</button>
        @endif
    </form>

    {{ $orders->links() }}
</x-admin-layout>
