<x-admin-layout>
    <h2>{{ __('order.order') }} <bdi dir="ltr">{{ $order->order_number }}</bdi> (v{{ $order->version }})</h2>

    @if ($order->needs_attention)
        <p role="alert">[!] {{ $order->attention_reason }}</p>
    @endif
    @if ($order->requires_financial_review)
        <p role="alert">[$] {{ $order->financial_review_reason }}</p>
    @endif

    <section>
        <p>{{ __('order.full_name') }}: <bdi dir="auto">{{ $order->customer_name }}</bdi> ({{ $order->customer_audience }}, {{ $order->source }}, {{ $order->language }})</p>
        <p>
            {{ __('order.phone') }}: <bdi dir="ltr">{{ $order->phone_display }}</bdi>
            | <a href="https://wa.me/{{ $order->phone_normalized }}" target="_blank" rel="noopener">{{ __('order.whatsapp_contact') }}</a>
            | <a href="tel:+{{ $order->phone_normalized }}">{{ __('ui.common.call') }}</a>
        </p>
        <p>{{ __('order.delivery_region') }}: {{ $order->delivery_region_snapshot['name_'.app()->getLocale()] ?? $order->delivery_region_snapshot['name_en'] }}</p>
        <p>{{ __('order.address') }}: <bdi dir="auto">{{ $order->governorate }}, {{ $order->street }}, {{ $order->building_identifier }}</bdi></p>
        <p>{{ __('order.status') }}: {{ __("order.statuses.{$order->status}") }} | {{ __('ui.common.payment_status') }}: {{ $order->payment_status }}</p>
        <p>
            {{ __('order.total') }}: {{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS
            ({{ __('ui.common.paid') }}: {{ \App\Support\Money::fromAgorot($order->paid_amount_agorot) }} ILS)
        </p>
        @if ($order->customer_notes)
            <p>{{ __('ui.common.customer_notes') }}: <bdi dir="auto">{{ $order->customer_notes }}</bdi></p>
        @endif
    </section>

    <section>
        <h3>{{ __('order.product') }}</h3>
        <table>
            <thead>
                <tr>
                    <th>{{ __('order.product') }}</th>
                    <th>{{ __('order.variant') }}</th>
                    <th>{{ __('ui.common.sku') }}</th>
                    <th>{{ __('order.quantity') }}</th>
                    <th>{{ __('ui.common.confirmed_quantity') }}</th>
                    <th>{{ __('ui.common.unit_price') }}</th>
                    <th>{{ __('order.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td><bdi dir="auto">{{ $item->product_name }}</bdi></td>
                        <td><bdi dir="auto">{{ $item->variant_name }}</bdi></td>
                        <td><bdi dir="ltr">{{ $item->sku }}</bdi></td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->confirmed_quantity }}</td>
                        <td>
                            {{ \App\Support\Money::fromAgorot($item->final_unit_price_agorot) }} ILS
                            @if ($item->is_manual_price)[{{ __('ui.common.manual') }}: {{ $item->manual_price_reason }}]@endif
                        </td>
                        <td>{{ \App\Support\Money::fromAgorot($item->final_line_total_agorot) }} ILS</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    @can('orders.confirm')
        @if (in_array($order->status, ['new', 'contacted', 'awaiting_response'], true))
            <form method="post" action="{{ route('admin.orders.confirm', $order) }}">
                @csrf
                <input type="hidden" name="version" value="{{ $order->version }}">
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input name="note" placeholder="{{ __('order.workflow.add_note') }}" aria-label="{{ __('order.workflow.add_note') }}">
                <button type="submit">{{ __('order.workflow.confirm_order') }}</button>
            </form>
        @endif
    @endcan

    @can('orders.change_tracking')
        <form method="post" action="{{ route('admin.orders.transition', $order) }}">
            @csrf
            <input type="hidden" name="version" value="{{ $order->version }}">
            <select name="status" aria-label="{{ __('order.status') }}">
                @foreach ($statuses as $st)
                    <option value="{{ $st->code }}" @selected($order->status === $st->code)>{{ $st->localized('name') }}</option>
                @endforeach
            </select>
            <input name="reason" placeholder="{{ __('ui.common.reason') }}" aria-label="{{ __('ui.common.reason') }}">
            <button type="submit">{{ __('order.save') }}</button>
        </form>

        <form method="post" action="{{ route('admin.orders.contact', $order) }}">
            @csrf
            <input type="hidden" name="version" value="{{ $order->version }}">
            <select name="contact_status" aria-label="{{ __('order.workflow.record_contact') }}">
                @foreach (['contacted', 'no_response', 'awaiting_response', 'changes_requested', 'no_agreement'] as $cs)
                    <option value="{{ $cs }}">{{ __("ui.common.{$cs}") }}</option>
                @endforeach
            </select>
            <input name="note" placeholder="{{ __('ui.common.contact_note') }}" aria-label="{{ __('ui.common.contact_note') }}">
            <input name="reason" placeholder="{{ __('ui.common.reason_if_no_agreement') }}" aria-label="{{ __('ui.common.reason_if_no_agreement') }}">
            <button type="submit">{{ __('order.workflow.record_contact') }}</button>
        </form>
    @endcan

    @can('orders.cancel')
        @if (! in_array($order->status, ['canceled', 'no_agreement'], true))
            <form method="post" action="{{ route('admin.orders.cancel', $order) }}">
                @csrf
                <input type="hidden" name="version" value="{{ $order->version }}">
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input name="reason" required placeholder="{{ __('ui.common.cancellation_reason') }}" aria-label="{{ __('ui.common.cancellation_reason') }}">
                @foreach ($order->items as $item)
                    @if ($item->confirmed_quantity > 0)
                        <div>
                            <span><bdi dir="auto">{{ $item->product_name }}</bdi> (<bdi dir="auto">{{ $item->variant_name }}</bdi>) — {{ __('ui.common.deducted') }}: {{ $item->confirmed_quantity }}</span>
                            <input type="number" name="restoration_quantities[{{ $item->id }}]" value="{{ $item->confirmed_quantity }}" min="0" max="{{ $item->confirmed_quantity }}" aria-label="{{ $item->product_name }} — {{ __('order.quantity') }}">
                            <input name="discrepancy_reasons[{{ $item->id }}]" placeholder="{{ __('ui.common.discrepancy_reason') }}" aria-label="{{ __('ui.common.discrepancy_reason') }}">
                        </div>
                    @endif
                @endforeach
                <button type="submit">{{ __('order.workflow.cancel_order') }}</button>
            </form>
        @endif
    @endcan

    @can('orders.reverse_status')
        @if (in_array($order->status, ['canceled', 'no_agreement'], true))
            <form method="post" action="{{ route('admin.orders.reconfirm', $order) }}">
                @csrf
                <input type="hidden" name="version" value="{{ $order->version }}">
                <input name="reason" required placeholder="{{ __('ui.common.reconfirmation_reason') }}" aria-label="{{ __('ui.common.reconfirmation_reason') }}">
                @if ($order->merchandise_coupon_discount_agorot + $order->delivery_coupon_discount_agorot > 0)
                    <label><input type="checkbox" name="drop_released_coupons" value="1" required>
                        {{ __('corrections.review_reconfirmation') }}
                    </label>
                @endif
                <button type="submit">{{ __('order.workflow.reconfirm_order') }}</button>
            </form>
        @endif
    @endcan

    @can('refunds.request')
        <form method="post" action="{{ route('admin.orders.financial_review', $order) }}">
            @csrf
            <input type="hidden" name="version" value="{{ $order->version }}">
            <input name="reason" required placeholder="{{ __('ui.common.financial_review_reason') }}" aria-label="{{ __('ui.common.financial_review_reason') }}">
            <button type="submit">{{ __('order.workflow.request_financial_review') }}</button>
        </form>
    @endcan

    <section>
        <h3>{{ __('ui.common.internal_notes') }}</h3>
        <form method="post" action="{{ route('admin.orders.notes.store', $order) }}">
            @csrf
            <textarea name="note" required aria-label="{{ __('ui.common.internal_notes') }}"></textarea>
            <button type="submit">{{ __('order.workflow.add_note') }}</button>
        </form>
        <ul>
            @foreach ($order->notes as $note)
                <li>{{ $note->note }} — {{ $note->author?->name }} ({{ $note->created_at }})</li>
            @endforeach
        </ul>
    </section>

    <section>
        <h3>{{ __('ui.common.inventory_movements') }}</h3>
        <ul>
            @foreach ($order->inventoryMovements as $mv)
                <li>{{ $mv->movement_type }} | {{ $mv->variant?->sku }} | {{ $mv->quantity_change }} | {{ $mv->reason }} ({{ $mv->created_at }})</li>
            @endforeach
        </ul>
    </section>

    <section>
        <h3>{{ __('ui.common.history') }}</h3>
        <ul>
            @foreach ($order->histories as $h)
                <li>[v{{ $h->order_revision }}] {{ $h->action }} ({{ $h->status_label ?? $h->status }}) — {{ $h->actor?->name ?? __('ui.common.system') }} {{ $h->reason ? "— {$h->reason}" : '' }} ({{ $h->created_at }})</li>
            @endforeach
        </ul>
    </section>

    @can('payments.view')
        <section>
            <h3>{{ __('financial.payments') }} &amp; {{ __('financial.refunds') }}</h3>
            <p>
                {{ __('ui.common.total') }}: {{ \App\Support\Money::fromAgorot($financialSummary['order_total_agorot']) }} ILS |
                {{ __('ui.common.gross_received') }}: {{ \App\Support\Money::fromAgorot($financialSummary['gross_received_agorot']) }} ILS |
                {{ __('ui.common.refunded') }}: {{ \App\Support\Money::fromAgorot($financialSummary['refunded_agorot']) }} ILS |
                {{ __('ui.common.net_received') }}: {{ \App\Support\Money::fromAgorot($financialSummary['net_received_agorot']) }} ILS |
                {{ __('ui.common.outstanding') }}: {{ \App\Support\Money::fromAgorot($financialSummary['outstanding_agorot']) }} ILS |
                {{ __('ui.common.excess') }}: {{ \App\Support\Money::fromAgorot($financialSummary['excess_agorot']) }} ILS |
                {{ __('ui.common.derived_status') }}: {{ $financialSummary['derived_payment_status'] }}
            </p>

            @can('payments.record')
                <form method="post" action="{{ route('admin.orders.payments.store', $order) }}">
                    @csrf
                    <input type="hidden" name="financial_version" value="{{ $order->financial_version }}">
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <select name="method" required>
                        <option value="cash">{{ __('financial.methods.cash') }}</option>
                        <option value="transfer">{{ __('financial.methods.transfer') }}</option>
                    </select>
                    <select name="transfer_account_id">
                        <option value="">—</option>
                        @foreach ($transferAccounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->internal_name }} ({{ $acc->bank_name }})</option>
                        @endforeach
                    </select>
                    <input name="amount" value="{{ \App\Support\Money::fromAgorot($financialSummary['outstanding_agorot']) }}" required>
                    <input name="external_reference" placeholder="{{ __('ui.common.reference') }}">
                    <label><input type="checkbox" name="excess_acknowledged" value="1"> {{ __('ui.common.acknowledge_excess') }}</label>
                    <button type="submit">{{ __('financial.record_payment') }}</button>
                </form>
            @endcan

            <ul>
                @foreach ($order->payments as $p)
                    <li>
                        <bdi dir="ltr">{{ $p->payment_reference }}</bdi> — {{ \App\Support\Money::fromAgorot($p->amount_agorot) }} ILS ({{ $p->method }}, {{ $p->status }})
                        @if ($p->status === 'valid')
                            @can('payments.void')
                                <form method="post" action="{{ route('admin.payments.void', $p) }}">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $p->version }}">
                                    <input name="reason" required placeholder="{{ __('ui.common.void_reason') }}">
                                    <button type="submit">{{ __('ui.common.void') }}</button>
                                </form>
                            @endcan
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endcan
</x-admin-layout>
