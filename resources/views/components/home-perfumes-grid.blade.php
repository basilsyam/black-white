@props(['items', 'paginator', 'gender' => 'men', 'perPage' => 12])
@if($items->isEmpty())
    <p class="f08-empty">{{ __('f08.perfumes.empty') }}</p>
@else
    <div class="f08-grid">
        @foreach($items as $item)
            @include('components.product-card', ['item' => $item, 'homeOffer' => false, 'maxPriceAgorot' => null])
        @endforeach
    </div>
    <x-home-pagination :paginator="$paginator" section="f09" :params="['f09_gender' => $gender]" />
@endif
