<x-admin-layout>
    <h2>{{ __("accounts.$group") }}</h2>
    @if ($group === 'employees')
        @can('employees.create')<a href="{{ route('admin.employees.create') }}">{{ __('accounts.create_employee') }}</a>@endcan
    @endif
    <form class="account-form" method="get" action="{{ route("admin.$group.index") }}">
        <label>{{ __('accounts.search') }} <input name="q" maxlength="100" value="{{ request('q') }}"></label>
        <label>{{ __('accounts.activation') }}
            <select name="active">
                <option value="">{{ __('accounts.all') }}</option>
                <option value="1" @selected(request('active') === '1')>{{ __('accounts.active') }}</option>
                <option value="0" @selected(request('active') === '0')>{{ __('accounts.inactive') }}</option>
            </select>
        </label>
        @if ($group === 'merchants')
            <label>{{ __('accounts.application_status') }}
                <select name="status">
                    <option value="">{{ __('accounts.all') }}</option>
                    @foreach (['pending', 'approved', 'rejected'] as $state)
                        <option value="{{ $state }}" @selected(request('status') === $state)>{{ __("accounts.$state") }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <button type="submit">{{ __('accounts.search') }}</button>
    </form>
    <ul>
        @forelse ($users as $account)
            <li><a href="{{ route("admin.$group.show", $account) }}">{{ $account->name }} · <bdi>{{ $account->username }}</bdi></a>
                — {{ __('accounts.'.($account->active ? 'active' : 'inactive')) }}
                @if ($account->merchant_status) · {{ __('accounts.'.$account->merchant_status) }} @endif</li>
        @empty
            <li>{{ __('accounts.empty') }}</li>
        @endforelse
    </ul>
    {{ $users->links() }}
</x-admin-layout>
