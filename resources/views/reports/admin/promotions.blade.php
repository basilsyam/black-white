<x-admin-layout>
    <h2>Promotions Report</h2>
    <h3>Coupons</h3>
    <table>
        <thead><tr><th>Code</th><th>Type</th><th>Reserved</th><th>Consumed</th><th>Released</th><th>Completed Sales</th></tr></thead>
        <tbody>
            @foreach ($coupons as $c)
                <tr><td>{{ $c['coupon']->code }}</td><td>{{ $c['coupon']->type }}</td><td>{{ $c['reserved'] }}</td><td>{{ $c['consumed'] }}</td><td>{{ $c['released'] }}</td><td>{{ \App\Support\Money::fromAgorot($c['completed_sales_agorot']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <h3>Offers</h3>
    <table>
        <thead><tr><th>Name</th><th>Qty</th><th>Discount</th><th>Completed Sales</th></tr></thead>
        <tbody>
            @foreach ($offers as $o)
                <tr><td>{{ $o['offer']->localized('name') }}</td><td>{{ $o['qty'] }}</td><td>{{ \App\Support\Money::fromAgorot($o['discount_agorot']) }}</td><td>{{ \App\Support\Money::fromAgorot($o['completed_sales_agorot']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</x-admin-layout>
