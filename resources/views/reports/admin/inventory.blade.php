<x-admin-layout>
    <h2>{{ __('ui.common.inventory_report') }}</h2>
    <h3>{{ __('ui.common.current_stock_snapshot') }}</h3>
    <table>
        <thead><tr><th>{{ __('ui.common.sku') }}</th><th>{{ __('ui.common.product') }}</th><th>{{ __('ui.common.variant') }}</th><th>{{ __('ui.common.available') }}</th></tr></thead>
        <tbody>
            @foreach ($stockSnapshot as $v)
                <tr><td>{{ $v->sku }}</td><td>{{ $v->product?->localized('name') }}</td><td>{{ $v->localized('label') }}</td><td>{{ $v->stock_quantity }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h3>{{ __('ui.common.movements') }}</h3>
    <table>
        <thead><tr><th>{{ __('ui.common.sku') }}</th><th>{{ __('ui.common.type') }}</th><th>{{ __('ui.common.prev') }}</th><th>{{ __('ui.common.delta') }}</th><th>{{ __('ui.common.result') }}</th><th>{{ __('ui.common.reason') }}</th><th>{{ __('ui.common.date') }}</th></tr></thead>
        <tbody>
            @foreach ($movements as $m)
                <tr><td>{{ $m->variant?->sku }}</td><td>{{ $m->movement_type }}</td><td>{{ $m->previous_quantity }}</td><td>{{ $m->quantity_change }}</td><td>{{ $m->resulting_quantity }}</td><td>{{ $m->reason }}</td><td>{{ $m->created_at }}</td></tr>
            @endforeach
        </tbody>
    </table>
    {{ $movements->links() }}
</x-admin-layout>
