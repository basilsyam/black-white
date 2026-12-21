<x-admin-layout>
    <h2>{{ __('pricing.offer_history') }}</h2>
    <p><a href="{{ route('admin.offers.index') }}">{{ __('pricing.offers') }}</a></p>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.id') }}</th>
                <th>{{ __('ui.common.action') }}</th>
                <th>{{ __('ui.common.actor') }}</th>
                <th>{{ __('ui.common.details') }}</th>
                <th>{{ __('ui.common.utc') }}</th>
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
