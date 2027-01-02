@props(['items', 'paginator', 'selectedFilter', 'perPage' => 12])
@if($items->isEmpty())
    <p class="f08-empty">{{ __('f08.price.empty') }}</p>
@else
    <div class="f08-grid">
        @foreach($items as $item)
            @include('components.product-card', ['item' => $item, 'homeOffer' => false, 'maxPriceAgorot' => $selectedFilter->threshold_agorot, 'minPriceAgorot' => $selectedFilter->minimum_agorot ?? 0])
        @endforeach
    </div>
    <x-home-pagination :paginator="$paginator" section="f10" :params="['f10_filter' => $selectedFilter->id]" />
@endif
