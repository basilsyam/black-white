@props(['items', 'hasMore' => false])
@if($items->isNotEmpty())
    <section class="f02-section f08-picks" data-product-rail data-f08-picks data-url="{{ route('catalog.home_picks') }}" data-offset="{{ $items->count() }}" data-has-more="{{ $hasMore ? '1' : '0' }}" aria-labelledby="home-bw-picks">
        <div class="f02-heading">
            <h2 id="home-bw-picks"><bdi dir="auto">{{ __('f08.picks.title') }}</bdi></h2>
            <div class="f02-controls" hidden>
                <button type="button" data-rail-step="-1" aria-label="{{ __('f02.previous') }}"><span aria-hidden="true">‹</span></button>
                <button type="button" data-rail-step="1" aria-label="{{ __('f02.next') }}"><span aria-hidden="true">›</span></button>
            </div>
        </div>
        <x-home-section-banner kind="picks" :phrase="__('f08.picks.phrase')" />
        <div class="f02-rail" tabindex="0" aria-label="{{ __('f08.picks.title') }}">
            @foreach($items as $item)
                <x-product-card :item="$item" />
            @endforeach
        </div>
        @if($hasMore)
            <div class="f08-picks-more">
                <button type="button" class="f02-all" data-f08-more>{{ __('f08.picks.load_more') }}</button>
            </div>
        @endif
    </section>
@endif
