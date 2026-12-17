<x-admin-layout>
    <h2>{{ __('order.orders') }}</h2>
    <p>
        @can('orders.create_manual')
            <a href="{{ route('admin.orders.create') }}">{{ __('order.workflow.manual_order') }}</a>
        @endcan
        @can('orders.manage_tracking_labels')
            | <a href="{{ route('admin.order-statuses.index') }}">{{ __('order.workflow.order_statuses') }}</a>
        @endcan
    </p>

    <form method="get" action="{{ route('admin.orders.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('order.search_orders') }}">
        <select name="status">
            <option value="">{{ __('order.status') }}</option>
            @foreach ($statuses as $st)
                <option value="{{ $st->code }}" @selected(request('status') === $st->code)>{{ $st->localized('name') }}</option>
            @endforeach
        </select>
        <select name="payment_status">
            <option value="">Payment</option>
            @foreach (['unpaid', 'partial', 'paid'] as $ps)
                <option value="{{ $ps }}" @selected(request('payment_status') === $ps)>{{ $ps }}</option>
            @endforeach
        </select>
        <select name="delivery_region_id">
            <option value="">{{ __('order.delivery_region') }}</option>
            @foreach ($regions as $region)
                <option value="{{ $region->id }}" @selected((int) request('delivery_region_id') === $region->id)>{{ $region->localized('name') }}</option>
            @endforeach
        </select>
        <select name="customer_audience">
            <option value="">Audience</option>
            <option value="retail" @selected(request('customer_audience') === 'retail')>retail</option>
            <option value="wholesale" @selected(request('customer_audience') === 'wholesale')>wholesale</option>
        </select>
        <select name="source">
            <option value="">Source</option>
            @foreach (['website', 'whatsapp', 'phone', 'manual_online'] as $src)
                <option value="{{ $src }}" @selected(request('source') === $src)>{{ $src }}</option>
            @endforeach
        </select>
        <select name="responsible_employee_id">
            <option value="">Employee</option>
            @foreach ($employees as $emp)
                <option value="{{ $emp->id }}" @selected((int) request('responsible_employee_id') === $emp->id)>{{ $emp->name }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ request('date_from') }}">
        <input type="date" name="date_to" value="{{ request('date_to') }}">
        <label><input type="checkbox" name="needs_attention" value="1" @checked(request()->boolean('needs_attention'))> Attention</label>
        <label><input type="checkbox" name="requires_financial_review" value="1" @checked(request()->boolean('requires_financial_review'))> Financial Review</label>
        <button type="submit">{{ __('order.search') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>{{ __('order.order_number') }}</th>
                <th>{{ __('order.full_name') }}</th>
                <th>{{ __('order.phone') }}</th>
                <th>Audience</th>
                <th>{{ __('order.delivery_region') }}</th>
                <th>{{ __('order.total') }}</th>
                <th>{{ __('order.status') }}</th>
                <th>Payment</th>
                <th>Source</th>
                <th>Employee</th>
                <th>Flags</th>
                <th>{{ __('order.created_at') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($orders as $order)
                <tr>
                    <td><a href="{{ route('admin.orders.show', $order) }}"><bdi dir="ltr">{{ $order->order_number }}</bdi></a></td>
                    <td><bdi dir="auto">{{ $order->customer_name }}</bdi></td>
                    <td><bdi dir="ltr">{{ $order->phone_normalized }}</bdi></td>
                    <td>{{ $order->customer_audience }}</td>
                    <td>{{ $order->deliveryRegion?->localized('name') }}</td>
                    <td>{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</td>
                    <td>{{ __("order.statuses.{$order->status}") }}</td>
                    <td>{{ $order->payment_status }}</td>
                    <td>{{ $order->source }}</td>
                    <td>{{ $order->responsibleEmployee?->name ?? '—' }}</td>
                    <td>
                        @if ($order->needs_attention)[!]@endif
                        @if ($order->requires_financial_review)[$Review]@endif
                    </td>
                    <td>{{ $order->created_at }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $orders->links() }}
</x-admin-layout>
