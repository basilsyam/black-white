@props(['items', 'collection' => 'perfumes'])
@if($items->isNotEmpty())
    @php
        $title = $collection === 'offers' ? __('f07.title') : ($collection === 'perfumes' ? __('f02.title') : __("f03.{$collection}.title"));
        $phrase = $collection === 'offers' ? __('f07.phrase') : ($collection === 'perfumes' ? __('f02.phrase') : __("f03.{$collection}.phrase"));
        $label = $collection === 'offers' ? __('f07.all') : ($collection === 'perfumes' ? __('f02.all') : __("f03.{$collection}.all"));
        $sectionId = 'featured-'.$collection;
    @endphp
    <section class="f02-section f02-{{ $collection }}" data-product-rail aria-labelledby="{{ $sectionId }}">
        <div class="f02-heading">
            <h2 id="{{ $sectionId }}">{{ $title }}</h2>
        </div>
        <x-home-section-banner :kind="$collection" :phrase="$phrase" :href="route('catalog.'.$collection)" :label="$label" />
        <div class="f02-controls" hidden>
            <button type="button" data-rail-step="-1" aria-label="{{ __('f02.previous') }}"><span aria-hidden="true">‹</span></button>
            <button type="button" data-rail-step="1" aria-label="{{ __('f02.next') }}"><span aria-hidden="true">›</span></button>
        </div>
        <div class="f02-rail" tabindex="0" aria-label="{{ $title }}">
            @foreach($items as $item)
                <x-product-card :item="$item" :home-offer="$collection === 'offers'" />
            @endforeach
        </div>
    </section>
@endif
