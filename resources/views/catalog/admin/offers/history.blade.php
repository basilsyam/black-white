<x-admin-layout>
    <h2>{{ __('pricing.offer_history') }}</h2>
    <p><a href="{{ route('admin.offers.index') }}">{{ __('pricing.offers') }}</a></p>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Action</th>
                <th>Actor</th>
                <th>Details</th>
                <th>UTC</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($audits as $audit)
                <tr>
                    <td>{{ $audit->id }}</td>
                    <td>{{ $audit->action }}</td>
                    <td>{{ $audit->actor?->name ?? '—' }}</td>
                    <td><pre>{{ json_encode($audit->changes) }}</pre></td>
                    <td>{{ $audit->created_at?->toIso8601String() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $audits->links() }}
</x-admin-layout>
