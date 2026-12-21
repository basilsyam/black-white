<x-admin-layout>
    <h2>{{ __('ui.common.employee_activity') }}</h2>
    <table>
        <thead><tr><th>{{ __('ui.common.employee') }}</th><th>{{ __('ui.common.manual') }}</th><th>{{ __('ui.common.confirmed') }}</th><th>{{ __('ui.common.contacts') }}</th><th>{{ __('ui.common.modified') }}</th><th>{{ __('ui.common.canceled') }}</th><th>{{ __('ui.common.payments') }}</th></tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $r['employee']->name }}</td>
                    <td>{{ $r['manual_created'] }}</td>
                    <td>{{ $r['confirmed'] }}</td>
                    <td>{{ $r['contacts_recorded'] }}</td>
                    <td>{{ $r['modified'] }}</td>
                    <td>{{ $r['canceled'] }}</td>
                    <td>{{ $r['payments_recorded'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-admin-layout>
