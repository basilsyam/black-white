<x-admin-layout>
    <h2>Inventory Report</h2>
    <h3>Current Stock Snapshot</h3>
    <table>
        <thead><tr><th>SKU</th><th>Product</th><th>Variant</th><th>Available</th></tr></thead>
        <tbody>
            @foreach ($stockSnapshot as $v)
                <tr><td>{{ $v->sku }}</td><td>{{ $v->product?->localized('name') }}</td><td>{{ $v->localized('label') }}</td><td>{{ $v->stock_quantity }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h3>Movements</h3>
    <table>
        <thead><tr><th>SKU</th><th>Type</th><th>Prev</th><th>Change</th><th>Result</th><th>Reason</th><th>Date</th></tr></thead>
        <tbody>
            @foreach ($movements as $m)
                <tr><td>{{ $m->variant?->sku }}</td><td>{{ $m->movement_type }}</td><td>{{ $m->previous_quantity }}</td><td>{{ $m->quantity_change }}</td><td>{{ $m->resulting_quantity }}</td><td>{{ $m->reason }}</td><td>{{ $m->created_at }}</td></tr>
            @endforeach
        </tbody>
    </table>
    {{ $movements->links() }}
</x-admin-layout>
