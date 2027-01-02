<x-admin-layout>
    @php
        $hasAdvanced = request()->filled('delivery_region_id')
            || request()->filled('customer_audience')
            || request()->filled('source')
            || request()->filled('responsible_employee_id')
            || request()->filled('date_from')
            || request()->filled('date_to')
            || request()->boolean('needs_attention')
            || request()->boolean('requires_financial_review');
        $hasAnyFilter = $hasAdvanced
            || request()->filled('q')
            || request()->filled('status')
            || request()->filled('payment_status');
    @endphp
    <div data-admin-async-list data-error-text="{{ __('ui.common.network_error') }}" data-retry-text="{{ __('ui.common.retry') }}">
        <header class="bw-page-head">
            <div class="bw-page-head__meta">
                <h1>{{ __('order.orders') }}</h1>
                <span class="bw-notif-count">{{ $orders->total() }}</span>
            </div>
            <div class="bw-page-head__actions">
                @can('orders.create_manual')
                    <a class="bw-btn bw-btn--sm bw-btn--primary" href="{{ route('admin.orders.create') }}">{{ __('order.workflow.manual_order') }}</a>
                @endcan
                @can('orders.export_shipping')
                    <a class="bw-btn bw-btn--sm bw-btn--outline" href="{{ route('admin.reports.shipping.export', request()->only(['q', 'status', 'delivery_region_id', 'date_from', 'date_to'])) }}">{{ __('shipping.export') }}</a>
                @endcan
                @can('orders.manage_tracking_labels')
                    <a class="bw-btn bw-btn--sm bw-btn--outline" href="{{ route('admin.order-statuses.index') }}">{{ __('order.workflow.order_statuses') }}</a>
                @endcan
            </div>
        </header>

        <form method="get" action="{{ route('admin.orders.index') }}" data-admin-async-form class="bw-orders-filter-form">
            <div class="bw-filter-bar">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('order.search_orders') }}" aria-label="{{ __('order.search_orders') }}">
                <select name="status" aria-label="{{ __('order.status') }}">
                    <option value="">{{ __('order.status') }}</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->code }}" @selected(request('status') === $st->code)>{{ $st->localized('name') }}</option>
                    @endforeach
                </select>
                <select name="payment_status" aria-label="{{ __('ui.common.payment') }}">
                    <option value="">{{ __('ui.common.payment') }}</option>
                    @foreach (['unpaid', 'partial', 'paid'] as $ps)
                        <option value="{{ $ps }}" @selected(request('payment_status') === $ps)>{{ \Illuminate\Support\Facades\Lang::has('tracking.payments.'.$ps) ? __('tracking.payments.'.$ps) : $ps }}</option>
                    @endforeach
                </select>
                <button type="submit" class="bw-btn bw-btn--sm bw-btn--primary">{{ __('order.search') }}</button>
                @if ($hasAnyFilter)
                    <a class="bw-btn bw-btn--sm bw-btn--outline" href="{{ route('admin.orders.index') }}">{{ __('order.clear_filters') }}</a>
                @endif
            </div>

            <details class="bw-adv-filters" @if ($hasAdvanced) open @endif>
                <summary>{{ __('order.advanced_filters') }}</summary>
                <div class="bw-adv-filters__grid">
                    <select name="delivery_region_id" aria-label="{{ __('order.delivery_region') }}">
                        <option value="">{{ __('order.delivery_region') }}</option>
                        @foreach ($regions as $region)
                            <option value="{{ $region->id }}" @selected((int) request('delivery_region_id') === $region->id)>{{ $region->localized('name') }}</option>
                        @endforeach
                    </select>
                    <select name="customer_audience" aria-label="{{ __('ui.common.audience') }}">
                        <option value="">{{ __('ui.common.audience') }}</option>
                        <option value="retail" @selected(request('customer_audience') === 'retail')>{{ __('ui.common.retail') }}</option>
                        <option value="wholesale" @selected(request('customer_audience') === 'wholesale')>{{ __('ui.common.wholesale') }}</option>
                    </select>
                    <select name="source" aria-label="{{ __('ui.common.source') }}">
                        <option value="">{{ __('ui.common.source') }}</option>
                        @foreach (['website', 'whatsapp', 'phone', 'manual_online'] as $src)
                            <option value="{{ $src }}" @selected(request('source') === $src)>{{ \Illuminate\Support\Facades\Lang::has('ui.common.sources.'.$src) ? __('ui.common.sources.'.$src) : $src }}</option>
                        @endforeach
                    </select>
                    <select name="responsible_employee_id" aria-label="{{ __('ui.common.employee') }}">
                        <option value="">{{ __('ui.common.employee') }}</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}" @selected((int) request('responsible_employee_id') === $emp->id)>{{ $emp->name }}</option>
                        @endforeach
                    </select>
                    <input type="date" name="date_from" value="{{ request('date_from') }}" aria-label="{{ __('order.created_at') }} ({{ __('ui.common.min') }})" dir="ltr">
                    <input type="date" name="date_to" value="{{ request('date_to') }}" aria-label="{{ __('order.created_at') }} ({{ __('ui.common.max') }})" dir="ltr">
                    <label class="bw-adv-check"><input type="checkbox" name="needs_attention" value="1" @checked(request()->boolean('needs_attention'))> {{ __('ui.common.attention') }}</label>
                    <label class="bw-adv-check"><input type="checkbox" name="requires_financial_review" value="1" @checked(request()->boolean('requires_financial_review'))> {{ __('ui.common.financial_review') }}</label>
                </div>
            </details>
        </form>

        <div class="bw-table-wrap">
            <table class="bw-orders-table">
                <thead>
                    <tr>
                        <th>{{ __('order.order_number') }}</th>
                        <th>{{ __('order.full_name') }}</th>
                        <th>{{ __('ui.common.audience') }}</th>
                        <th>{{ __('order.total') }}</th>
                        <th>{{ __('order.status') }}</th>
                        <th>{{ __('ui.common.payment') }}</th>
                        <th>{{ __('ui.common.flags') }}</th>
                        <th>{{ __('order.created_at') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr @class(['is-attention' => $order->needs_attention || $order->requires_financial_review])>
                            <td class="bw-col-nowrap">
                                <a class="bw-order-link" href="{{ route('admin.orders.show', $order) }}"><bdi dir="ltr">{{ $order->order_number }}</bdi></a>
                            </td>
                            <td>
                                <div class="bw-order-customer">
                                    <strong><bdi dir="auto">{{ $order->customer_name }}</bdi></strong>
                                    <span class="bw-order-sub"><bdi dir="ltr">{{ $order->phone_normalized }}</bdi></span>
                                </div>
                            </td>
                            <td class="bw-col-nowrap">{{ __('ui.common.'.($order->customer_audience === 'wholesale' ? 'wholesale' : 'retail')) }}</td>
                            <td class="bw-col-nowrap bw-order-total"><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ₪</bdi></td>
                            <td class="bw-col-nowrap"><span class="f16-badge f16-badge-{{ $order->status }}">{{ \App\Models\OrderStatus::labelFor($order->status) }}</span></td>
                            <td class="bw-col-nowrap">{{ \Illuminate\Support\Facades\Lang::has('tracking.payments.'.$order->payment_status) ? __('tracking.payments.'.$order->payment_status) : $order->payment_status }}</td>
                            <td class="bw-col-nowrap">
                                @if ($order->needs_attention)
                                    <span class="f16-status-pill is-suspended">{{ __('ui.common.attention') }}</span>
                                @endif
                                @if ($order->requires_financial_review)
                                    <span class="f16-status-pill is-pending">{{ __('ui.common.financial_review') }}</span>
                                @endif
                                @if (! $order->needs_attention && ! $order->requires_financial_review)
                                    —
                                @endif
                            </td>
                            <td class="bw-col-nowrap"><bdi dir="ltr">{{ $order->created_at?->timezone(config('app.business_timezone', 'Asia/Hebron'))->format('Y-m-d H:i') }}</bdi></td>
                            <td class="bw-col-nowrap">
                                <a class="bw-btn bw-btn--sm bw-btn--outline" href="{{ route('admin.orders.show', $order) }}">{{ __('catalog.view') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="bw-table-empty">{{ __('accounts.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $orders->links() }}
    </div>
</x-admin-layout>
