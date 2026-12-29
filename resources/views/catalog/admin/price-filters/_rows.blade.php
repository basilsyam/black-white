@foreach($filters as $filter)
    <tr data-price-row data-id="{{ $filter->id }}">
        <td>{{ $filter->sort_order }}</td>
        <td colspan="3">
            <form method="post" action="{{ route('admin.price-filters.update', $filter) }}" data-price-update-form>
                @csrf
                @method('PATCH')
                <input type="hidden" name="version" value="{{ $config->version }}">
                <input name="threshold" type="number" step="0.01" min="0.01" value="{{ number_format($filter->threshold_agorot / 100, $filter->threshold_agorot % 100 === 0 ? 0 : 2, '.', '') }}" required aria-label="{{ __('f08.price.threshold_ils') }}">
                <span class="promo-badge"><bdi>{{ $filter->displayLabel() }}</bdi></span>
                <label><input type="checkbox" name="is_active" value="1" @checked($filter->is_active)> {{ __('f08.price.active') }}</label>
                <button type="submit">{{ __('catalog.save') }}</button>
            </form>
        </td>
        <td>
            <button type="button" data-price-move="up" aria-label="{{ __('f08.picks.move_up') }}">↑</button>
            <button type="button" data-price-move="down" aria-label="{{ __('f08.picks.move_down') }}">↓</button>
            <form method="post" action="{{ route('admin.price-filters.destroy', $filter) }}" style="display:inline" data-price-delete-form data-confirm="{{ __('f08.price.confirm_delete') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="version" value="{{ $config->version }}">
                <button type="submit">{{ __('ui.common.remove') }}</button>
            </form>
        </td>
    </tr>
@endforeach
