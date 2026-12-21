<x-admin-layout>
    <h2>{{ __('ui.common.financial_report') }}</h2>
    @can('reports.export_excel')
        <p><a href="{{ route('admin.reports.financial.export', request()->query()) }}">{{ __('reports.export_filtered') }}</a></p>
    @endcan

    <h3>{{ __('ui.common.transfer_accounts_summary') }}</h3>
    <table>
        <thead><tr><th>{{ __('ui.common.account_number') }}</th><th>{{ __('ui.common.count') }}</th><th>{{ __('ui.common.received') }}</th><th>{{ __('ui.common.refunded') }}</th><th>{{ __('ui.common.net') }}</th></tr></thead>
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

    <h3>{{ __('ui.common.payments') }}</h3>
    <table>
        <thead><tr><th>{{ __('ui.common.ref') }}</th><th>{{ __('ui.common.order') }}</th><th>{{ __('ui.common.method') }}</th><th>{{ __('ui.common.amount') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.paid_at') }}</th></tr></thead>
        <tbody>
            @foreach ($payments as $p)
                <tr><td>{{ $p->payment_reference }}</td><td>{{ $p->order?->order_number }}</td><td>{{ $p->method }}</td><td>{{ \App\Support\Money::fromAgorot($p->amount_agorot) }}</td><td>{{ $p->status }}</td><td>{{ $p->paid_at }}</td></tr>
            @endforeach
        </tbody>
    </table>
    {{ $payments->links() }}
</x-admin-layout>
