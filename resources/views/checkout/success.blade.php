<x-layout :title="__('order.order_submitted')">
    <section>
        <h1>{{ __('order.order_submitted') }}</h1>
        <p>{{ __('order.order_number') }}: <bdi dir="ltr">{{ $order->order_number }}</bdi></p>
        <p>{{ __('order.accepted_total') }}: {{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} ILS</p>
        <p>{{ __('order.sales_will_contact') }}</p>
        <p>{{ __('order.whatsapp_not_confirmed') }}</p>
    </section>
</x-layout>
