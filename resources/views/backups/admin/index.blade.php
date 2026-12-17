<x-admin-layout>
    <h2>{{ __('reports.backups') }}</h2>
    @if ($latestVerified)
        <p>Latest Verified: <bdi dir="ltr">{{ $latestVerified->filename }}</bdi> ({{ $latestVerified->verified_at }})</p>
    @endif

    @can('backups.create')
        <form method="post" action="{{ route('admin.backups.store') }}">
            @csrf
            <button type="submit">{{ __('reports.create_backup') }}</button>
        </form>
    @endcan

    <table>
        <thead><tr><th>UUID</th><th>Type</th><th>Status</th><th>Verification</th><th>Size (bytes)</th><th>Created</th><th></th></tr></thead>
        <tbody>
            @foreach ($records as $record)
                <tr>
                    <td><bdi dir="ltr">{{ $record->backup_uuid }}</bdi></td>
                    <td>{{ $record->backup_type }}</td>
                    <td>{{ $record->status }}</td>
                    <td>{{ $record->verification_status }}</td>
                    <td>{{ $record->size_bytes }}</td>
                    <td>{{ $record->created_at }}</td>
                    <td>
                        <form method="post" action="{{ route('admin.backups.verify', $record) }}">@csrf<button type="submit">Verify</button></form>
                        @can('backups.download')
                            <a href="{{ route('admin.backups.download', $record) }}">Download</a>
                        @endcan
                        @can('backups.restore')
                            <form method="post" action="{{ route('admin.backups.restore', $record) }}" onsubmit="return confirm('Restore this backup? Newer data will be replaced.')">
                                @csrf
                                <input type="hidden" name="confirm_restore" value="1">
                                <button type="submit">Restore</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    {{ $records->links() }}
</x-admin-layout>
