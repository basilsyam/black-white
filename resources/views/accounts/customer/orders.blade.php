<x-f16-account-shell :title="__('f16.orders.title')" active-tab="orders" :partial="$partial ?? false">
    <header class="f16-section-header">
        <h1>{{ __('f16.orders.title') }}</h1>
        <p class="f15-subtitle">{{ __('f16.orders.subtitle') }}</p>
    </header>

    <div class="f16-filter-pills" role="tablist" aria-label="{{ __('f16.orders.title') }}">
        @foreach (['all', 'current', 'completed', 'cancelled'] as $key)
            <a href="{{ route('account.orders', ['filter' => $key]) }}"
                data-f16-filter
                @class(['f16-pill', 'is-active' => $filter === $key])
                @if($filter === $key) aria-current="page" @endif>
                {{ __('f16.orders.filters.'.$key) }} ({{ $counts[$key] }})
            </a>
        @endforeach
    </div>

    @if ($orders->isEmpty())
        <div class="f16-box f16-empty">
            <p>{{ __('f16.orders.empty') }}</p>
            <a class="f15-btn-primary" href="{{ route('catalog.index') }}">{{ __('f16.overview.shop_now') }}</a>
        </div>
    @else
        <div class="f16-orders-list">
            @foreach ($orders as $order)
                @php($firstItem = $order->items->first())
                @php($thumb = $firstItem ? ($productThumbs[$firstItem->product_id] ?? null) : null)
                <article class="f16-order-card">
                    <div class="f16-order-card-body">
                        @if ($thumb)
                            <img class="f16-order-thumb" src="{{ $thumb }}" alt="" width="64" height="64" loading="lazy">
                        @endif
                        <div class="f16-order-info">
                            <span class="f16-badge f16-badge-{{ $order->status }}">{{ \App\Models\OrderStatus::labelFor($order->status) }}</span>
                            <h2 class="f16-order-ref">{{ __('f16.orders.reference') }}: <bdi dir="ltr">{{ $order->public_reference }}</bdi></h2>
                            <p class="f16-meta">{{ __('f16.orders.date') }}: <bdi dir="ltr">{{ $order->submitted_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi></p>
                            <p class="f16-amount">{{ __('f16.orders.total') }}: <strong><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} {{ __('ui.currency') }}</bdi></strong></p>
                        </div>
                    </div>
                    <div class="f16-order-actions">
                        <a class="f15-btn-primary" href="{{ route('account.orders.show', $order) }}">{{ __('f16.orders.view_details') }}</a>
                        @if ($order->invoice)
                            <a class="f15-btn-secondary" href="{{ route('account.orders.invoice', $order) }}" target="_blank" rel="noopener">{{ __('order.invoice.print_button') }}</a>
                        @endif
                        <form method="post" action="{{ route('account.orders.reorder', $order) }}" data-f16-reorder
                            data-w-unavailable="{{ __('f16.orders.warnings.unavailable') }}"
                            data-w-out_of_stock="{{ __('f16.orders.warnings.out_of_stock') }}"
                            data-w-perfume_cap_exceeded="{{ __('f16.orders.warnings.perfume_cap_exceeded') }}"
                            data-w-stock_adjusted="{{ __('f16.orders.warnings.stock_adjusted') }}"
                            data-w-price_changed="{{ __('f16.orders.warnings.price_changed') }}">
                            @csrf
                            <button type="submit" class="f15-btn-secondary">{{ __('f16.orders.reorder') }}</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="f16-pagination" data-f16-pagination>
            {{ $orders->links() }}
        </div>
    @endif
</x-f16-account-shell>
