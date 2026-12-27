@props(['images' => [], 'title' => ''])

@if (! empty($images))
    @php
        $primary = collect($images)->firstWhere('is_primary', true) ?? $images[0];
    @endphp
    <div class="product-gallery">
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

    </div>
@else
    <div class="product-gallery-fallback" aria-label="{{ $title }}">
        <span>{{ $title }}</span>
    </div>
@endif
