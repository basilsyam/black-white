<x-admin-layout :title="__('reports.backups')">
    @php
        $formatBytes = static function (?int $bytes): string {
            $b = max(0, (int) $bytes);
            if ($b >= 1073741824) {
                return number_format($b / 1073741824, 2).' GB';
            }
            if ($b >= 1048576) {
                return number_format($b / 1048576, 2).' MB';
            }
            if ($b >= 1024) {
                return number_format($b / 1024, 1).' KB';
            }

            return $b.' B';
        };
        $backupCreatedMsg = __('reports.backup_created');
    @endphp

    <h2>{{ __('reports.backups') }}</h2>

    @if ($latestVerified)
        <p class="cu03-alert-ok">
            {{ __('ui.common.latest_verified') }}:
            <bdi dir="ltr">{{ $latestVerified->filename }}</bdi>
            — <bdi dir="ltr">{{ $formatBytes($latestVerified->size_bytes) }}</bdi>
            (<bdi dir="ltr">{{ $latestVerified->verified_at?->format('Y-m-d H:i') }}</bdi>)
        </p>
    @endif

    @can('backups.restore')
        <p class="admin-note">{{ __('corrections.live_restore_disabled') }}</p>
    @endcan

    <div data-backup-feedback hidden></div>

    @can('backups.create')
        <form method="post" action="{{ route('admin.backups.store') }}" data-backup-create-form style="margin-block: .75rem;">
            @csrf
            <button type="submit" data-backup-create-btn>{{ __('reports.create_backup') }}</button>
        </form>
    @endcan

    <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.common.type') }}</th>
                    <th>{{ __('ui.common.status') }}</th>
                    <th>{{ __('ui.common.verification') }}</th>
                    <th>{{ __('ui.common.size_bytes') }}</th>
                    <th>{{ __('ui.common.created') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($records as $record)
                    @php
                        $typeLabel = __("reports.backup_ui.types.{$record->backup_type}");
                        $statusLabel = __("reports.backup_ui.statuses.{$record->status}");
                        $verLabel = __("reports.backup_ui.verifications.{$record->verification_status}");
                        $canDownload = $record->status === 'completed_verified'
                            && $record->verification_status === 'verified'
                            && (int) $record->size_bytes > 0;
                        $backupCreatedMsg = __('reports.backup_created');
    @endphp
                    <tr data-backup-row="{{ $record->id }}">
                        <td>{{ str_starts_with($typeLabel, 'reports.') ? $record->backup_type : $typeLabel }}</td>
                        <td>
                            <span class="cu03-stock-badge" data-backup-status>{{ str_starts_with($statusLabel, 'reports.') ? $record->status : $statusLabel }}</span>
                            @if ($record->status === 'failed' && $record->error_message)
                                <small style="display:block;color:#b91c1c;">{{ \Illuminate\Support\Str::limit($record->error_message, 90) }}</small>
                            @endif
                        </td>
                        <td data-backup-ver>{{ str_starts_with($verLabel, 'reports.') ? $record->verification_status : $verLabel }}</td>
                        <td><bdi dir="ltr">{{ $formatBytes($record->size_bytes) }}</bdi></td>
                        <td><bdi dir="ltr">{{ $record->created_at?->format('Y-m-d H:i') }}</bdi></td>
                        <td>
                            @if ($record->status !== 'failed')
                                <form method="post" action="{{ route('admin.backups.verify', $record) }}" data-backup-verify-form="{{ $record->id }}" style="display:inline;">
                                    @csrf
                                    <button type="submit">{{ __('ui.common.verify') }}</button>
                                </form>
                            @endif
                            @if ($canDownload)
                                @can('backups.download')
                                    <a href="{{ route('admin.backups.download', $record) }}">{{ __('ui.common.download') }}</a>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ __('reports.backup_ui.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $records->links() }}

    <script>
        (function () {
            const feedback = document.querySelector('[data-backup-feedback]');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const createForm = document.querySelector('[data-backup-create-form]');
            createForm?.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = createForm.querySelector('[data-backup-create-btn]');
                if (btn) btn.disabled = true;
                try {
                    const res = await fetch(createForm.action, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    });
                    if (res.ok && feedback) {
                        feedback.className = 'cu03-alert-ok';
                        feedback.textContent = @json($backupCreatedMsg);
                        feedback.hidden = false;
                        window.location.reload();
                    }
                } finally {
                    if (btn) btn.disabled = false;
                }
            });

            document.querySelectorAll('[data-backup-verify-form]').forEach((vf) => {
                vf.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const btn = vf.querySelector('button[type="submit"]');
                    if (btn) btn.disabled = true;
                    try {
                        const res = await fetch(vf.action, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        });
                        const data = await res.json().catch(() => ({}));
                        if (feedback && data.message) {
                            feedback.className = data.ok ? 'cu03-alert-ok' : 'cu03-alert-warn';
                            feedback.textContent = data.message;
                            feedback.hidden = false;
                        }
                    } finally {
                        if (btn) btn.disabled = false;
                    }
                });
            });
        })();
    </script>
</x-admin-layout>
