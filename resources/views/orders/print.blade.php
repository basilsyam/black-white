<x-layout :title="__('tracking.print')">
    <article class="order-track order-print">
        <h1>{{ __('tracking.print') }}</h1>
        <p>{{ __('order.order_number') }}: <bdi dir="ltr">{{ $order->public_reference }}</bdi></p>
        <p>{{ __('order.status') }}: {{ \App\Models\OrderStatus::labelFor($order->status) }}</p>
        <p>{{ __('ui.common.payment_status') }}: {{ __('tracking.payments.'.$order->payment_status) }}</p>
        <ul>@foreach ($order->items as $item)<li><bdi dir="auto">{{ $item->product_name }} · {{ $item->variant_name }}</bdi> × {{ $item->quantity }}</li>@endforeach</ul>
        <p>{{ __('order.total') }}: {{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</p>
        <button type="button" onclick="window.print()">{{ __('tracking.print') }}</button>
    </article>
</x-layout>
