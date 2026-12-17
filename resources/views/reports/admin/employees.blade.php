<x-admin-layout>
    <h2>Employee Activity Report</h2>
    <table>
        <thead><tr><th>Employee</th><th>Manual</th><th>Confirmed</th><th>Contacts</th><th>Modified</th><th>Canceled</th><th>Payments</th></tr></thead>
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
