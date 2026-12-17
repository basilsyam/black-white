<x-admin-layout>
    <h2>{{ $offer->localized('name') }} ({{ $offer->status }})</h2>
    <p>
        <a href="{{ route('admin.offers.edit', $offer) }}">{{ __('catalog.edit') }}</a>
        @if ($offer->status === 'active')
            <form method="post" action="{{ route('admin.offers.stop', $offer) }}">
                @csrf
                <button type="submit">{{ __('pricing.stop') }}</button>
            </form>
        @endif
    </p>

    <h3>Allocations</h3>
    <table>
        <thead>
            <tr>
                <th>Audience</th>
                <th>{{ __('catalog.products') }}</th>
                <th>{{ __('catalog.sku') }}</th>
                <th>Active</th>
                <th>Replaced By</th>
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
