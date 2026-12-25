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
- `.env`, `APP_KEY`, `vendor/`, `node_modules/`, and temporary `customer_password_recovery_tokens` (15-minute SHA-256 reset tokens) are intentionally excluded from new downloadable archives; production `.env` and `APP_KEY` must be backed up separately in a secure secret store. **Note:** Because `customer_password_recovery_tokens` are excluded, any outstanding customer password-reset links issued prior to a restoration may become invalid afterward and must be re-issued.
- **Encryption at Rest & Key Management Blocker**: Downloadable backup archives are currently stored outside `public/` (`storage/app/private/backups`) and gated by `backups.view` / `backups.download`, but the ZIP archives themselves are **unencrypted** and contain customer PII and password hashes. Encryption at rest is not implemented yet because no established key-management / KMS recovery workflow is provisioned (custom cryptography is prohibited). Until encrypted archive storage and verified key recovery are provisioned, keep `backups.download` strictly restricted to the owner/authorized admins and never store archives on public or shared disks.

## 2. Verification & Retention
- `BackupService::verifyArchive()` validates archive readability, `archive_checksum`, `database_checksum`, and every `media_checksums` entry before marking `status = 'completed_verified'`.
- Scheduled daily backups run at `03:00 Asia/Hebron` (`php artisan backups:run-scheduled`), retaining 14 days of scheduled backups and 20 manual backups.

## 3. Controlled Restoration (`RestoreService`) & Protected Recovery Procedure
- **Why Live Restoration Is Disabled**: `BackupController::restore()` unconditionally returns `HTTP 503` (`corrections.live_restore_disabled`) and `RestoreService::restore()` enforces `abort_unless(app()->environment('testing'), 503)`. Running live destructive table truncation (`delete()`) and bulk media replacement over an active web request risks partial-failure corruption, queue/scheduler races, and request timeouts.
- **Protected Offline Recovery Procedure** (manual operator steps):
  1. Put the application into maintenance mode (`php artisan down`) and stop queue workers and scheduled cron tasks.
  2. Create and verify a fresh pre-restore snapshot of the current database and `storage/app/public` media.
  3. Verify the target archive's SHA-256 checksum and `manifest.json` migration compatibility against the target schema.
  4. Restore into an **isolated** staging database and media directory first, verify `owner_exists`, order/payment/inventory counts, and media readability, then swap/promote cleanly.
  5. Confirm `.env` / `APP_KEY` are preserved and bring the application back online (`php artisan up`).
