<x-admin-layout>
    <h2>{{ __('coupon.coupons') }}</h2>
    <a href="{{ route('admin.coupons.create') }}">{{ __('coupon.create') }}</a>

    <div data-admin-async-list>
    <form method="get">
        <input name="q" value="{{ request('q') }}" placeholder="{{ __('coupon.search') }}">
        <select name="status">
            <option value="">—</option>
            @foreach (\App\Models\Coupon::STATUSES as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ __("coupon.statuses.$status") }}</option>
            @endforeach
        </select>
        <select name="type">
            <option value="">—</option>
            @foreach (\App\Models\Coupon::TYPES as $type)
                <option value="{{ $type }}" @selected(request('type') === $type)>{{ __("coupon.types.$type") }}</option>
            @endforeach
        </select>
        <button type="submit">{{ __('coupon.filter') }}</button>
    </form>

    <table>
        <thead>
            <tr><th>{{ __('coupon.code') }}</th><th>{{ __('coupon.name') }}</th><th>{{ __('coupon.audience') }}</th><th>{{ __('coupon.type') }}</th><th>{{ __('coupon.status') }}</th><th>{{ __('coupon.uses') }}</th><th></th></tr>
        </thead>
        <tbody>
            @foreach ($coupons as $coupon)
                <tr>
                    <td><a href="{{ route('admin.coupons.show', $coupon) }}">{{ $coupon->code }}</a></td>
                    <td>{{ $coupon->name }}</td>
                    <td>{{ __("coupon.audiences.{$coupon->audience}") }}</td>
                    <td>{{ __("coupon.types.{$coupon->type}") }}</td>
                    <td>{{ __("coupon.statuses.{$coupon->status}") }}</td>
                    <td>{{ $coupon->reservations()->whereIn('state', ['reserved', 'consumed'])->count() }} / {{ $coupon->max_uses ?? '∞' }}</td>
                    <td><a href="{{ route('admin.coupons.edit', $coupon) }}">{{ __('catalog.edit') }}</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    {{ $coupons->links() }}
    </div>
</x-admin-layout>
