<x-admin-layout>
    <h2>{{ $merchant->name }}</h2>
    <p><bdi>{{ $merchant->username }}</bdi> · <bdi>{{ $merchant->phone }}</bdi></p>
    <p>{{ __('accounts.status_'.$merchant->merchant_status) }} · {{ __('accounts.'.($merchant->active ? 'active' : 'inactive')) }}</p>
    @if ($merchant->decision_at)
        <p>{{ __('accounts.decision_record', ['actor' => $merchant->decision_by, 'time' => $merchant->decision_at->timezone(config('app.business_timezone'))->format('Y-m-d H:i')]) }}</p>
    @endif
    @can('manageMerchant', [$merchant, 'merchants.decide'])
        @if ($merchant->active && $merchant->merchant_status === 'pending')
            <form method="post" action="{{ route('admin.merchants.decision', $merchant) }}" data-account-form>
                @csrf
                <button type="submit" name="decision" value="approved">{{ __('accounts.approve') }}</button>
                <button type="submit" name="decision" value="rejected">{{ __('accounts.reject') }}</button>
            </form>
        @endif
    @endcan
    @can('manageMerchant', [$merchant, 'merchants.set_activation'])
        <x-account-activation :account="$merchant" group="merchants" />
    @endcan
    @include('admin.loyalty.partials.account-card', ['accountUser' => $merchant])
</x-admin-layout>
