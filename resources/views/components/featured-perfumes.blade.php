@props(['items', 'collection' => 'perfumes', 'section' => null])
@if($items->isNotEmpty())
    @php
        $title = $collection === 'offers' ? __('f07.title') : ($collection === 'perfumes' ? __('f02.title') : __("f03.{$collection}.title"));
        $phrase = $collection === 'offers' ? __('f07.phrase') : ($collection === 'perfumes' ? __('f02.phrase') : __("f03.{$collection}.phrase"));
        $label = $collection === 'offers' ? __('f07.all') : ($collection === 'perfumes' ? __('f02.all') : __("f03.{$collection}.all"));
        $sectionId = 'featured-'.$collection;
    @endphp
    <section class="f02-section f02-{{ $collection }}" data-product-rail aria-labelledby="{{ $sectionId }}">
        <div class="f02-heading">
            @if(! $section || $section->show_title)
                <h2 id="{{ $sectionId }}">{{ $section?->title() ?? $title }}</h2>
            @endif
        </div>
        @if($section)
            <x-cu04-section-banner :section="$section" />
        @else
            <x-home-section-banner :kind="$collection" :phrase="$phrase" :href="route('catalog.'.$collection)" :label="$label" />
        @endif
        <div class="f02-controls" hidden>
            <button type="button" data-rail-step="-1" aria-label="{{ __('f02.previous') }}"><span aria-hidden="true">‹</span></button>
            <button type="button" data-rail-step="1" aria-label="{{ __('f02.next') }}"><span aria-hidden="true">›</span></button>
        </div>
        <div class="f02-rail" tabindex="0" aria-label="{{ $title }}">
            @foreach($items as $item)
                @include('components.product-card', ['item' => $item, 'homeOffer' => $collection === 'offers', 'maxPriceAgorot' => null])
            @endforeach
        </div>
    </section>
@endif
