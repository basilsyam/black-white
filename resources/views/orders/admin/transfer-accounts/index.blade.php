<x-admin-layout>
    <h2>{{ __('financial.transfer_accounts') }}</h2>
    <p><a href="{{ route('admin.transfer-accounts.create') }}">{{ __('catalog.create') }}</a></p>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.internal_name') }}</th>
                <th>{{ __('ui.common.bank') }}</th>
                <th>{{ __('ui.common.holder') }}</th>
                <th>{{ __('ui.common.account_number') }}</th>
                <th>{{ __('ui.common.active') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($accounts as $account)
                <tr>
                    <td><bdi dir="auto">{{ $account->internal_name }}</bdi></td>
                    <td><bdi dir="auto">{{ $account->bank_name }}</bdi></td>
                    <td><bdi dir="auto">{{ $account->account_holder }}</bdi></td>
                    <td><bdi dir="ltr">{{ $account->account_number }}</bdi></td>
                    <td><span class="cu03-stock-badge">{{ $account->is_active && ! $account->trashed() ? __('accounts.active') : __('accounts.inactive') }}</span></td>
                    <td>
                        @if (! $account->trashed())
                            <a href="{{ route('admin.transfer-accounts.edit', $account) }}">{{ __('catalog.edit') }}</a>
                            <form method="post" action="{{ route('admin.transfer-accounts.toggle', $account) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit">{{ $account->is_active ? __('accounts.inactive') : __('accounts.active') }}</button>
                            </form>
                            <form method="post" action="{{ route('admin.transfer-accounts.archive', $account) }}">
                                @csrf
                                <button type="submit">{{ __('catalog.archive') }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $accounts->links() }}
</x-admin-layout>
