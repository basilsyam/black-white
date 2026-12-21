<x-admin-layout>
    <h2>{{ __('ui.common.promotions_report') }}</h2>
    <h3>{{ __('ui.common.coupons') }}</h3>
    <table>
        <thead><tr><th>{{ __('ui.common.code') }}</th><th>{{ __('ui.common.type') }}</th><th>{{ __('ui.common.reserved') }}</th><th>{{ __('ui.common.consumed') }}</th><th>{{ __('ui.common.released') }}</th><th>{{ __('ui.common.completed_sales') }}</th></tr></thead>
        <tbody>
            @foreach ($coupons as $c)
                <tr><td>{{ $c['coupon']->code }}</td><td>{{ $c['coupon']->type }}</td><td>{{ $c['reserved'] }}</td><td>{{ $c['consumed'] }}</td><td>{{ $c['released'] }}</td><td>{{ \App\Support\Money::fromAgorot($c['completed_sales_agorot']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <h3>{{ __('ui.common.offers') }}</h3>
    <table>
        <thead><tr><th>{{ __('ui.common.name') }}</th><th>{{ __('ui.common.qty') }}</th><th>{{ __('ui.common.discount') }}</th><th>{{ __('ui.common.completed_sales') }}</th></tr></thead>
        <tbody>
            @foreach ($offers as $o)
                <tr><td>{{ $o['offer']->localized('name') }}</td><td>{{ $o['qty'] }}</td><td>{{ \App\Support\Money::fromAgorot($o['discount_agorot']) }}</td><td>{{ \App\Support\Money::fromAgorot($o['completed_sales_agorot']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</x-admin-layout>
