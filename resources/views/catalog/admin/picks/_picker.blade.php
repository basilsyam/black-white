<form method="post" action="{{ route('admin.picks.store') }}" data-picker-add-form>
    @csrf
    <table>
        <thead>
            <tr>
                <th></th>
                <th>{{ __('catalog.products') }}</th>
                <th>{{ __('catalog.product_type') }}</th>
                <th>{{ __('catalog.brand') }}</th>
                <th>{{ __('catalog.publication_status') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($products as $product)
                @php($picked = (bool) $product->getAttribute('is_picked'))
                <tr>
                    <td>
                        @if($picked)
                            <span>{{ __('f08.picks.in_picks') }}</span>
                        @else
                            <input type="checkbox" name="product_ids[]" value="{{ $product->id }}" aria-label="{{ $product->localized('name') }}">
                        @endif
                    </td>
                    <td>{{ $product->localized('name') }}</td>
                    <td>{{ __("catalog.types.{$product->product_type}") }}</td>
                    <td>{{ $product->brand?->localized('name') ?? '—' }}</td>
                    <td>{{ __("catalog.statuses.{$product->publication_status}") }}</td>
                </tr>
            @empty
                <tr><td colspan="5">{{ __('media.search_empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    @if($products->isNotEmpty())
        <button type="submit">{{ __('f08.picks.add_selected') }}</button>
    @endif
    <div data-picker-pagination>{{ $products->links() }}</div>
</form>
