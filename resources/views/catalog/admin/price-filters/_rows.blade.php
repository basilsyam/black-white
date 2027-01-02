@foreach($filters as $filter)
    @php
        $minDisplay = ($filter->minimum_agorot ?? 0) % 100 === 0
            ? (string) intdiv((int) ($filter->minimum_agorot ?? 0), 100)
            : rtrim(rtrim(number_format(($filter->minimum_agorot ?? 0) / 100, 2, '.', ''), '0'), '.');
        $maxDisplay = $filter->threshold_agorot === PHP_INT_MAX
            ? '∞'
            : ($filter->threshold_agorot % 100 === 0
                ? (string) intdiv((int) $filter->threshold_agorot, 100)
                : rtrim(rtrim(number_format($filter->threshold_agorot / 100, 2, '.', ''), '0'), '.'));
        $minInput = ($filter->minimum_agorot ?? 0) / 100;
        $maxInput = $filter->threshold_agorot === PHP_INT_MAX ? '' : ($filter->threshold_agorot / 100);
    @endphp
    <tr data-price-row data-id="{{ $filter->id }}">
        <td>{{ $filter->sort_order }}</td>
        <td><strong><bdi>{{ $filter->displayLabel() }}</bdi></strong></td>
        <td dir="ltr">{{ $minDisplay }} ₪</td>
        <td dir="ltr">{{ $maxDisplay === '∞' ? '∞' : $maxDisplay.' ₪' }}</td>
        <td>
            <span class="cu04-badge {{ $filter->is_active ? 'cu04-badge--visible' : 'cu04-badge--hidden' }}">
                {{ $filter->is_active ? __('f08.price.active') : __('f08.price.inactive') }}
            </span>
        </td>
        <td>
            <div style="display:flex; flex-wrap:wrap; gap:.35rem; align-items:center;">
                <button type="button" class="promo-btn"
                    data-price-edit
                    data-url="{{ route('admin.price-filters.update', $filter) }}"
                    data-min="{{ $minInput }}"
                    data-max="{{ $maxInput }}"
                    data-active="{{ $filter->is_active ? '1' : '0' }}">
                    {{ __('catalog.edit') }}
                </button>
                <button type="button" data-price-move="up" aria-label="{{ __('f08.picks.move_up') }}">↑</button>
                <button type="button" data-price-move="down" aria-label="{{ __('f08.picks.move_down') }}">↓</button>
                <form method="post" action="{{ route('admin.price-filters.destroy', $filter) }}" style="display:inline" data-price-delete-form data-no-pending data-confirm="{{ __('f08.price.confirm_delete') }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="version" value="{{ $config->version }}">
                    <button type="submit" class="cu04-btn-danger">{{ __('ui.common.remove') }}</button>
                </form>
            </div>
        </td>
    </tr>
@endforeach
