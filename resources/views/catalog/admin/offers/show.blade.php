<x-admin-layout>
    <h2>{{ $offer->localized('name') }} ({{ __('f07.'.$offer->displayStatus()) }})</h2>
    <p>
        <a href="{{ route('admin.offers.edit', $offer) }}">{{ __('catalog.edit') }}</a>
        @if ($offer->status === 'active')
            <form method="post" action="{{ route('admin.offers.stop', $offer) }}" data-offer-command>
                @csrf
                <input type="hidden" name="version" value="{{ $offer->version }}">
                <button type="submit">{{ __('pricing.stop') }}</button>
            </form>
        @endif
    </p>
    <p data-offer-command-feedback role="status" aria-live="polite" data-saved="{{ __('f07.saved') }}" data-error="{{ __('ui.common.error') }}"></p>

    <h3>{{ __('ui.common.allocations') }}</h3>
    @can('reports.view')
        <details data-offer-statistics data-url="{{ route('admin.offers.statistics', $offer) }}" data-error="{{ __('ui.common.error') }}">
            <summary>{{ __('f07.statistics') }}</summary>
            <p>{{ __('f07.statistics_basis') }}</p>
            <form method="get" data-offer-statistics-form>
                <label>{{ __('media.starts_at') }}<input type="date" name="date_from" value="{{ now('Asia/Hebron')->startOfMonth()->toDateString() }}" required></label>
                <label>{{ __('media.ends_at') }}<input type="date" name="date_to" value="{{ now('Asia/Hebron')->toDateString() }}" required></label>
                <button type="submit">{{ __('catalog.filter') }}</button>
            </form>
            <div data-offer-statistics-result data-labels="{{ json_encode(['units'=>__('f07.units'), 'merchandise_agorot'=>__('f07.revenue'), 'discount_agorot'=>__('f07.discount'), 'orders'=>__('f07.orders')]) }}" role="status" aria-live="polite"></div>
        </details>
    @endcan
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.audience') }}</th>
                <th>{{ __('catalog.products') }}</th>
                <th>{{ __('catalog.sku') }}</th>
                <th>{{ __('ui.common.active') }}</th>
                <th>{{ __('ui.common.replaced_by') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($offer->allocations as $alloc)
                <tr>
                    <td>{{ $alloc->audience }}</td>
                    <td>{{ $alloc->variant?->product?->localized('name') }}</td>
                    <td>{{ $alloc->variant?->sku }}</td>
                    <td>{{ $alloc->is_active ? '✓' : '—' }}</td>
                    <td>{{ $alloc->replacedBy?->localized('name') ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-admin-layout>
