<x-layout :title="__('order.order_confirmed_banner')">
    <section class="order-receipt">
        <div class="order-receipt__mark" aria-hidden="true">✓</div>
        <h1>{{ __('order.order_confirmed_banner') }}</h1>
        @if ($order->status === 'new')
            <p role="status">{{ __('shipping.awaiting_confirmation') }}</p>
        @endif
        <p>{{ __('order.order_number') }}: <bdi dir="ltr">{{ $order->public_reference }}</bdi>
            <button type="button" data-copy-phone="{{ $order->public_reference }}">{{ __('phone.copy') }}</button>
        </p>
        @if ($order->invoice)
            <p>{{ __('order.invoice.number') }}: <bdi dir="ltr">{{ $order->invoice->invoice_number }}</bdi></p>
        @endif
        @if (!empty($invoiceUrl))
            <p><a class="f15-btn-primary" href="{{ $invoiceUrl }}" target="_blank" rel="noopener">{{ __('order.invoice.print_button') }}</a></p>
        @endif
        <ul class="order-receipt__items">
            @foreach ($order->items as $item)
                <li>
                    <bdi dir="auto">{{ $item->product_name }} · {{ $item->variant_name }}</bdi> × {{ $item->quantity }}
                    @if ($item->isGift())
                        <strong>({{ __('promotional_offers.cart.gift_badge') }} — {{ __('promotional_offers.cart.free_price') }})</strong>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($order->payment_method)<p>{{ __('phone.payment_method') }}: {{ __('phone.payment_methods.'.$order->payment_method) }}</p>@endif
        <p>{{ __('ui.common.payment_status') }}: {{ __('tracking.payments.'.$order->payment_status) }}</p>
        <dl>
            <dt>{{ __('phone.subtotal') }}</dt><dd>{{ \App\Support\Money::fromAgorot($order->original_merchandise_agorot) }} ILS</dd>
            <dt>{{ __('phone.discount') }}</dt><dd>{{ \App\Support\Money::fromAgorot($order->offer_discount_agorot + $order->promotional_offer_discount_agorot + $order->merchandise_coupon_discount_agorot + $order->delivery_coupon_discount_agorot) }} ILS</dd>
            <dt>{{ __('phone.delivery') }}</dt><dd>{{ \App\Support\Money::fromAgorot($order->delivery_fee_agorot) }} ILS</dd>
        </dl>
        <p class="order-receipt__total">{{ __('order.accepted_total') }}: <bdi>{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</bdi></p>
        <p>{{ __('order.sales_will_contact') }}</p>
        <nav class="order-receipt__actions">
        <a href="{{ route('orders.track') }}">{{ __('phone.track_title') }}</a>
        <a href="{{ route('catalog.index') }}">{{ __('catalog.all_products') }}</a>
        </nav>
    </section>
</x-layout>
