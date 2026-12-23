@props(['images' => [], 'title' => ''])

@if (! empty($images))
    @php
        $primary = collect($images)->firstWhere('is_primary', true) ?? $images[0];
    @endphp
    <div class="product-gallery" data-gallery tabindex="0">
        <img
            class="gallery-main"
            data-gallery-main
            src="{{ $primary['detail_url'] }}"
            @if (! empty($primary['srcset'])) srcset="{{ $primary['srcset'] }}" sizes="(max-width: 768px) 100vw, 50vw" @endif
            alt="{{ $primary['alt'] ?? $title }}"
            @if (! empty($primary['width'])) width="{{ $primary['width'] }}" @endif
            @if (! empty($primary['height'])) height="{{ $primary['height'] }}" @endif
            decoding="async"
            fetchpriority="high"
        >

        @if (count($images) > 1)
            <div>
                <button type="button" data-gallery-prev>{{ __('media.previous') }}</button>
                <button type="button" data-gallery-next>{{ __('media.next') }}</button>
                <button type="button" data-gallery-zoom>{{ __('media.enlarge') }}</button>
            </div>
            <div class="gallery-thumbs">
                @foreach ($images as $idx => $img)
                    <button
                        type="button"
                        data-gallery-thumb
                        data-detail-src="{{ $img['detail_url'] }}"
                        data-gallery-src="{{ $img['gallery_url'] }}"
                        data-srcset="{{ $img['srcset'] }}"
                        data-alt="{{ $img['alt'] ?? $title }}"
                        aria-current="{{ $idx === 0 ? 'true' : 'false' }}"
                    >
                        <img src="{{ $img['card_url'] }}" alt="{{ $img['alt'] ?? $title }}" loading="lazy" width="64" height="64">
                    </button>
                @endforeach
            </div>
        @else
            <button type="button" data-gallery-zoom>{{ __('media.enlarge') }}</button>
        @endif

        <dialog data-gallery-dialog>
            <button type="button" data-gallery-close>{{ __('media.close') }}</button>
            <img data-gallery-dialog-img data-src="{{ $primary['gallery_url'] }}" alt="{{ $primary['alt'] ?? $title }}">
        </dialog>
    </div>
@else
    <div class="product-gallery-fallback" aria-label="{{ $title }}">
        <span>{{ $title }}</span>
    </div>
@endif
