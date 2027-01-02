<form method="post" action="{{ route('admin.picks.store') }}" data-picker-add-form data-no-pending>
    @csrf
    <div class="bw-picker-scroll" style="max-height:52vh; overflow-y:auto;">
        <table>
            <thead>
                <tr>
                    <th><input type="checkbox" data-picker-select-page aria-label="{{ __('f08.picks.add_selected') }}"></th>
                    <th>{{ __('catalog.products') }}</th>
                    <th>{{ __('catalog.product_type') }}</th>
                    <th>{{ __('catalog.brand') }}</th>
                    <th>{{ __('catalog.publication_status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($products as $product)
                    @php
                        $picked = (bool) $product->getAttribute('is_picked');
                        $thumb = $product->images->first()?->url('card');
                    @endphp
                    <tr>
                        <td>
                            @if($picked)
                                <span class="cu04-badge">{{ __('f08.picks.in_picks') }}</span>
                            @else
                                <input type="checkbox" name="product_ids[]" value="{{ $product->id }}" data-picker-checkbox aria-label="{{ $product->localized('name') }}">
                            @endif
                        </td>
                        <td>
                            <div style="display:flex; align-items:center; gap:.5rem;">
                                @if($thumb)<img src="{{ $thumb }}" alt="" width="34" height="34" loading="lazy" style="object-fit:cover; border-radius:.3rem;">@endif
                                <span>{{ $product->localized('name') }}</span>
                            </div>
                        </td>
                        <td>{{ __("catalog.types.{$product->product_type}") }}</td>
                        <td>{{ $product->brand?->localized('name') ?? '—' }}</td>
                        <td>{{ __("catalog.statuses.{$product->publication_status}") }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ __('media.search_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; padding-top:.75rem; border-top:1px solid var(--admin-border,#e2e8f0);">
        <div data-picker-pagination>{{ $products->links() }}</div>
        <button type="submit" class="promo-btn promo-btn-primary" data-picker-submit disabled>
            {{ __('f08.picks.add_selected') }} (<span data-picker-selected-count>0</span>)
        </button>
    </div>
</form>
