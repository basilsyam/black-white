<x-admin-layout>
    <h2><bdi dir="ltr">{{ $coupon->code }}</bdi> — {{ $coupon->name }}</h2>

    <div data-coupon-action-status role="status" aria-live="polite" hidden></div>
    <section class="admin-order-summary">
        <dl class="admin-order-dl">
            <div>
                <dt>{{ __('coupon.status') }}</dt>
                <dd><span data-coupon-status-badge class="promo-badge {{ $coupon->status === 'active' ? 'promo-badge-status-active' : 'promo-badge-status-paused' }}">{{ __("coupon.statuses.{$coupon->status}") }}</span></dd>
            </div>
            <div>
                <dt>{{ __('coupon.total_reservations') }}</dt>
                <dd>{{ $stats['total_reservations'] }}</dd>
            </div>
            <div>
                <dt>{{ __('coupon.reserved') }}</dt>
                <dd>{{ $stats['reserved'] }}</dd>
            </div>
            <div>
                <dt>{{ __('coupon.consumed') }}</dt>
                <dd>{{ $stats['consumed'] }}</dd>
            </div>
            <div>
                <dt>{{ __('coupon.released') }}</dt>
                <dd>{{ $stats['released'] }}</dd>
            </div>
            <div>
                <dt>{{ __('coupon.remaining') }}</dt>
                <dd>{{ $stats['remaining'] ?? '∞' }}</dd>
            </div>
            <div>
                <dt>{{ __('coupon.total_discount') }}</dt>
                <dd><strong><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($stats['total_discount_agorot']) }} ILS</bdi></strong></dd>
            </div>
        </dl>

        <div class="promo-row-actions admin-form-actions">
            <a class="promo-btn promo-btn-primary" href="{{ route('admin.coupons.edit', $coupon) }}">{{ __('coupon.edit') }}</a>
            @if ($coupon->status !== 'active')
                <form method="post" action="{{ route('admin.coupons.activate', $coupon) }}" data-coupon-status-form data-toggle-status="1">
                    @csrf
                    <button class="promo-btn" type="submit">{{ __('coupon.activate') }}</button>
                </form>
            @else
                <form method="post" action="{{ route('admin.coupons.deactivate', $coupon) }}" data-coupon-status-form data-toggle-status="1">
                    @csrf
                    <button class="promo-btn" type="submit">{{ __('coupon.deactivate') }}</button>
                </form>
            @endif
            @if ($coupon->status !== 'archived')
                <form method="post" action="{{ route('admin.coupons.archive', $coupon) }}" data-coupon-status-form data-archive="1">
                    @csrf
                    <button class="promo-btn promo-btn-danger" type="submit">{{ __('coupon.archive') }}</button>
                </form>
            @endif
        </div>
    </section>

    <section class="admin-order-summary">
        <h3>{{ __('coupon.usage_history') }}</h3>
        @if ($reservations->isEmpty())
            <p class="promo-empty">{{ __('coupon.no_uses_yet') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.common.order') }}</th>
                        <th>{{ __('coupon.customer') }}</th>
                        <th>{{ __('ui.common.phone') }}</th>
                        <th>{{ __('coupon.status') }}</th>
                        <th>{{ __('coupon.discount_amount') }}</th>
                        <th>{{ __('coupon.used_at') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reservations as $res)
                        @php
                            $linkedOrder = $ordersByNumber->get($res->order_reference);
                            $discountAgorot = (int) ($res->snapshot['discount_agorot'] ?? 0);
                        @endphp
                        <tr>
                            <td>
                                @if ($linkedOrder)
                                    <a href="{{ route('admin.orders.show', $linkedOrder) }}"><bdi dir="ltr">{{ $res->order_reference }}</bdi></a>
                                @else
                                    <bdi dir="ltr">{{ $res->order_reference }}</bdi>
                                @endif
                            </td>
                            <td>
                                <bdi dir="auto">{{ $res->account?->name ?? $linkedOrder?->customer_name ?? __('coupon.guest_customer') }}</bdi>
                            </td>
                            <td><bdi dir="ltr">{{ $res->phone_normalized ?? '—' }}</bdi></td>
                            <td><span class="promo-badge">{{ __("coupon.reservation_states.{$res->state}") }}</span></td>
                            <td><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($discountAgorot) }} ILS</bdi></td>
                            <td><bdi dir="ltr">{{ $res->reserved_at?->timezone(config('app.business_timezone', 'Asia/Hebron'))->format('Y-m-d H:i') ?? '—' }}</bdi></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $reservations->links() }}
        @endif
    </section>
</x-admin-layout>
