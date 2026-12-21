# Backup & Restoration Architecture

## Stage 12.2 operational status

Live restoration is disabled. The isolated test path checks backup integrity, schema and required tables, stages media before applying it, verifies each write, rolls back SQL on failure and attempts verified recovery of touched files. A live procedure needs maintenance mode, paused queue workers and scheduler, a verified pre-restore backup, and a recovery drill that covers process interruption and both database and media. Enable no live restore UI until that procedure is tested.

Database exports use a repeatable-read snapshot on standalone MySQL/MariaDB connections and stream the table JSON to a private temporary file in 500-row chunks. SQLite uses its transaction snapshot. The backup stores the exact migration list and rejects missing required tables, including coupon scope pivots. The backup copies and hashes media referenced by the snapshot. A missing file invalidates verification. The ZIP media path still uses memory and has no established production size limit.

Stage 12 verified database restoration on disposable MariaDB. Complete an isolated media recovery rehearsal before launch.

## 1. Backup Contents & Storage
- Backups are stored outside `public/` in `config('backup.storage_path')` (`storage/app/private/backups`) as ZIP archives (`bw-backup-{type}-{timestamp}-{uuid}.zip`).
- Each archive contains:
  - `database.json`: Consistent chunked export of all application tables (`config('backup.included_tables')`).
  - `media/*`: All responsive image variants referenced in `media_assets`.
  - `manifest.json`: `backup_uuid`, `backup_type`, `created_at_utc`, `db_driver`, `db_version`, `table_counts`, `database_checksum`, `media_checksums`, and `missing_media`.
- `.env`, `APP_KEY`, `vendor/`, and `node_modules/` are intentionally excluded from downloadable archives; production `.env` and `APP_KEY` must be backed up separately in a secure secret store.

## 2. Verification & Retention
- `BackupService::verifyArchive()` validates archive readability, `archive_checksum`, `database_checksum`, and every `media_checksums` entry before marking `status = 'completed_verified'`.
- Scheduled daily backups run at `03:00 Asia/Hebron` (`php artisan backups:run-scheduled`), retaining 14 days of scheduled backups and 20 manual backups.

## 3. Controlled Restoration (`RestoreService`)
- Requires `backups.restore` permission (owner-delegated only) and explicit `confirm_restore=1` acceptance.
- Verifies archive integrity, creates a `pre_restore` backup (when restoring the live connection), restores tables atomically, and flags restored `pending`/`retryable_failure` `outbound_messages` with `requires_review = true` to prevent unintended historical WhatsApp resending.
- Produces a `RestoreAudit` record with post-restore checks (`owner_exists`, `orders_count`, `payments_count`, `inventory_movements_count`).
