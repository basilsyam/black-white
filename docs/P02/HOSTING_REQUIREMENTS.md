# Black & White — Hosting & Runtime Requirements

**Notice on Hostinger Unlimited**: Hostinger plan specifics (exact `max_user_connections`, PHP worker/process concurrency limits, `symlink()` availability, cron minimum interval, and OPcache allocation) have **not** been verified against the owner's actual Hostinger account yet. Do not assume compliance until those account settings are inspected directly.

---

## 1. PHP & Extension Requirements (Verified Against `composer.json` & `composer.lock`)

- **PHP Runtime**: `^8.2` (`8.2.x` or `8.3.x`), **PHP-FPM** (Linux process-isolated workers — **avoid** Windows/threaded ZTS `mod_php` to prevent `Dotenv` thread races and thread-pool exhaustion observed in local Apache diagnostics).
- **Required Extensions**:
  - `pdo_mysql` (MariaDB / MySQL connection)
  - `gd` **with WebP support** (for server-side product/banner image processing and EXIF sanitization in `MediaService`)
  - `exif`, `fileinfo` (image MIME & orientation validation)
  - `intl`, `mbstring` (Arabic/Hebrew/English Unicode handling & `libphonenumber-for-php-lite`)
  - `zip`, `xml`, `xmlwriter` (`XlsxExporter` & `BackupService` zip verification)
  - `opcache` (strongly recommended on production with `opcache.enable=1` — local non-OPcache PHP served requests at `~770 ms`, making OPcache essential for multi-user TTFB).
- **PHP Limits**:
  - `upload_max_filesize >= 8M`, `post_max_size >= 16M` (to cover `5 MiB` media limits cleanly).
  - `memory_limit >= 256M` (image resize + ZIP backup verification).

---

## 2. Database Requirements

- **Database Engine**: MySQL `8.0+` or MariaDB `10.4+` (`utf8mb4` / `utf8mb4_unicode_ci`, InnoDB engine required for `SELECT ... FOR UPDATE` row locking and generated virtual columns `active_slot` / `owner_slot`).
- **Timestamp Setting**: All migrations now pass `explicit_defaults_for_timestamp=OFF` (MariaDB 10.4 default) as well as `ON` after the P02 `2026_12_24_000002_create_order_return_inquiries.php` fix.
- **Connection Budget**: Minimum `max_user_connections >= 30–50` recommended if running web workers + scheduler/queue worker against DB-backed sessions and cache.

---

## 3. Web Server, HTTPS & Document Root

- **Document Root**: Web root **MUST** point directly to `/public` (never the repository root). `.env`, `storage/`, `vendor/`, and `database/` must sit outside public HTTP access.
- **HTTPS**: Required for `SESSION_SECURE_COOKIE=true`, browser `navigator.serviceWorker` (`window.isSecureContext`), and HSTS/payment integrity.
- **Static Caching & Rewrites**: Apache `mod_rewrite` and `mod_headers` (already configured in `public/.htaccess`) or equivalent Nginx rules preserving `/build/assets/*` long cache and `private, no-store` on PHP routes.

---

## 4. Storage, Scheduler, Queues & WhatsApp

- **Storage & Symlink**: Writable `storage/` and `bootstrap/cache/`; run `php artisan storage:link` (requires host symlink permission, or document webroot alias fallback if shared hosting blocks `symlink()`).
- **Deployment Commands (Non-Destructive)**:
  1. `composer install --no-dev --prefer-dist --optimize-autoloader`
  2. `php artisan migrate --force` (after taking an independent DB/media snapshot)
  3. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
- **Scheduler (`* * * * *`)**: Host cron executing `php artisan schedule:run` every minute for scheduled offers/products/reminders.
- **Queues**: Current `.env` uses `QUEUE_CONNECTION=database`. If asynchronous jobs are enabled on host, verify whether long-lived supervised `queue:work` processes are allowed or if cron `queue:work --stop-when-empty` is needed on shared hosting.
- **WhatsApp Delivery**: Keep `WHATSAPP_ENABLED=false` until external provider credentials, sender identity, and webhook permissions are explicitly configured and authorized by the owner.
- **Backups**: Private server directory outside `/public` with sufficient disk quota and verified restore rehearsal (`php artisan backup` / Admin Backups module).
