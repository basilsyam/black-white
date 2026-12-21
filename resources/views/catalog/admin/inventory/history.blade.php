<x-admin-layout>
    <h2>{{ __('catalog.inventory_history') }}</h2>
    <p><a href="{{ route('admin.inventory.index') }}">{{ __('catalog.inventory') }}</a></p>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.id') }}</th>
                <th>{{ __('catalog.products') }}</th>
                <th>{{ __('catalog.sku') }}</th>
                <th>{{ __('catalog.movement_type') }}</th>
                <th>{{ __('ui.common.prev') }}</th>
                <th>{{ __('ui.common.delta') }}</th>
                <th>{{ __('ui.common.result') }}</th>
                <th>{{ __('catalog.reason') }}</th>
                <th>{{ __('ui.common.user') }}</th>
                <th>{{ __('ui.common.utc') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($movements as $movement)
                <tr>
                    <td>{{ $movement->id }}</td>
                    <td>{{ $movement->product?->localized('name') }}</td>
                    <td>{{ $movement->variant?->sku }}</td>
                    <td>{{ __("catalog.movement_types.{$movement->movement_type}") }}</td>
                    <td>{{ $movement->previous_quantity }}</td>
                    <td>{{ $movement->quantity_change }}</td>
                    <td>{{ $movement->resulting_quantity }}</td>
                    <td>{{ $movement->reason }}</td>
                    <td>{{ $movement->user?->name ?? '—' }}</td>
                    <td>{{ $movement->created_at?->toIso8601String() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $movements->links() }}
</x-admin-layout>
