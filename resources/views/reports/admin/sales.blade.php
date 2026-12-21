<x-admin-layout>
    <h2>{{ __('ui.common.product_variant_sales_report') }}</h2>
    <table>
        <thead><tr><th>{{ __('ui.common.sku') }}</th><th>{{ __('ui.common.product') }}</th><th>{{ __('ui.common.variant') }}</th><th>{{ __('ui.common.ordered') }}</th><th>{{ __('ui.common.confirmed') }}</th><th>{{ __('ui.common.delivered') }}</th><th>{{ __('ui.common.completed_sales_qty') }}</th><th>{{ __('ui.common.completed_sales_ils') }}</th></tr></thead>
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
