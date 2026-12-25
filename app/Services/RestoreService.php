<?php

namespace App\Services;

use App\Models\BackupRecord;
use App\Models\RestoreAudit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class RestoreService
{
    public function __construct(private BackupService $backups) {}

    public function restore(User $actor, BackupRecord $backup, ?string $targetConnection = null): RestoreAudit
    {
        Gate::forUser($actor)->authorize('backups.restore');
        abort_unless(app()->environment('testing'), 503, __('corrections.live_restore_disabled'));

        $lock = Cache::lock('bw_restore_execution', 600);
        if (! $lock->get()) {
            throw new RuntimeException(__('reports.restore_in_progress'));
        }

        $mediaChanges = [];
        $restoredMedia = 0;
        try {
            if (! $this->backups->verifyArchive($backup)) {
                throw new RuntimeException(__('reports.backup_verification_failed'));
            }

            $preRestoreBackup = $targetConnection === null
                ? $this->backups->createBackup($actor, 'pre_restore')
                : null;
            if ($preRestoreBackup && $preRestoreBackup->status !== 'completed_verified') {
                throw new RuntimeException(__('reports.backup_verification_failed'));
            }

            $zip = new ZipArchive;
            if ($zip->open((string) $backup->disk_path) !== true) {
                throw new RuntimeException('Unable to open verified backup archive.');
            }

            $dbRaw = $zip->getFromName('database.json');
            $manifestRaw = $zip->getFromName('manifest.json');
            $zip->close();

            if ($dbRaw === false) {
                throw new RuntimeException('Missing database snapshot in backup.');
            }
            if ($manifestRaw === false) {
                throw new RuntimeException('Missing backup manifest.');
            }

            $tablesData = json_decode($dbRaw, true, 512, JSON_THROW_ON_ERROR);
            $manifest = json_decode($manifestRaw, true, 512, JSON_THROW_ON_ERROR);
            $required = config('backup.included_tables', []);
            $allowedExtra = ['customer_password_recovery_tokens'];
            if (! is_array($tablesData) || array_diff(array_keys($tablesData), [...$required, ...$allowedExtra]) !== []
                || array_diff($required, array_keys($tablesData)) !== []
                || collect($tablesData['users'])->where('account_type', 'owner')->where('active', true)->count() !== 1) {
                throw new RuntimeException(__('reports.backup_verification_failed'));
            }
            $conn = DB::connection($targetConnection);
            if (($manifest['db_driver'] ?? null) !== $conn->getDriverName()
                || ($manifest['schema_migrations'] ?? []) !== $conn->table('migrations')->orderBy('migration')->pluck('migration')->all()) {
                throw new RuntimeException(__('reports.backup_verification_failed'));
            }
            foreach ($required as $table) {
                if (! Schema::connection($conn->getName())->hasTable($table)) {
                    throw new RuntimeException(__('reports.backup_verification_failed'));
                }
            }

            $conn->transaction(function () use ($conn, $tablesData, $backup, $manifest, &$mediaChanges, &$restoredMedia) {
                $driver = $conn->getDriverName();
                if ($driver === 'sqlite') {
                    $conn->statement('PRAGMA foreign_keys = OFF');
                } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                    $conn->statement('SET FOREIGN_KEY_CHECKS=0');
                }

                try {
                    if (Schema::connection($conn->getName())->hasTable('customer_password_recovery_tokens')) {
                        $conn->table('customer_password_recovery_tokens')->delete();
                    }

                    foreach (array_reverse(array_keys($tablesData)) as $table) {
                        if (Schema::connection($conn->getName())->hasTable($table)) {
                            $conn->table($table)->delete();
                        }
                    }

                    foreach ($tablesData as $table => $rows) {
                        if ($table === 'customer_password_recovery_tokens' || ! Schema::connection($conn->getName())->hasTable($table) || empty($rows)) {
                            continue;
                        }
                        foreach (array_chunk($rows, 200) as $chunk) {
                            $derived = match ($table) {
                                'users' => ['owner_slot' => true],
                                'offer_variant_allocations', 'refund_reviews' => ['active_slot' => true],
                                default => [],
                            };
                            $chunk = array_map(fn (array $row) => array_diff_key($row, $derived), $chunk);
                            $conn->table($table)->insert($chunk);
                        }
                    }

                    // Safeguard: never auto-resend historical outbound messages after restore
                    if (Schema::connection($conn->getName())->hasTable('outbound_messages')) {
                        $conn->table('outbound_messages')
                            ->whereIn('status', ['pending', 'retryable_failure'])
                            ->update(['requires_review' => true]);
                    }
                    $restoredMedia = $this->restoreMedia($backup, $manifest, $mediaChanges);
                } finally {
                    if ($driver === 'sqlite') {
                        $conn->statement('PRAGMA foreign_keys = ON');
                    } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                        $conn->statement('SET FOREIGN_KEY_CHECKS=1');
                    }
                }
            });

            $mediaChanges = [];

            $report = [
                'owner_exists' => $conn->table('users')->where('account_type', 'owner')->exists(),
                'orders_count' => $conn->table('orders')->count(),
                'payments_count' => $conn->table('order_payments')->count(),
                'inventory_movements_count' => $conn->table('inventory_movements')->count(),
                'media_restored_count' => $restoredMedia,
            ];

            return RestoreAudit::create([
                'backup_record_id' => $backup->id,
                'pre_restore_backup_id' => $preRestoreBackup?->id,
                'actor_id' => $actor->id,
                'status' => 'completed',
                'verification_report' => $report,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            foreach (array_reverse($mediaChanges) as [$disk, $path, $previous]) {
                try {
                    if ($previous === null) {
                        $disk->delete($path);
                        $recovered = ! $disk->fileExists($path);
                    } else {
                        $recovered = $disk->put($path, $previous) && $disk->get($path) === $previous;
                    }
                    if (! $recovered) {
                        throw new RuntimeException('Media rollback verification failed.');
                    }
                } catch (Throwable $recoveryError) {
                    report($recoveryError);
                    $e = new RuntimeException('Restore failed and a media rollback write could not be verified.', 0, $e);
                }
            }
            RestoreAudit::create([
                'backup_record_id' => $backup->id,
                'actor_id' => $actor->id,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'created_at' => now(),
            ]);

            throw $e;
        } finally {
            $lock->release();
        }
    }

    private function restoreMedia(BackupRecord $backup, array $manifest, array &$changes): int
    {
        $zip = new ZipArchive;
        if ($zip->open((string) $backup->disk_path) !== true) {
            throw new RuntimeException('Unable to reopen verified backup archive.');
        }

        $staged = [];
        $prefix = 'restore-stage/'.Str::uuid();
        try {
            foreach ($manifest['media_checksums'] ?? [] as $entry => $expectedHash) {
                $parts = $this->parseMediaEntry((string) $entry);
                $bytes = $zip->getFromName((string) $entry);
                if ($bytes === false || hash('sha256', $bytes) !== $expectedHash) {
                    throw new RuntimeException("Media integrity check failed for {$entry}.");
                }

                $disk = Storage::disk($parts['disk']);
                $path = $parts['path'];
                $stage = $prefix.'/'.hash('sha256', $entry);
                $staged[] = [$disk, $stage, $path, $expectedHash];
                if (! $disk->put($stage, $bytes) || hash('sha256', $disk->get($stage) ?? '') !== $expectedHash) {
                    throw new RuntimeException('Media staging verification failed.');
                }
            }
            foreach ($staged as [$disk, $stage, $path, $expectedHash]) {
                $bytes = $disk->get($stage);
                if ($disk->directoryExists($path)) {
                    throw new RuntimeException('Media restore destination is a directory.');
                }
                $changes[] = [$disk, $path, $disk->fileExists($path) ? $disk->get($path) : null];
                if (! is_string($bytes) || ! $disk->put($path, $bytes) || hash('sha256', $disk->get($path) ?? '') !== $expectedHash) {
                    throw new RuntimeException('Media restore write verification failed.');
                }
            }
        } finally {
            $zip->close();
            foreach ($staged as [$disk, $stage]) {
                $disk->delete($stage);
            }
        }

        return count($staged);
    }

    /**
     * @return array{disk:string,path:string}
     */
    private function parseMediaEntry(string $entry): array
    {
        if (! str_starts_with($entry, 'media/')) {
            throw new RuntimeException('Invalid media archive entry.');
        }

        $relative = substr($entry, strlen('media/'));
        $slash = strpos($relative, '/');
        if ($slash === false) {
            throw new RuntimeException('Invalid media archive entry.');
        }

        $disk = substr($relative, 0, $slash);
        $path = substr($relative, $slash + 1);
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $disk)
            || $path === ''
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_starts_with($path, '/')) {
            throw new RuntimeException('Invalid media archive entry.');
        }

        if (! array_key_exists($disk, config('filesystems.disks', []))) {
            throw new RuntimeException("Unknown media disk: {$disk}");
        }

        return ['disk' => $disk, 'path' => $path];
    }
}
