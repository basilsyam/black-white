<x-admin-layout>
    <h2>Financial Report</h2>
    @can('reports.export_excel')
        <p><a href="{{ route('admin.reports.financial.export', request()->query()) }}">{{ __('reports.export_filtered') }}</a></p>
    @endcan

    <h3>Transfer Accounts Summary</h3>
    <table>
        <thead><tr><th>Account</th><th>Count</th><th>Received</th><th>Refunded</th><th>Net</th></tr></thead>
        <tbody>
            @foreach ($accountsSummary as $row)
                <tr>
                    <td>{{ $row['account']->internal_name }}</td>
                    <td>{{ $row['payment_count'] }}</td>
                    <td>{{ \App\Support\Money::fromAgorot($row['received_agorot']) }}</td>
                    <td>{{ \App\Support\Money::fromAgorot($row['refunded_agorot']) }}</td>
                    <td>{{ \App\Support\Money::fromAgorot($row['net_movement_agorot']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3>Payments</h3>
    <table>
        <thead><tr><th>Ref</th><th>Order</th><th>Method</th><th>Amount</th><th>Status</th><th>Paid At</th></tr></thead>
        <tbody>
            @foreach ($payments as $p)
                <tr><td>{{ $p->payment_reference }}</td><td>{{ $p->order?->order_number }}</td><td>{{ $p->method }}</td><td>{{ \App\Support\Money::fromAgorot($p->amount_agorot) }}</td><td>{{ $p->status }}</td><td>{{ $p->paid_at }}</td></tr>
            @endforeach
        </tbody>
    </table>
    {{ $payments->links() }}
</x-admin-layout>
