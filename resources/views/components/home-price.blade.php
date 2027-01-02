@props(['filters', 'selectedFilter', 'items', 'paginator', 'hasAnyQualifying' => false, 'hideWhenEmpty' => false, 'perPage' => 12, 'section' => null])
@if($filters->isNotEmpty() && $selectedFilter && (! $hideWhenEmpty || $hasAnyQualifying))
    <section class="f02-section f10-price" data-f10-section data-url="{{ route('catalog.home_price_products') }}" data-filter-id="{{ $selectedFilter->id }}" data-page="{{ $paginator->currentPage() }}" data-per-page="{{ $perPage }}" data-error="{{ __('ui.common.error') }}" data-retry="{{ __('f08.price.retry') }}" aria-labelledby="home-shop-by-price">
        <div class="f02-heading">
            @if(! $section || $section->show_title)
                <h2 id="home-shop-by-price">{{ $section?->title() ?? __('f08.price.title') }}</h2>
            @endif
        </div>
        @if($section)<x-cu04-section-banner :section="$section" />@endif
        <div class="f10-filters f10-cards-grid" role="group" aria-label="{{ __('f08.price.title') }}">
            @foreach($filters as $filter)
                @php($parts = $filter->displayParts())
                <button type="button"
                    class="f10-filter-btn f10-filter-card"
                    data-f10-filter="{{ $filter->id }}"
                    aria-pressed="{{ $selectedFilter->id === $filter->id ? 'true' : 'false' }}">
                    <span class="f10-filter-card__prefix"><bdi>{{ $parts['prefix'] }}</bdi></span>
                    <span class="f10-filter-card__price" dir="ltr">
                        <span class="f10-filter-card__amount">{{ $parts['amount'] }}</span>
                        <span class="f10-filter-card__currency">{{ $parts['currency'] }}</span>
                    </span>
                </button>
            @endforeach
        </div>
        <div class="f08-status" data-f10-status role="status" aria-live="polite" hidden></div>
        <div data-f10-grid>
            <x-home-price-grid :items="$items" :paginator="$paginator" :selected-filter="$selectedFilter" :per-page="$perPage" />
        </div>
    </section>
@endif
