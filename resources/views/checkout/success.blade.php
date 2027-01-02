<x-layout :title="__('order.order_confirmed_banner')">
    <section class="order-receipt" style="max-width: 920px; margin: 1.25rem auto; padding: 1.25rem; border: 1px solid var(--f01-border, #e2ddd5); border-radius: 14px; background: var(--f01-bg, #fff);">
        <header style="display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; padding-bottom:.85rem; border-bottom:1px solid var(--f01-border, #e2ddd5); margin-bottom:1rem;">
            <div style="display:flex; align-items:center; gap:.65rem;">
                <span class="order-receipt__mark" aria-hidden="true" style="width:36px; height:36px; border-radius:50%; display:inline-grid; place-items:center; background:var(--f01-gold, #b58946); color:#fff; font-weight:700;">✓</span>
                <div>
                    <h1 style="margin:0; font-size:1.25rem;">{{ __('order.order_confirmed_banner') }}</h1>
                    @if ($order->status === 'new')
                        <p role="status" style="margin:.15rem 0 0; font-size:.86rem; color:var(--f01-muted, #666);">{{ __('shipping.awaiting_confirmation') }}</p>
                    @endif
                </div>
            </div>
            <div style="display:flex; gap:.5rem; align-items:center; flex-wrap:wrap;">
                <span style="font-size:.9rem;">{{ __('order.order_number') }}: <strong dir="ltr">{{ $order->public_reference }}</strong></span>
                <button type="button" class="f15-btn-secondary" style="padding:.25rem .6rem; font-size:.82rem;" data-copy-phone="{{ $order->public_reference }}">{{ __('phone.copy') }}</button>
                @if (!empty($invoiceUrl))
                    <a class="f15-btn-primary" style="padding:.35rem .85rem; font-size:.86rem;" href="{{ $invoiceUrl }}" target="_blank" rel="noopener">{{ __('order.invoice.print_button') }}</a>
                @endif
            </div>
        </header>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:1rem; align-items:start;">
            <div>
                <ul class="order-receipt__items" style="margin:0; padding:0; list-style:none; display:grid; gap:.45rem;">
                    @foreach ($order->items as $item)
                        <li style="display:flex; justify-content:space-between; gap:.5rem; padding:.45rem .6rem; border:1px solid var(--f01-border, #e2ddd5); border-radius:8px; font-size:.9rem;">
                            <span>
                                <bdi dir="auto">{{ $item->product_name }} · {{ $item->variant_name }}</bdi> × {{ $item->quantity }}
                                @if ($item->isGift())
                                    <strong>({{ __('promotional_offers.cart.gift_badge') }} — {{ __('promotional_offers.cart.free_price') }})</strong>
                                @endif
                            </span>
                            <bdi dir="ltr" style="white-space:nowrap; font-weight:600;">{{ \App\Support\Money::fromAgorot($item->final_line_total_agorot) }} ₪</bdi>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div style="padding:.85rem 1rem; border:1px solid var(--f01-border, #e2ddd5); border-radius:10px; display:grid; gap:.45rem; font-size:.9rem;">
                @if ($order->invoice)
                    <div style="display:flex; justify-content:space-between;"><span>{{ __('order.invoice.number') }}</span><bdi dir="ltr">{{ $order->invoice->invoice_number }}</bdi></div>
                @endif
                @if($order->payment_method)
                    <div style="display:flex; justify-content:space-between;"><span>{{ __('phone.payment_method') }}</span><span>{{ __('phone.payment_methods.'.$order->payment_method) }}</span></div>
                @endif
                <div style="display:flex; justify-content:space-between;"><span>{{ __('ui.common.payment_status') }}</span><span>{{ __('tracking.payments.'.$order->payment_status) }}</span></div>
                <hr style="border:0; border-top:1px solid var(--f01-border, #e2ddd5); margin:.25rem 0;">
                <div style="display:flex; justify-content:space-between;"><span>{{ __('phone.subtotal') }}</span><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->original_merchandise_agorot) }} ₪</bdi></div>
                <div style="display:flex; justify-content:space-between;"><span>{{ __('phone.discount') }}</span><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->offer_discount_agorot + $order->promotional_offer_discount_agorot + $order->merchandise_coupon_discount_agorot + $order->delivery_coupon_discount_agorot) }} ₪</bdi></div>
                <div style="display:flex; justify-content:space-between;"><span>{{ __('phone.delivery') }}</span><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->delivery_fee_agorot) }} ₪</bdi></div>
                <div style="display:flex; justify-content:space-between; font-size:1.05rem; font-weight:700; color:var(--f01-gold, #b58946); padding-top:.35rem; border-top:1px solid var(--f01-border, #e2ddd5);">
                    <span>{{ __('order.accepted_total') }}</span>
                    <bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ₪</bdi>
                </div>
            </div>
        </div>

        <footer style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.75rem; margin-top:1rem; padding-top:.85rem; border-top:1px solid var(--f01-border, #e2ddd5);">
            <p style="margin:0; font-size:.86rem; color:var(--f01-muted, #666);">{{ __('order.sales_will_contact') }}</p>
            <nav class="order-receipt__actions" style="display:flex; gap:.6rem; flex-wrap:wrap;">
                <a class="f15-btn-primary" href="{{ route('orders.track') }}">{{ __('phone.track_title') }}</a>
                <a class="f15-btn-secondary" href="{{ route('catalog.index') }}">{{ __('catalog.all_products') }}</a>
            </nav>
        </footer>
    </section>
</x-layout>
