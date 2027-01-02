@props(['panel', 'label', 'icon' => null, 'href' => null])
<a {{ $attributes->class(['f01-trigger']) }} href="{{ $href ?? route('catalog.index') }}" data-f01-open="{{ $panel }}" aria-controls="f01-{{ $panel }}" aria-expanded="false" aria-label="{{ $label }}">
    @if($panel === 'country')<x-f01-icon name="globe" /><x-country-flag /><span>{{ $label }}</span><x-f01-icon name="chevron" />
    @elseif($icon)<x-f01-icon :name="$icon" />@else<span>{{ $label }}</span><x-f01-icon name="chevron" />@endif
    @if($panel === 'cart')<span class="f01-count" data-f01-count hidden></span>@endif
    @if($panel === 'wishlist')<span class="f01-count" data-f01-wish-count hidden></span>@endif
</a>
