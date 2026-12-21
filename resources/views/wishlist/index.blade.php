<x-layout :title="__('order.wishlist')">
    <section data-wishlist-page
        data-csrf="{{ csrf_token() }}"
        data-cart-url="{{ route('cart.index') }}"
        data-add-text="{{ __('order.add_to_cart') }}"
        data-remove-text="{{ __('ui.common.remove') }}"
    >
        <h1>{{ __('order.wishlist') }}</h1>
        <p data-wishlist-empty>{{ __('order.wishlist_empty') }}</p>
        <div data-wishlist-items></div>
    </section>
</x-layout>
