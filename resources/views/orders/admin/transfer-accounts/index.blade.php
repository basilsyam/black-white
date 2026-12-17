<x-admin-layout>
    <h2>{{ __('financial.transfer_accounts') }}</h2>
    <p><a href="{{ route('admin.transfer-accounts.create') }}">{{ __('catalog.create') }}</a></p>

    <table>
        <thead>
            <tr>
                <th>Internal Name</th>
                <th>Bank</th>
                <th>Holder</th>
                <th>Account #</th>
                <th>Active</th>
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
                    <td>{{ $account->is_active && ! $account->trashed() ? '✓' : '—' }}</td>
                    <td>
                        @if (! $account->trashed())
                            <a href="{{ route('admin.transfer-accounts.edit', $account) }}">{{ __('catalog.edit') }}</a>
                            <form method="post" action="{{ route('admin.transfer-accounts.toggle', $account) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit">{{ $account->is_active ? 'Disable' : 'Enable' }}</button>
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
