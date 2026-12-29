@props(['filters', 'selectedFilter', 'items', 'paginator', 'hasAnyQualifying' => false, 'hideWhenEmpty' => false, 'perPage' => 12])
@if($filters->isNotEmpty() && $selectedFilter && (! $hideWhenEmpty || $hasAnyQualifying))
    <section class="f02-section f10-price" data-f10-section data-url="{{ route('catalog.home_price_products') }}" data-filter-id="{{ $selectedFilter->id }}" data-page="{{ $paginator->currentPage() }}" data-per-page="{{ $perPage }}" data-error="{{ __('ui.common.error') }}" aria-labelledby="home-shop-by-price">
        <div class="f02-heading">
            <h2 id="home-shop-by-price">{{ __('f08.price.title') }}</h2>
        </div>
        <div class="f10-filters" role="group" aria-label="{{ __('f08.price.title') }}" style="--f10-count: {{ $filters->count() }}">
            @foreach($filters as $filter)
                <button type="button"
                    class="f10-filter-btn"
                    data-f10-filter="{{ $filter->id }}"
                    aria-pressed="{{ $selectedFilter->id === $filter->id ? 'true' : 'false' }}">
                    <bdi>{{ $filter->displayLabel() }}</bdi>
                </button>
            @endforeach
        </div>
        <div class="f08-status" data-f10-status role="status" aria-live="polite" hidden></div>
        <div data-f10-grid>
            <x-home-price-grid :items="$items" :paginator="$paginator" :selected-filter="$selectedFilter" :per-page="$perPage" />
        </div>
    </section>
@endif
