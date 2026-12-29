<?php

namespace App\Services;

use App\Models\BackupRecord;
use App\Models\MediaAsset;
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

class BackupService
{
    public function createBackup(?User $actor, string $type = 'manual'): BackupRecord
    {
        if ($actor !== null) {
            Gate::forUser($actor)->authorize('backups.create');
        }

        $lock = Cache::lock('bw_backup_execution', 300);
        if (! $lock->get()) {
            throw new RuntimeException(__('reports.backup_in_progress'));
        }

        $storageDir = (string) config('backup.storage_path', storage_path('app/private/backups'));
        if (! is_dir($storageDir) && ! mkdir($storageDir, 0750, true) && ! is_dir($storageDir)) {
            $lock->release();
            throw new RuntimeException('Unable to create backup directory.');
        }

        $freeSpace = @disk_free_space($storageDir);
        if ($freeSpace !== false && $freeSpace < (int) config('backup.min_free_bytes', 50 * 1024 * 1024)) {
            $lock->release();
            throw new RuntimeException(__('reports.insufficient_disk_space'));
        }

        $uuid = (string) Str::uuid();
        $filename = "bw-backup-{$type}-".now()->format('Ymd-His')."-{$uuid}.zip";
        $fullPath = rtrim($storageDir, '/\\').DIRECTORY_SEPARATOR.$filename;

        $record = null;
        try {
            $versionQuery = DB::getDriverName() === 'sqlite' ? 'SELECT sqlite_version() as v' : 'SELECT VERSION() as v';
            $record = BackupRecord::create([
                'backup_uuid' => $uuid,
                'backup_type' => $type,
                'status' => 'processing',
                'filename' => $filename,
                'disk_path' => $fullPath,
                'db_driver' => DB::getDriverName(),
                'db_version' => (string) (DB::selectOne($versionQuery)?->v ?? 'unknown'),
                'verification_status' => 'pending',
                'created_by' => $actor?->id,
            ]);

            $zip = new ZipArchive;
            if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Failed to create backup ZIP archive.');
            }

            $snapshotPath = $fullPath.'.snapshot';
            $stream = fopen($snapshotPath, 'xb');
            if ($stream === false) {
                throw new RuntimeException('Unable to open database snapshot.');
            }
            $tableCounts = [];
            $schema = [];
            $mediaChecksums = [];
            $missingMedia = [];
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && DB::transactionLevel() === 0) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            try {
                DB::transaction(function () use ($stream, $zip, &$schema, &$tableCounts, &$mediaChecksums, &$missingMedia) {
                    $this->writeSnapshot($stream, '{');
                    $schema = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();
                    foreach (config('backup.included_tables', []) as $table) {
                        if (! Schema::hasTable($table)) {
                            throw new RuntimeException("Required backup table missing: {$table}");
                        }
                        $this->writeSnapshot($stream, ($tableCounts === [] ? '' : ',').json_encode($table, JSON_THROW_ON_ERROR).':[');
                        $count = 0;
                        $primary = collect(Schema::getIndexes($table))->firstWhere('primary', true);
                        $query = DB::table($table);
                        foreach ($primary['columns'] ?? Schema::getColumnListing($table) as $column) {
                            $query->orderBy($column);
                        }
                        $query->chunk(500, function ($rows) use ($stream, &$count) {
                            foreach ($rows as $row) {
                                $this->writeSnapshot($stream, ($count++ === 0 ? '' : ',').json_encode($row, JSON_THROW_ON_ERROR));
                            }
                        });
                        $this->writeSnapshot($stream, ']');
                        $tableCounts[$table] = $count;
                    }
                    $this->writeSnapshot($stream, '}');
                    MediaAsset::query()->chunk(200, function ($assets) use ($zip, &$mediaChecksums, &$missingMedia) {
                        foreach ($assets as $asset) {
                            foreach ($asset->variants ?? [] as $variant) {
                                $relPath = $variant['path'] ?? null;
                                if (! is_string($relPath) || $relPath === '') {
                                    continue;
                                }
                                $disk = Storage::disk($asset->disk);
                                if (! $disk->exists($relPath)) {
                                    $missingMedia[] = "{$asset->disk}:{$relPath}";

                                    continue;
                                }
                                $bytes = $disk->get($relPath);
                                $zipEntry = 'media/'.ltrim($asset->disk, '/').'/'.ltrim($relPath, '/');
                                if (! $zip->addFromString($zipEntry, $bytes)) {
                                    throw new RuntimeException('Unable to archive media.');
                                }
                                $mediaChecksums[$zipEntry] = hash('sha256', $bytes);
                            }
                        }
                    });
                });
            } finally {
                fclose($stream);
            }
            if (! $zip->addFile($snapshotPath, 'database.json')) {
                throw new RuntimeException('Unable to archive database snapshot.');
            }

            $manifest = [
                'backup_uuid' => $uuid,
                'backup_type' => $type,
                'created_at_utc' => now()->toIso8601String(),
                'app_version' => app()->version(),
                'db_driver' => $record->db_driver,
                'db_version' => $record->db_version,
                'table_counts' => $tableCounts,
                'schema_migrations' => $schema,
                'database_checksum' => hash_file('sha256', $snapshotPath),
                'media_checksums' => $mediaChecksums,
                'missing_media' => $missingMedia,
            ];

            if (! $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))
                || ! $zip->close()) {
                throw new RuntimeException('Unable to finish backup archive.');
            }

            $size = is_file($fullPath) ? (int) filesize($fullPath) : 0;
            $archiveChecksum = is_file($fullPath) ? (string) hash_file('sha256', $fullPath) : null;

            $record->update([
                'size_bytes' => $size,
                'archive_checksum' => $archiveChecksum,
                'manifest' => $manifest,
                'status' => $missingMedia !== [] ? 'verification_failed' : 'completed_verified',
                'verification_status' => $missingMedia !== [] ? 'missing_media' : 'verified',
                'verified_at' => $missingMedia !== [] ? null : now(),
                'error_message' => $missingMedia !== [] ? 'Missing referenced media: '.implode(', ', $missingMedia) : null,
            ]);

            if ($missingMedia === []) {
                $this->verifyArchive($record);
            }

            return $record->refresh();
        } catch (Throwable $e) {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
            $record?->update([
                'status' => 'failed',
                'verification_status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        } finally {
            if (isset($snapshotPath) && is_file($snapshotPath)) {
                @unlink($snapshotPath);
            }
            $lock->release();
        }
    }

    private function writeSnapshot($stream, string $value): void
    {
        if (fwrite($stream, $value) !== strlen($value)) {
            throw new RuntimeException('Database snapshot write failed.');
        }
    }

    public function verifyArchive(BackupRecord $record): bool
    {
        if (! $record->disk_path || ! is_file($record->disk_path)) {
            $record->update([
                'status' => 'verification_failed',
                'verification_status' => 'missing_archive',
                'error_message' => 'Backup archive file not found on disk.',
            ]);

            return false;
        }

        if ($record->archive_checksum && hash_file('sha256', $record->disk_path) !== $record->archive_checksum) {
            $record->update([
                'status' => 'verification_failed',
                'verification_status' => 'checksum_mismatch',
                'error_message' => 'Archive checksum verification failed.',
            ]);

            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($record->disk_path) !== true) {
            $record->update([
                'status' => 'verification_failed',
                'verification_status' => 'corrupted_zip',
                'error_message' => 'Unable to open backup ZIP archive.',
            ]);

            return false;
        }

        $manifestRaw = $zip->getFromName('manifest.json');
        $dbRaw = $zip->getStream('database.json');
        if ($manifestRaw === false || $dbRaw === false) {
            $zip->close();
            $record->update([
                'status' => 'verification_failed',
                'verification_status' => 'missing_required_entries',
                'error_message' => 'Archive is missing manifest.json or database.json.',
            ]);

            return false;
        }

        $hash = hash_init('sha256');
        hash_update_stream($hash, $dbRaw);
        fclose($dbRaw);
        $manifest = json_decode($manifestRaw, true);
        if (! is_array($manifest) || ($manifest['database_checksum'] ?? '') !== hash_final($hash)) {
            $zip->close();
            $record->update([
                'status' => 'verification_failed',
                'verification_status' => 'database_checksum_mismatch',
                'error_message' => 'Database snapshot checksum mismatch.',
            ]);

            return false;
        }

        foreach ($manifest['media_checksums'] ?? [] as $entry => $expectedHash) {
            $bytes = $zip->getFromName($entry);
            if ($bytes === false || hash('sha256', $bytes) !== $expectedHash) {
                $zip->close();
                $record->update([
                    'status' => 'verification_failed',
                    'verification_status' => 'media_checksum_mismatch',
                    'error_message' => "Media integrity check failed for {$entry}.",
                ]);

                return false;
            }
        }

        $zip->close();

        $record->update([
            'status' => empty($manifest['missing_media']) ? 'completed_verified' : 'verification_failed',
            'verification_status' => empty($manifest['missing_media']) ? 'verified' : 'missing_media',
            'verified_at' => empty($manifest['missing_media']) ? now() : null,
        ]);

        return empty($manifest['missing_media']);
    }

    public function pruneExpiredBackups(): int
    {
        $deleted = 0;

        // Prune old scheduled backups beyond retention_daily_days
        $dailyCutoff = now()->subDays((int) config('backup.retention_daily_days', 14));
        $oldScheduled = BackupRecord::where('backup_type', 'scheduled')
            ->where('created_at', '<', $dailyCutoff)
            ->get();

        foreach ($oldScheduled as $record) {
            $this->deleteBackupFileOnly($record);
            $deleted++;
        }

        // Keep at least retention_manual_count manual backups
        $manualKeep = (int) config('backup.retention_manual_count', 20);
        $excessManual = BackupRecord::where('backup_type', 'manual')
            ->latest('id')
            ->skip($manualKeep)
            ->take(100)
            ->get();

        foreach ($excessManual as $record) {
            $this->deleteBackupFileOnly($record);
            $deleted++;
        }

        return $deleted;
    }

    public function deleteBackup(User $actor, BackupRecord $record): void
    {
        Gate::forUser($actor)->authorize('backups.restore');
        $this->deleteBackupFileOnly($record);
    }

    private function deleteBackupFileOnly(BackupRecord $record): void
    {
        $managedRoot = realpath((string) config('backup.storage_path'));
        $target = $record->disk_path ? realpath($record->disk_path) : false;

        if ($managedRoot !== false && $target !== false
            && str_starts_with($target, rtrim($managedRoot, '/\\').DIRECTORY_SEPARATOR)) {
            @unlink($target);
        }

        $record->delete();
    }
}
