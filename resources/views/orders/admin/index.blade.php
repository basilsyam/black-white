<x-admin-layout>
    <h2>{{ __('order.orders') }}</h2>
    <div data-admin-async-list data-error-text="{{ __('ui.common.network_error') }}" data-retry-text="{{ __('ui.common.retry') }}">
    <p>
        @can('orders.create_manual')
            <a href="{{ route('admin.orders.create') }}">{{ __('order.workflow.manual_order') }}</a>
        @endcan
        @can('orders.manage_tracking_labels')
            | <a href="{{ route('admin.order-statuses.index') }}">{{ __('order.workflow.order_statuses') }}</a>
        @endcan
        @can('orders.export_shipping')
            <a href="{{ route('admin.reports.shipping.export', request()->only(['q', 'status', 'delivery_region_id', 'date_from', 'date_to'])) }}">{{ __('shipping.export') }}</a>
        @endcan
    </p>

    <form method="get" action="{{ route('admin.orders.index') }}" data-admin-async-form>
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('order.search_orders') }}" aria-label="{{ __('order.search_orders') }}">
        <select name="status" aria-label="{{ __('order.status') }}">
            <option value="">{{ __('order.status') }}</option>
            @foreach ($statuses as $st)
                <option value="{{ $st->code }}" @selected(request('status') === $st->code)>{{ $st->localized('name') }}</option>
            @endforeach
        </select>
        <select name="payment_status" aria-label="{{ __('ui.common.payment') }}">
            <option value=""> {{ __('ui.common.payment') }}</option>
            @foreach (['unpaid', 'partial', 'paid'] as $ps)
                <option value="{{ $ps }}" @selected(request('payment_status') === $ps)>{{ \Illuminate\Support\Facades\Lang::has('tracking.payments.'.$ps) ? __('tracking.payments.'.$ps) : $ps }}</option>
            @endforeach
        </select>
        <select name="delivery_region_id" aria-label="{{ __('order.delivery_region') }}">
            <option value="">{{ __('order.delivery_region') }}</option>
            @foreach ($regions as $region)
                <option value="{{ $region->id }}" @selected((int) request('delivery_region_id') === $region->id)>{{ $region->localized('name') }}</option>
            @endforeach
        </select>
        <select name="customer_audience" aria-label="{{ __('ui.common.audience') }}">
            <option value=""> {{ __('ui.common.audience') }}</option>
            <option value="retail" @selected(request('customer_audience') === 'retail')>{{ __('ui.common.retail') }}</option>
            <option value="wholesale" @selected(request('customer_audience') === 'wholesale')>{{ __('ui.common.wholesale') }}</option>
        </select>
        <select name="source" aria-label="{{ __('ui.common.source') }}">
            <option value=""> {{ __('ui.common.source') }}</option>
            @foreach (['website', 'whatsapp', 'phone', 'manual_online'] as $src)
                <option value="{{ $src }}" @selected(request('source') === $src)>{{ \Illuminate\Support\Facades\Lang::has('ui.common.sources.'.$src) ? __('ui.common.sources.'.$src) : $src }}</option>
            @endforeach
        </select>
        <select name="responsible_employee_id" aria-label="{{ __('ui.common.employee') }}">
            <option value=""> {{ __('ui.common.employee') }}</option>
            @foreach ($employees as $emp)
                <option value="{{ $emp->id }}" @selected((int) request('responsible_employee_id') === $emp->id)>{{ $emp->name }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ request('date_from') }}" aria-label="{{ __('order.created_at') }} ({{ __('ui.common.min') }})" dir="ltr">
        <input type="date" name="date_to" value="{{ request('date_to') }}" aria-label="{{ __('order.created_at') }} ({{ __('ui.common.max') }})" dir="ltr">
        <label><input type="checkbox" name="needs_attention" value="1" @checked(request()->boolean('needs_attention'))> {{ __('ui.common.attention') }}</label>
        <label><input type="checkbox" name="requires_financial_review" value="1" @checked(request()->boolean('requires_financial_review'))> {{ __('ui.common.financial_review') }}</label>
        <button type="submit">{{ __('order.search') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>{{ __('order.order_number') }}</th>
                <th>{{ __('order.full_name') }}</th>
                <th>{{ __('order.phone') }}</th>
                <th>{{ __('ui.common.audience') }}</th>
                <th>{{ __('order.delivery_region') }}</th>
                <th>{{ __('order.total') }}</th>
                <th>{{ __('order.status') }}</th>
                <th>{{ __('ui.common.payment') }}</th>
                <th>{{ __('ui.common.source') }}</th>
                <th>{{ __('ui.common.employee') }}</th>
                <th>{{ __('ui.common.flags') }}</th>
                <th>{{ __('order.created_at') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($orders as $order)
                <tr>
                    <td><a href="{{ route('admin.orders.show', $order) }}"><bdi dir="ltr">{{ $order->order_number }}</bdi></a></td>
                    <td><bdi dir="auto">{{ $order->customer_name }}</bdi></td>
                    <td><bdi dir="ltr">{{ $order->phone_normalized }}</bdi></td>
                    <td>{{ __('ui.common.'.($order->customer_audience === 'wholesale' ? 'wholesale' : 'retail')) }}</td>
                    <td>{{ $order->deliveryRegion?->localized('name') }}</td>
                    <td>{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</td>
                    <td>{{ \App\Models\OrderStatus::labelFor($order->status) }}</td>
                    <td>{{ \Illuminate\Support\Facades\Lang::has('tracking.payments.'.$order->payment_status) ? __('tracking.payments.'.$order->payment_status) : $order->payment_status }}</td>
                    <td>{{ \Illuminate\Support\Facades\Lang::has('ui.common.sources.'.$order->source) ? __('ui.common.sources.'.$order->source) : $order->source }}</td>
                    <td>{{ $order->responsibleEmployee?->name ?? '—' }}</td>
                    <td>
                        @if ($order->needs_attention)[!]@endif
                        @if ($order->requires_financial_review)[$Review]@endif
                    </td>
                    <td><bdi dir="ltr">{{ $order->created_at }}</bdi></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $orders->links() }}
    </div>
</x-admin-layout>
