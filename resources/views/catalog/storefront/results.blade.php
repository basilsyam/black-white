<p class="f05-count" aria-live="polite">{{ $products->total() }} {{ $labels['results'] ?? __('catalog.all_products') }}</p>
<div class="f05-grid">
    @forelse($products as $product)
        <x-product-card :item="$catalogService->presentProduct($product, $audience)" />
    @empty
        <p class="f05-empty">{{ ($collection ?? null) === 'offers' ? __('f07.empty') : ($labels['empty'] ?? __('media.search_empty')) }} <a href="{{ route('catalog.index') }}">{{ __('catalog.all_products') }}</a></p>
    @endforelse
</div>
<div class="f05-pagination">{{ $products->links() }}</div>
