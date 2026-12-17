<x-admin-layout>
    <h2>Product &amp; Variant Sales Report</h2>
    <table>
        <thead><tr><th>SKU</th><th>Product</th><th>Variant</th><th>Ordered</th><th>Confirmed</th><th>Delivered</th><th>Completed Sales Qty</th><th>Completed Sales (ILS)</th></tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $r->sku }}</td>
                    <td>{{ $r->product_name }}</td>
                    <td>{{ $r->variant_name }}</td>
                    <td>{{ $r->qty_ordered }}</td>
                    <td>{{ $r->qty_confirmed }}</td>
                    <td>{{ $r->qty_delivered }}</td>
                    <td>{{ $r->qty_completed_sales }}</td>
                    <td>{{ \App\Support\Money::fromAgorot((int) $r->completed_sales_agorot) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-admin-layout>
