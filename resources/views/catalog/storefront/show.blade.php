<x-layout :title="$presented['name']" :structured="$structured" :seo-metadata="$seoMetadata">
    <article>
        <h1><bdi dir="auto">{{ $presented['name'] }}</bdi></h1>
        <x-product-gallery :images="$presented['images']" :title="$presented['name']" />
        @if ($presented['is_new_arrival'])
            <span>{{ __('catalog.new_badge') }}</span>
        @endif
        @if ($presented['availability'] === 'sold_out')
            <span>{{ __('catalog.sold_out') }}</span>
        @elseif ($presented['availability'] === 'coming_soon')
            <span>{{ __('catalog.coming_soon_badge') }}</span>
        @endif

        @if ($presented['brand'])
            <p><bdi dir="auto">{{ $presented['brand']['name'] }}</bdi></p>
        @endif

        @if ($presented['description'])
            <p>{{ $presented['description'] }}</p>
        @endif

        @if (! empty($presented['specifications']))
            <dl>
                @foreach ($presented['specifications'] as $key => $value)
                    <dt>{{ __("catalog.spec_labels.{$key}") }}</dt>
                    <dd><bdi dir="auto">{{ $value }}</bdi></dd>
                @endforeach
            </dl>
        @endif

        <section>
            <h2>{{ __('catalog.variants') }}</h2>
            <ul>
                @foreach ($presented['variants'] as $variant)
                    <li>
                        <strong>{{ $variant['label'] }}</strong>
                        @if ($variant['has_discount'])
                            — <del>{{ $variant['original_price'] }} {{ __('catalog.currency_ils') }}</del>
                            <strong>{{ $variant['price'] }} {{ __('catalog.currency_ils') }}</strong>
                            <span>[-{{ $variant['discount_percentage'] }}%]</span>
                        @else
                            — {{ $variant['price'] }} {{ __('catalog.currency_ils') }}
                        @endif
                        @if ($variant['stock_display']['label_key'])
                            <span>({{ __($variant['stock_display']['label_key']) }})</span>
                        @elseif ($variant['stock_display']['quantity'] !== null)
                            <span>({{ $variant['stock_display']['quantity'] }})</span>
                        @endif
                        @if ($variant['purchasable'])
                            <button type="button"
                                data-add-to-cart
                                data-variant-id="{{ $variant['id'] }}"
                                data-product-id="{{ $presented['id'] }}"
                            >{{ __('order.add_to_cart') }}</button>
                        @endif
                        <button type="button"
                            data-share
                            data-share-url="{{ route('catalog.product', $product) }}?variant={{ $variant['id'] }}"
                        >{{ __('order.share') }}</button>
                    </li>
                @endforeach
            </ul>
            @if (! empty($presented['variants']))
                <button type="button"
                    data-add-wishlist
                    data-product-id="{{ $presented['id'] }}"
                    data-variant-id="{{ $presented['variants'][0]['id'] }}"
                >{{ __('order.add_wishlist') }}</button>
            @endif
        </section>

        @if ($recommendations->isNotEmpty())
            <section>
                <h2>{{ __('catalog.similar_products') }}</h2>
                <ul>
                    @foreach ($recommendations as $rec)
                        @php $recItem = $catalogService->presentProduct($rec, $audience); @endphp
                        <li>
                            <a href="{{ route('catalog.product', $rec) }}"><bdi dir="auto">{{ $recItem['name'] }}</bdi></a>
                            @if (! empty($recItem['variants']))
                                <span>{{ $recItem['variants'][0]['price'] }} {{ __('catalog.currency_ils') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
</x-layout>
