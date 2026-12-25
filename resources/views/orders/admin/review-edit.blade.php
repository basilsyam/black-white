<x-admin-layout>
    <p>{{ __('corrections.review_edit') }}</p>
    <dl>
        <dt>{{ __('corrections.previous_total') }}</dt>
        <dd><bdi>{{ \App\Support\Money::fromAgorot($before['final_total_agorot']) }} ₪</bdi></dd>
        <dt>{{ __('corrections.new_total') }}</dt>
        <dd><bdi>{{ \App\Support\Money::fromAgorot($after['final_total_agorot']) }} ₪</bdi></dd>
        @if (($before['promotional_offer_discount_agorot'] ?? 0) !== ($after['promotional_offer_discount_agorot'] ?? 0))
            <dt>{{ __('promotional_offers.cart.previous_promo_discount') }}</dt>
            <dd><bdi>{{ \App\Support\Money::fromAgorot((int) ($before['promotional_offer_discount_agorot'] ?? 0)) }} ₪</bdi></dd>
            <dt>{{ __('promotional_offers.cart.new_promo_discount') }}</dt>
            <dd><bdi>{{ \App\Support\Money::fromAgorot((int) ($after['promotional_offer_discount_agorot'] ?? 0)) }} ₪</bdi></dd>
        @endif
        @if (($before['gift_units_count'] ?? 0) !== ($after['gift_units_count'] ?? 0))
            <dt>{{ __('promotional_offers.cart.previous_gift_units') }}</dt>
            <dd><bdi>{{ (int) ($before['gift_units_count'] ?? 0) }}</bdi></dd>
            <dt>{{ __('promotional_offers.cart.new_gift_units') }}</dt>
            <dd><bdi>{{ (int) ($after['gift_units_count'] ?? 0) }}</bdi></dd>
        @endif
    </dl>
    <form method="post" action="{{ $formAction }}">
        @csrf
        @method('PATCH')
        <input name="confirmation_token" type="hidden" value="{{ $confirmation_token }}">
        @foreach (\Illuminate\Support\Arr::dot($formData) as $key => $value)
            @if (is_scalar($value) || $value === null)
                @php($segments = explode('.', $key))
                <input type="hidden" name="{{ array_shift($segments).($segments ? '['.implode('][', $segments).']' : '') }}" value="{{ $value }}">
            @endif
        @endforeach
        <button type="submit">{{ __('corrections.approve_edit') }}</button>
        <a href="{{ route('admin.orders.show', $order) }}">{{ __('corrections.return_to_order') }}</a>
    </form>
</x-admin-layout>
