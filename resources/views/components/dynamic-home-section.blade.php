@props(['section', 'items'])
@if($items->isNotEmpty())
    <section class="f02-section" data-product-rail aria-label="{{ $section->title() }}">
        @if($section->show_title)
            <div class="f02-heading"><h2><bdi>{{ $section->title() }}</bdi></h2></div>
        @endif
        <x-cu04-section-banner :section="$section" />
        <div class="f02-controls" hidden>
            <button type="button" data-rail-step="-1" aria-label="{{ __('f02.previous') }}">‹</button>
            <button type="button" data-rail-step="1" aria-label="{{ __('f02.next') }}">›</button>
        </div>
        <div class="f02-rail" tabindex="0" aria-label="{{ $section->title() }}">
            @foreach($items as $item)
                @php
                    $filters = $section->filters ?? [];
                    $minPrice = isset($filters['min_price']) ? \App\Support\Money::toAgorot((string) $filters['min_price']) : 0;
                    $maxPrice = isset($filters['max_price']) ? \App\Support\Money::toAgorot((string) $filters['max_price']) + 1 : null;
                    if ($minPrice > 0 && $maxPrice === null) {
                        $maxPrice = PHP_INT_MAX;
                    }
                @endphp
                @include('components.product-card', ['item' => $item, 'homeOffer' => false, 'maxPriceAgorot' => $maxPrice, 'minPriceAgorot' => $minPrice])
            @endforeach
        </div>
    </section>
@endif
