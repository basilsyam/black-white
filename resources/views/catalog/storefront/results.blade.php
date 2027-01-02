@if(isset($promotionalOffers) && $promotionalOffers->isNotEmpty())
    <section class="po-page" aria-label="{{ __('catalog.offers') }}">
        <div class="po-grid">@foreach($promotionalOffers as $offer)<x-promotional-offer-card :offer="$offer" />@endforeach</div>
        {{ $promotionalOffers->links() }}
    </section>
@endif
<p class="f05-count" aria-live="polite">{{ trans_choice('f07.products_count', $products->total(), ['count' => $products->total()]) }}</p>
<div class="f05-grid">
    @forelse($products as $product)
        @include('components.product-card', ['item' => $catalogService->presentProduct($product, $audience), 'homeOffer' => false, 'maxPriceAgorot' => null])
    @empty
        <p class="f05-empty">{{ ($collection ?? null) === 'offers' ? __('f07.empty') : ($labels['empty'] ?? __('media.search_empty')) }} <a href="{{ route('catalog.index') }}">{{ __('catalog.all_products') }}</a></p>
    @endforelse
</div>
<div class="f05-pagination">{{ $products->links() }}</div>
