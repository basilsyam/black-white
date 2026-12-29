<x-admin-layout>
    <h2>{{ __('order.order') }} <bdi dir="ltr">{{ $order->order_number }}</bdi> (v{{ $order->version }})</h2>
    <p>{{ __('phone.reference') }}: <bdi dir="ltr">{{ $order->public_reference }}</bdi></p>

    @if ($order->needs_attention)
        <p role="alert">[!] {{ $order->attention_reason }}</p>
    @endif
    @can('payments.view')
        @if ($order->requires_financial_review)
            <p role="alert">[$] {{ $order->financial_review_reason }}</p>
        @endif
    @endcan

    <section class="admin-order-summary">
        <dl class="admin-order-dl">
            <div>
                <dt>{{ __('order.full_name') }}</dt>
                <dd><bdi dir="auto">{{ $order->customer_name }}</bdi> <small class="admin-optional">({{ $order->customer_audience }} · {{ $order->source }} · {{ strtoupper($order->language) }})</small></dd>
            </div>
            <div>
                <dt>{{ __('order.phone') }}</dt>
                <dd class="admin-order-phone">
                    <bdi dir="ltr">{{ $order->phone_display }}</bdi>
                    <span class="admin-order-phone__actions">
                        <a class="admin-button" href="https://wa.me/{{ ltrim($order->phone_normalized, '+') }}" target="_blank" rel="noopener noreferrer">{{ __('order.whatsapp_contact') }}</a>
                        <a class="admin-button" href="tel:{{ str_starts_with($order->phone_normalized, '+') ? $order->phone_normalized : '+'.$order->phone_normalized }}">{{ __('ui.common.call') }}</a>
                        <button type="button" data-copy-phone="{{ str_starts_with($order->phone_normalized, '+') ? $order->phone_normalized : '+'.$order->phone_normalized }}">{{ __('phone.copy') }}</button>
                    </span>
                </dd>
            </div>
            <div>
                <dt>{{ __('order.delivery_region') }}</dt>
                <dd>{{ $order->delivery_region_snapshot['name_'.app()->getLocale()] ?? $order->delivery_region_snapshot['name_en'] }}</dd>
            </div>
            <div>
                <dt>{{ __('order.address') }}</dt>
                <dd><bdi dir="auto">{{ $order->governorate }}, {{ $order->street }}, {{ $order->building_identifier }}</bdi></dd>
            </div>
            <div>
                <dt>{{ __('order.status') }}</dt>
                <dd>
                    <span class="promo-badge">{{ __("order.statuses.{$order->status}") }}</span>
                    <span class="promo-badge">{{ __('ui.common.payment_status') }}: {{ \Illuminate\Support\Facades\Lang::has('tracking.payments.'.$order->payment_status) ? __('tracking.payments.'.$order->payment_status) : $order->payment_status }}</span>
                </dd>
            </div>
            <div>
                <dt>{{ __('order.total') }}</dt>
                <dd>
                    <strong><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</bdi></strong>
                    @can('payments.view')
                        <small class="admin-optional">({{ __('ui.common.paid') }}: <bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->paid_amount_agorot) }} ILS</bdi>)</small>
                    @endcan
                </dd>
            </div>
            @if ($order->customer_notes)
                <div class="admin-order-dl__full">
                    <dt>{{ __('ui.common.customer_notes') }}</dt>
                    <dd><bdi dir="auto">{{ $order->customer_notes }}</bdi></dd>
                </div>
            @endif
            @if ($order->invoice)
                <div class="admin-order-dl__full">
                    <dt>{{ __('order.invoice.number') }}</dt>
                    <dd class="admin-order-phone">
                        <bdi dir="ltr">{{ $order->invoice->invoice_number }}</bdi>
                        <a class="admin-button" href="{{ route('admin.orders.invoice', $order) }}" target="_blank" rel="noopener">{{ __('order.invoice.print_button') }}</a>
                    </dd>
                </div>
            @endif
        </dl>
    </section>

    @can('orders.change_tracking')
        <section class="c01-admin-card">
            <details class="admin-order-accordion" @if($order->returnInquiries->isNotEmpty() || $errors->any()) open @endif>
                <summary><h3>{{ __('c01.inquiries') }} @if($order->returnInquiries->isNotEmpty())<span class="admin-optional">({{ $order->returnInquiries->count() }})</span>@endif</h3></summary>
                <div class="admin-order-accordion__body">
            @if (!$order->delivered_at)<p class="c01-guidance">{{ __('c01.delivery_unknown') }}</p>@endif
            <form class="c01-inquiry-form" method="post" action="{{ route('admin.orders.return_inquiries.store', $order) }}">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <label>{{ __('c01.request_type') }} <select name="request_type" required>@foreach (['return', 'exchange', 'defect', 'error'] as $type)<option value="{{ $type }}">{{ __('c01.types.'.$type) }}</option>@endforeach</select></label>
                <label>{{ __('promotional_offers.returns.reason_category') }}
                    <select name="reason_category">
                        @foreach (['change_of_mind', 'defect', 'store_error'] as $cat)
                            <option value="{{ $cat }}">{{ __('promotional_offers.returns.reason_categories.'.$cat) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('c01.reported_at') }} <input type="datetime-local" name="reported_at" value="{{ old('reported_at') }}" required></label>
                <label class="c01-full"><input type="checkbox" name="unopened_confirmed" value="1"> {{ __('promotional_offers.returns.unopened_confirmed') }}</label>
                <label class="c01-full">{{ __('c01.description') }} <textarea name="description" required maxlength="1000">{{ old('description') }}</textarea></label>
                <fieldset class="c01-full"><legend>{{ __('order.product') }}</legend>
                    @foreach ($order->items as $item)
                        <label><bdi dir="auto">{{ $item->product_name }} · {{ $item->variant_name }}</bdi> ({{ $item->quantity }})
                            <input type="number" name="items[{{ $item->id }}]" min="0" max="{{ $item->quantity }}" value="{{ old('items.'.$item->id, 0) }}" aria-label="{{ $item->product_name }} — {{ __('order.quantity') }}">
                        </label>
                        @if ($item->offer_id || $item->offer_snapshot || $item->promotional_offer_id || $item->promotional_offer_snapshot)<p class="c01-guidance">{{ __('c01.offer_warning') }}</p>@endif
                    @endforeach
                </fieldset>
                <div class="c01-full"><button type="submit">{{ __('c01.record_inquiry') }}</button></div>
            </form>
            @foreach ($order->returnInquiries as $inquiry)
                <article class="c01-inquiry">
                    <h4>{{ __('c01.types.'.$inquiry->request_type) }} — {{ __('c01.'.$inquiry->status) }}</h4>
                    <p>{{ __('promotional_offers.returns.reason_category') }}: {{ __('promotional_offers.returns.reason_categories.'.($inquiry->reason_category ?? 'change_of_mind')) }} · {{ __('promotional_offers.returns.shipping_bearer_label') }}: {{ __('promotional_offers.returns.shipping_bearers.'.($inquiry->shipping_bearer ?? 'customer')) }}</p>
                    @if ($inquiry->gift_handling_note)
                        <p class="c01-guidance">{{ $inquiry->gift_handling_note }}</p>
                    @endif
                    <p>{{ __('c01.reported_at') }}: {{ $inquiry->reported_at->timezone('Asia/Hebron')->format('Y-m-d H:i') }} · {{ __('c01.recorded_at') }}: {{ $inquiry->recorded_at->timezone('Asia/Hebron')->format('Y-m-d H:i') }} ({{ $inquiry->recorder?->name }})</p>
                    <p>{{ $inquiry->description }}</p>
                    <ul>@foreach ($inquiry->items as $line)<li><bdi dir="auto">{{ $line->orderItem?->product_name }}</bdi> × {{ $line->quantity }} @if ($line->orderItem?->offer_id || $line->orderItem?->offer_snapshot || $line->orderItem?->promotional_offer_id || $line->orderItem?->promotional_offer_snapshot) — {{ __('c01.offer_warning') }} @endif @if ($line->received_quantity > 0) · ({{ __('promotional_offers.returns.resalable_qty') }}: {{ $line->resalable_quantity }}, {{ __('promotional_offers.returns.damaged_qty') }}: {{ $line->damaged_quantity }}) @endif @if ($line->replacement_status === 'awaiting_customer_agreement') · {{ __('promotional_offers.returns.replacement_status_awaiting') }} @elseif ($line->replacement_status === 'fulfilled') · {{ __('promotional_offers.returns.replacement_status_fulfilled') }} ({{ $line->replacement_quantity }}) @endif</li>@endforeach</ul>
                    @if ($order->delivered_at)
                        @if (\App\Support\ReturnPolicyGuidance::late($order->delivered_at, $inquiry->reported_at, $inquiry->request_type, $inquiry->reason_category))<p class="c01-guidance">{{ __(in_array($inquiry->request_type, ['defect', 'error'], true) || $inquiry->reason_category === 'defect' ? 'c01.late_defect' : 'c01.late_return') }}</p>@endif
                    @else <p class="c01-guidance">{{ __('c01.delivery_unknown') }}</p> @endif
                    @if ($inquiry->decided_at)<p>{{ __('c01.decision') }}: {{ $inquiry->decider?->name }} · {{ $inquiry->decided_at->timezone('Asia/Hebron')->format('Y-m-d H:i') }} · {{ $inquiry->decision_reason }}</p>@endif
                    @if ($inquiry->status === 'pending')
                        <form method="post" action="{{ route('admin.return_inquiries.decide', $inquiry) }}">
                            @csrf
                            <label>{{ __('c01.decision') }} <select name="decision" required><option value="approved">{{ __('c01.approved') }}</option><option value="rejected">{{ __('c01.rejected') }}</option></select></label>
                            <label>{{ __('c01.reason') }} <input name="reason" required minlength="3" maxlength="1000"></label>
                            <button type="submit">{{ __('order.save') }}</button>
                        </form>
                    @endif
                    @if ($inquiry->status === 'approved')
                        @can('stock.review_returns')
                            @if ($inquiry->items->contains(fn ($l) => $l->received_quantity < $l->quantity))
                                <form method="post" action="{{ route('admin.return_inquiries.inspect', $inquiry) }}" class="c01-subform">
                                    @csrf
                                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                    <h5>{{ __('promotional_offers.returns.inspection_title') }}</h5>
                                    <label>{{ __('promotional_offers.returns.received_at') }} <input type="datetime-local" name="received_at" required></label>
                                    <label>{{ __('promotional_offers.returns.inspection_notes') }} <input name="inspection_notes" required minlength="3" maxlength="1000"></label>
                                    @foreach ($inquiry->items as $line)
                                        @php $rem = max(0, $line->quantity - $line->received_quantity); @endphp
                                        @if ($rem > 0)
                                            <fieldset>
                                                <legend><bdi dir="auto">{{ $line->orderItem?->product_name }}</bdi> ({{ $rem }})</legend>
                                                <label>{{ __('promotional_offers.returns.resalable_qty') }} <input type="number" name="items[{{ $line->id }}][resalable_quantity]" min="0" max="{{ $rem }}" value="0"></label>
                                                <label>{{ __('promotional_offers.returns.damaged_qty') }} <input type="number" name="items[{{ $line->id }}][damaged_quantity]" min="0" max="{{ $rem }}" value="0"></label>
                                            </fieldset>
                                        @endif
                                    @endforeach
                                    <button type="submit">{{ __('promotional_offers.returns.record_inspection') }}</button>
                                </form>
                            @endif
                        @endcan
                        @can('orders.edit_lines')
                            @if (in_array($inquiry->request_type, ['exchange', 'defect', 'error'], true))
                                @foreach ($inquiry->items as $line)
                                    @if ($line->replacement_status !== 'fulfilled')
                                        <form method="post" action="{{ route('admin.return_inquiries.replacement', [$inquiry, $line]) }}" class="c01-subform">
                                            @csrf
                                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                            <h5>{{ __('promotional_offers.returns.replacement_title') }}: <bdi dir="auto">{{ $line->orderItem?->product_name }}</bdi></h5>
                                            <label>{{ __('promotional_offers.returns.replacement_qty') }} <input type="number" name="quantity" min="1" max="{{ $line->quantity }}" value="{{ $line->quantity }}"></label>
                                            <label>{{ __('promotional_offers.returns.replacement_variant_id') }} <input type="number" name="replacement_variant_id" min="1" value="{{ $line->replacement_variant_id }}"></label>
                                            <label>{{ __('promotional_offers.returns.replacement_notes') }} <input name="notes" required minlength="3" maxlength="1000"></label>
                                            <button type="submit">{{ __('promotional_offers.returns.fulfill_replacement') }}</button>
                                        </form>
                                    @endif
                                @endforeach
                            @endif
                        @endcan
                        @can('refunds.request')
                            @if ($inquiry->refund_review_id === null && $order->paid_amount_agorot > $order->refunded_amount_agorot)
                                <form method="post" action="{{ route('admin.return_inquiries.refund_review', $inquiry) }}" class="c01-subform">
                                    @csrf
                                    <h5>{{ __('promotional_offers.returns.escalate_refund_title') }}</h5>
                                    <label>{{ __('promotional_offers.returns.agreed_refund_amount') }} <input type="number" step="0.01" min="0.01" name="agreed_refund_amount" required></label>
                                    <label>{{ __('promotional_offers.returns.refund_reason') }} <input name="reason" required minlength="3" maxlength="1000"></label>
                                    <button type="submit">{{ __('promotional_offers.returns.escalate_refund_btn') }}</button>
                                </form>
                            @endif
                        @endcan
                    @endif
                </article>
            @endforeach
            <p class="c01-guidance">{{ __('c01.refund_reminder') }}</p>
                </div>
            </details>
        </section>
    @endcan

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
                        <td>
                            <bdi dir="auto">{{ $item->product_name }}</bdi>
                            @if ($item->isGift())
                                <strong>({{ __('promotional_offers.cart.gift_badge') }})</strong>
                            @endif
                        </td>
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
