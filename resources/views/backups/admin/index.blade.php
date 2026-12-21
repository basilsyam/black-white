<x-admin-layout>
    <h2>{{ __('reports.backups') }}</h2>
    @if ($latestVerified)
        <p>{{ __('ui.common.latest_verified') }}: <bdi dir="ltr">{{ $latestVerified->filename }}</bdi> (<bdi dir="ltr">{{ $latestVerified->verified_at }}</bdi>)</p>
    @endif

    @can('backups.create')
        <form method="post" action="{{ route('admin.backups.store') }}">
            @csrf
            <button type="submit">{{ __('reports.create_backup') }}</button>
        </form>
    @endcan

    <table>
        <thead><tr><th>{{ __('ui.common.uuid') }}</th><th>{{ __('ui.common.type') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.verification') }}</th><th>{{ __('ui.common.size_bytes') }}</th><th>{{ __('ui.common.created') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($records as $record)
                <tr>
                    <td><bdi dir="ltr">{{ $record->backup_uuid }}</bdi></td>
                    <td>{{ $record->backup_type }}</td>
                    <td>{{ $record->status }}</td>
                    <td>{{ $record->verification_status }}</td>
                    <td><bdi dir="ltr">{{ $record->size_bytes }}</bdi></td>
                    <td><bdi dir="ltr">{{ $record->created_at }}</bdi></td>
                    <td>
                        <form method="post" action="{{ route('admin.backups.verify', $record) }}">@csrf<button type="submit">{{ __('ui.common.verify') }}</button></form>
                        @can('backups.download')
                            <a href="{{ route('admin.backups.download', $record) }}">{{ __('ui.common.download') }}</a>
                        @endcan
                        @can('backups.restore')
                            <span>{{ __('corrections.live_restore_disabled') }}</span>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    {{ $records->links() }}
</x-admin-layout>
