<?php

namespace App\Services;

use App\Models\BackupRecord;
use App\Models\RestoreAudit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;
use ZipArchive;

class RestoreService
{
    public function __construct(private BackupService $backups) {}

    public function restore(User $actor, BackupRecord $backup, ?string $targetConnection = null): RestoreAudit
    {
        Gate::forUser($actor)->authorize('backups.restore');

        $lock = Cache::lock('bw_restore_execution', 600);
        if (! $lock->get()) {
            throw new RuntimeException(__('reports.restore_in_progress'));
        }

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
            $zip->close();

            if ($dbRaw === false) {
                throw new RuntimeException('Missing database snapshot in backup.');
            }

            $tablesData = json_decode($dbRaw, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($tablesData) || array_diff(array_keys($tablesData), config('backup.included_tables', [])) !== []) {
                throw new RuntimeException(__('reports.backup_verification_failed'));
            }
            $conn = DB::connection($targetConnection);

            $conn->transaction(function () use ($conn, $tablesData) {
                $driver = $conn->getDriverName();
                if ($driver === 'sqlite') {
                    $conn->statement('PRAGMA foreign_keys = OFF');
                } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                    $conn->statement('SET FOREIGN_KEY_CHECKS=0');
                }

                try {
                    foreach (array_reverse(array_keys($tablesData)) as $table) {
                        if (Schema::connection($conn->getName())->hasTable($table)) {
                            $conn->table($table)->delete();
                        }
                    }

                    foreach ($tablesData as $table => $rows) {
                        if (! Schema::connection($conn->getName())->hasTable($table) || empty($rows)) {
                            continue;
                        }
                        foreach (array_chunk($rows, 200) as $chunk) {
                            if ($table === 'users') {
                                $chunk = array_map(function (array $row) {
                                    unset($row['owner_slot']);

                                    return $row;
                                }, $chunk);
                            }
                            $conn->table($table)->insert($chunk);
                        }
                    }

                    // Safeguard: never auto-resend historical outbound messages after restore
                    if (Schema::connection($conn->getName())->hasTable('outbound_messages')) {
                        $conn->table('outbound_messages')
                            ->whereIn('status', ['pending', 'retryable_failure'])
                            ->update(['requires_review' => true]);
                    }
                } finally {
                    if ($driver === 'sqlite') {
                        $conn->statement('PRAGMA foreign_keys = ON');
                    } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                        $conn->statement('SET FOREIGN_KEY_CHECKS=1');
                    }
                }
            });

            $report = [
                'owner_exists' => $conn->table('users')->where('account_type', 'owner')->exists(),
                'orders_count' => $conn->table('orders')->count(),
                'payments_count' => $conn->table('order_payments')->count(),
                'inventory_movements_count' => $conn->table('inventory_movements')->count(),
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
}
