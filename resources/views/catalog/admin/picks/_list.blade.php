@if(count($items) === 0)
    <p data-picks-empty>{{ __('f08.picks.empty') }}</p>
@else
    @if($isFiltered)
        <p role="note">{{ __('f08.picks.clear_filter_for_drag') }}</p>
    @endif
    <div class="f08-picks-actions">
        @if(!$isFiltered && $items->lastPage() === 1)
            <button type="button" data-save-order hidden>{{ __('f08.picks.save_order') }}</button>
        @endif
        <button type="button" data-bulk-remove data-confirm="{{ __('f08.picks.confirm_bulk_remove') }}" disabled>{{ __('f08.picks.remove_selected') }}</button>
    </div>
    <table aria-label="{{ __('f08.picks.title') }}">
        <thead>
            <tr>
                <th><input type="checkbox" data-select-all-picks aria-label="{{ __('f08.picks.add_selected') }}"></th>
                <th>{{ __('f08.picks.order_col') }}</th>
                <th>{{ __('catalog.products') }}</th>
                <th>{{ __('catalog.product_type') }}</th>
                <th>{{ __('catalog.brand') }}</th>
                <th>{{ __('f08.picks.eligibility') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody data-picks-tbody data-draggable="{{ (!$isFiltered && $items->lastPage() === 1) ? '1' : '0' }}">
            @foreach($items as $item)
                @php($product = $item->product)
                @php($thumb = $product?->images->first()?->url('card'))
                @php($isEligible = (bool) $item->getAttribute('is_eligible'))
                <tr data-pick-row data-product-id="{{ $item->product_id }}" @if(!$isFiltered && $items->lastPage() === 1) draggable="true" @endif>
                    <td><input type="checkbox" name="product_ids[]" value="{{ $item->product_id }}" data-pick-checkbox aria-label="{{ $product?->localized('name') }}"></td>
                    <td data-pick-rank>{{ $item->sort_order }}</td>
                    <td>
                        @if($thumb)<img src="{{ $thumb }}" alt="" width="40" height="40" style="object-fit:contain;vertical-align:middle">@endif
                        <span>{{ $product?->localized('name') ?? '#'.$item->product_id }}</span>
                    </td>
                    <td>{{ $product ? __("catalog.types.{$product->product_type}") : '—' }}</td>
                    <td>{{ $product?->brand?->localized('name') ?? '—' }}</td>
                    <td>{{ $isEligible ? __('f08.picks.eligible') : __('f08.picks.hidden_reason') }}</td>
                    <td>
                        @if(!$isFiltered)
                            <button type="button" data-move-pick="top" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" aria-label="{{ __('f08.picks.move_top') }}">⤒</button>
                            <button type="button" data-move-pick="up" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" aria-label="{{ __('f08.picks.move_up') }}">↑</button>
                            <button type="button" data-move-pick="down" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" aria-label="{{ __('f08.picks.move_down') }}">↓</button>
                            <button type="button" data-move-pick="bottom" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" aria-label="{{ __('f08.picks.move_bottom') }}">⤓</button>
                        @endif
                        <form method="post" action="{{ route('admin.picks.destroy', $item->product_id) }}" style="display:inline" data-remove-pick-form data-confirm="{{ __('f08.picks.confirm_remove') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit">{{ __('ui.common.remove') }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div data-picks-pagination>{{ $items->links() }}</div>
@endif
