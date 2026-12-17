<x-admin-layout>
    <h2>{{ $coupon->code }} — {{ $coupon->name }}</h2>
    <p>{{ __('coupon.status') }}: {{ __("coupon.statuses.{$coupon->status}") }}</p>
    <p>{{ __('coupon.total_reservations') }}: {{ $stats['total_reservations'] }}</p>
    <p>{{ __('coupon.reserved') }}: {{ $stats['reserved'] }}</p>
    <p>{{ __('coupon.consumed') }}: {{ $stats['consumed'] }}</p>
    <p>{{ __('coupon.released') }}: {{ $stats['released'] }}</p>
    <p>{{ __('coupon.remaining') }}: {{ $stats['remaining'] ?? '∞' }}</p>
    <p>{{ __('coupon.total_discount') }}: {{ \App\Support\Money::fromAgorot($stats['total_discount_agorot']) }} ILS</p>

    <a href="{{ route('admin.coupons.edit', $coupon) }}">{{ __('coupon.edit') }}</a>
    @if ($coupon->status !== 'active')
        <form method="post" action="{{ route('admin.coupons.activate', $coupon) }}">
            @csrf
            <button>{{ __('coupon.activate') }}</button>
        </form>
    @else
        <form method="post" action="{{ route('admin.coupons.deactivate', $coupon) }}">
            @csrf
            <button>{{ __('coupon.deactivate') }}</button>
        </form>
    @endif
    @if ($coupon->status !== 'archived')
        <form method="post" action="{{ route('admin.coupons.archive', $coupon) }}">
            @csrf
            <button>{{ __('coupon.archive') }}</button>
        </form>
    @endif
</x-admin-layout>
