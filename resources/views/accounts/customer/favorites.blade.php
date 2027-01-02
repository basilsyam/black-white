<x-f16-account-shell :title="__('f16.favorites.title')" active-tab="favorites" :partial="$partial ?? false">
    <header class="f16-section-header">
        <h1>{{ __('f16.favorites.title') }} (<span data-f16-fav-count>{{ $totalCount }}</span>)</h1>
        <p class="f15-subtitle">{{ __('f16.favorites.subtitle') }}</p>
    </header>

    @if ($items->isEmpty())
        <div class="f16-box f16-empty">
            <p>{{ __('f16.favorites.empty') }}</p>
            <a class="f15-btn-primary" href="{{ route('catalog.index') }}">{{ __('f16.favorites.browse_catalog') }}</a>
        </div>
    @else
        <div class="f16-favorites-grid" data-f16-favorites-grid>
            @foreach ($items as $item)
                <div class="f16-fav-item" data-f16-fav-card="{{ $item['product']->id }}">
                    <x-product-card :item="$item" />
                    <form method="post" action="{{ route('account.wishlist.remove', $item['product']) }}" data-f16-fav-remove>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="f16-fav-remove-btn">{{ __('f16.favorites.remove_btn') }}</button>
                    </form>
                </div>
            @endforeach
        </div>

        <div class="f16-pagination" data-f16-pagination>
            {{ $paginator->links() }}
        </div>
    @endif
</x-f16-account-shell>
