@if(count($items) === 0)
    <p data-picks-empty>{{ __('f08.picks.empty') }}</p>
@else
    @if($isFiltered)
        <p role="note">{{ __('f08.picks.clear_filter_for_drag') }}</p>
    @endif
    <div class="f08-picks-actions" style="display:flex; gap:.5rem; flex-wrap:wrap; margin-block-end:.65rem;">
        @if(!$isFiltered && $items->lastPage() === 1)
            <button type="button" class="promo-btn" data-save-order hidden>{{ __('f08.picks.save_order') }}</button>
        @endif
        <button type="button" class="cu04-btn-danger" data-bulk-remove data-confirm="{{ __('f08.picks.confirm_bulk_remove') }}" disabled>{{ __('f08.picks.remove_selected') }}</button>
    </div>
    <div style="overflow-x:auto;">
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
                    @php
                        $product = $item->product;
                        $thumb = $product?->images->first()?->url('card');
                        $isEligible = (bool) $item->getAttribute('is_eligible');
                        $reasonKey = $item->getAttribute('hidden_reason_key');
                    @endphp
                    <tr data-pick-row data-product-id="{{ $item->product_id }}" @if(!$isFiltered && $items->lastPage() === 1) draggable="true" @endif>
                        <td><input type="checkbox" name="product_ids[]" value="{{ $item->product_id }}" data-pick-checkbox aria-label="{{ $product?->localized('name') }}"></td>
                        <td data-pick-rank>{{ ($items->firstItem() ?? 1) + $loop->index }}</td>
                        <td>
                            <div style="display:flex; align-items:center; gap:.5rem;">
                                @if($thumb)<img src="{{ $thumb }}" alt="" width="40" height="40" loading="lazy" style="object-fit:cover; border-radius:.35rem;">@endif
                                <span>{{ $product?->localized('name') ?? '#'.$item->product_id }}</span>
                            </div>
                        </td>
                        <td>{{ $product ? __("catalog.types.{$product->product_type}") : '—' }}</td>
                        <td>{{ $product?->brand?->localized('name') ?? '—' }}</td>
                        <td>
                            @if($isEligible)
                                <span class="cu04-badge cu04-badge--visible">{{ __('f08.picks.eligible') }}</span>
                            @else
                                <span class="cu04-badge cu04-badge--hidden">{{ $reasonKey ? __("f08.picks.reasons.{$reasonKey}") : __('f08.picks.hidden_reason') }}</span>
                            @endif
                        </td>
                        <td>
                            <div style="display:flex; gap:.3rem; flex-wrap:wrap; align-items:center;">
                                @if(!$isFiltered)
                                    <button type="button" data-move-pick="top" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" title="{{ __('f08.picks.move_top') }}" aria-label="{{ __('f08.picks.move_top') }}">⤒</button>
                                    <button type="button" data-move-pick="up" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" title="{{ __('f08.picks.move_up') }}" aria-label="{{ __('f08.picks.move_up') }}">↑</button>
                                    <button type="button" data-move-pick="down" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" title="{{ __('f08.picks.move_down') }}" aria-label="{{ __('f08.picks.move_down') }}">↓</button>
                                    <button type="button" data-move-pick="bottom" data-move-url="{{ route('admin.picks.move', $item->product_id) }}" title="{{ __('f08.picks.move_bottom') }}" aria-label="{{ __('f08.picks.move_bottom') }}">⤓</button>
                                @endif
                                <form method="post" action="{{ route('admin.picks.destroy', $item->product_id) }}" style="display:inline" data-remove-pick-form data-no-pending data-confirm="{{ __('f08.picks.confirm_remove') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="cu04-btn-danger">{{ __('ui.common.remove') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div data-picks-pagination>{{ $items->links() }}</div>
@endif
