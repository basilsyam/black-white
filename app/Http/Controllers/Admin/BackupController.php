<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackupRecord;
use App\Models\RestoreAudit;
use App\Services\BackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BackupController extends Controller
{
    public function __construct(
        private BackupService $backups,
    ) {}

    public function index()
    {
        Gate::authorize('backups.view');

        $records = BackupRecord::with('creator')->latest('id')->paginate(20);
        $latestVerified = BackupRecord::where('status', 'completed_verified')->latest('id')->first();
        $restoreAudits = RestoreAudit::latest('id')->limit(10)->get();

        return view('backups.admin.index', compact('records', 'latestVerified', 'restoreAudits'));
    }

    public function store(Request $request)
    {
        Gate::authorize('backups.create');
        $record = $this->backups->createBackup($request->user(), 'manual');

        return $request->expectsJson()
            ? response()->json(['backup' => $record], 201)
            : redirect()->route('admin.backups.index')->with('notice', __('reports.backup_created'));
    }

    public function verify(Request $request, BackupRecord $backup)
    {
        Gate::authorize('backups.view');
        $ok = $this->backups->verifyArchive($backup);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $ok,
                'backup' => $backup->fresh(),
                'message' => $ok ? __('reports.backup_verified') : __('reports.backup_verification_failed'),
            ]);
        }

        return redirect()->route('admin.backups.index')
            ->with('notice', $ok ? __('reports.backup_verified') : __('reports.backup_verification_failed'));
    }

    public function download(BackupRecord $backup)
    {
        Gate::authorize('backups.download');
        abort_unless(
            $backup->status === 'completed_verified'
            && $backup->verification_status === 'verified'
            && (int) $backup->size_bytes > 0
            && $backup->disk_path
            && is_file($backup->disk_path),
            404
        );

        return response()->download($backup->disk_path, $backup->filename);
    }

    public function destroy(Request $request, BackupRecord $backup)
    {
        $this->backups->deleteBackup($request->user(), $backup);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.backups.index')->with('notice', __('reports.backup_deleted'));
    }

    public function restore(Request $request, BackupRecord $backup)
    {
        Gate::authorize('backups.restore');
        abort(503, __('corrections.live_restore_disabled'));
    }
}
