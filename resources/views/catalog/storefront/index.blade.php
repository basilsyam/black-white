<x-layout :title="__('catalog.catalog')" :seo-metadata="$seoMetadata ?? []">
    <nav aria-label="{{ __('catalog.catalog') }}">
        <a href="{{ route('catalog.index') }}">{{ __('catalog.all_products') }}</a>
        <a href="{{ route('catalog.perfumes') }}">{{ __('catalog.perfumes') }}</a>
        <a href="{{ route('catalog.bakhoor') }}">{{ __('catalog.bakhoor') }}</a>
        <a href="{{ route('catalog.gift_boxes') }}">{{ __('catalog.gift_boxes') }}</a>
        <a href="{{ route('catalog.new_arrivals') }}">{{ __('catalog.new_arrivals') }}</a>
        <a href="{{ route('catalog.coming_soon') }}">{{ __('catalog.coming_soon') }}</a>
        <a href="{{ route('catalog.best_sellers') }}">{{ __('catalog.best_sellers') }}</a>
        <a href="{{ route('catalog.offers') }}">{{ __('catalog.offers') }}</a>
        <a href="{{ route('catalog.daily_offers') }}">{{ __('catalog.daily_offers') }}</a>
        <a href="{{ route('catalog.brands') }}">{{ __('catalog.brands') }}</a>
    </nav>

    <div
        class="search-box"
        data-live-search
        data-suggestions-url="{{ route('search.suggestions') }}"
        data-autocomplete-url="{{ route('search.autocomplete') }}"
        data-debounce="{{ config('media.search.debounce_ms', 300) }}"
        data-loading-text="{{ __('media.search_loading') }}"
        data-empty-text="{{ __('media.search_empty') }}"
        data-error-text="{{ __('media.search_error') }}"
    >
        <form method="get" action="{{ url()->current() }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('media.search_placeholder') }}" data-search-input autocomplete="off">
            <button type="button" data-search-clear>{{ __('media.clear_search') }}</button>
            <select name="type">
                <option value="">{{ __('catalog.product_type') }}</option>
                @foreach (\App\Models\Product::TYPES as $type)
                    <option value="{{ $type }}" @selected(request('type') === $type)>{{ __("catalog.types.{$type}") }}</option>
                @endforeach
            </select>
            <select name="availability">
                <option value="">{{ __('catalog.available') }} / {{ __('catalog.sold_out') }}</option>
                <option value="available" @selected(request('availability') === 'available')>{{ __('catalog.available') }}</option>
                <option value="sold_out" @selected(request('availability') === 'sold_out')>{{ __('catalog.sold_out') }}</option>
                <option value="coming_soon" @selected(request('availability') === 'coming_soon')>{{ __('catalog.coming_soon') }}</option>
            </select>
            <input type="number" step="0.01" min="0" name="min_price" value="{{ request('min_price') }}" placeholder="Min ₪">
            <input type="number" step="0.01" min="0" name="max_price" value="{{ request('max_price') }}" placeholder="Max ₪">
            <select name="sort">
                <option value="order" @selected(request('sort', 'order') === 'order')>{{ __('catalog.sort_order') }}</option>
                <option value="newest" @selected(request('sort') === 'newest')>Newest</option>
                <option value="price_asc" @selected(request('sort') === 'price_asc')>Price ↑</option>
                <option value="price_desc" @selected(request('sort') === 'price_desc')>Price ↓</option>
                <option value="discount_desc" @selected(request('sort') === 'discount_desc')>{{ __('pricing.highest_discount') }}</option>
            </select>
            <button type="submit">{{ __('catalog.filter') }}</button>
            <a href="{{ url()->current() }}">{{ __('media.reset_filters') }}</a>
        </form>
        <div class="search-panel" data-search-panel hidden></div>
    </div>

    <ul>
        @foreach ($products as $product)
            @php
                $item = $catalogService->presentProduct($product, $audience);
                $thumb = $item['images'][0] ?? null;
            @endphp
            <li>
                @if ($thumb && $thumb['card_url'])
                    <img
                        src="{{ $thumb['card_url'] }}"
                        alt="{{ $thumb['alt'] }}"
                        loading="lazy"
                        decoding="async"
                        width="{{ $thumb['width'] ?? 400 }}"
                        height="{{ $thumb['height'] ?? 400 }}"
                    >
                @endif
                <a href="{{ route('catalog.product', $product) }}">{{ $item['name'] }}</a>
                @if ($item['is_new_arrival'])<span>[{{ __('catalog.new_badge') }}]</span>@endif
                @if ($item['availability'] === 'sold_out')<span>[{{ __('catalog.sold_out') }}]</span>@endif
                @if ($item['availability'] === 'coming_soon')<span>[{{ __('catalog.coming_soon_badge') }}]</span>@endif
                @if (! empty($item['variants']))
                    @php $v0 = $item['variants'][0]; @endphp
                    @if ($v0['has_discount'])
                        <del>{{ $v0['original_price'] }} {{ __('catalog.currency_ils') }}</del>
                        <strong>{{ $v0['price'] }} {{ __('catalog.currency_ils') }}</strong>
                        <span>[-{{ $v0['discount_percentage'] }}%]</span>
                    @else
                        <span>{{ $v0['price'] }} {{ __('catalog.currency_ils') }}</span>
                    @endif
                @endif
            </li>
        @endforeach
    </ul>

    {{ $products->links() }}
</x-layout>
