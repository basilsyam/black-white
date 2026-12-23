# Black & White — S01 Test & Verification Evidence

All automated checks below were executed in isolated environments against synthetic data and disposable databases after the final S01 code edits. The live `black_white` MariaDB schema on port `3306` was never modified, wiped, or restored over.

---

## 1. Executed Command Summary

| Check | Scope / Environment | Result | Duration / Metrics | Exit |
| :--- | :--- | :--- | :--- | :--- |
| `C:\xampp\php\php.exe vendor/bin/pint --test` | Full Laravel PHP codebase formatting & style check | **PASSED** | `{"tool":"pint","result":"passed"}` | `0` |
| `npm run build` | Vite `7.3.8` production bundle check (`91` modules) | **PASSED** | `3.36 s`; `app` JS `116.66 kB` (`37.97 kB` gzip) | `0` |
| `node tests/pwa-cache.test.cjs` | `public/sw.js` static/network boundary test | **PASSED** | `1/1` passed (`75.81 ms`) | `0` |
| `C:\xampp\php\php.exe vendor/bin/phpunit tests/Feature/SecurityAuditRegressionTest.php` | S01 targeted regression tests (isolated SQLite `:memory:`) | **PASSED** | `5 tests, 46 assertions` | `0` |
| `C:\xampp\php\php.exe vendor/bin/phpunit` | Complete Feature + Unit suite (`phpunit.xml`, SQLite `:memory:`) | **PASSED** | `115 tests, 1259 assertions` (`42.18 s`, `96.00 MB`) | `0` |
| `C:\xampp\php\php.exe vendor/bin/phpunit tests/Integration/BackupRestoreIntegrationTest.php` | Isolated disposable `MariaDB 10.4.32` (`127.0.0.1:33317`) | **PASSED** | `1 test, 17 assertions` (`51.84 s`, `48.00 MB`) | `0` |
| `C:\xampp\php\php.exe vendor/bin/phpunit tests/Integration/ConcurrencyIntegrationTest.php` | Isolated disposable `MariaDB 10.4.32` multi-process locking (`127.0.0.1:33317`) | **PASSED** | `10 tests, 37 assertions` (`04:32.090`, `50.00 MB`) | `0` |
| `npm audit --json` | Lockfile JS security audit (`163` packages) | **PASSED** | `0` vulnerabilities (`info/low/moderate/high/critical: 0`) | `0` |
| `composer audit --no-interaction` | Lockfile PHP security audit (`composer.lock`) | **1 Advisory (Open)** | `1` Medium advisory (`league/commonmark` `2.10.13`, `PKSA-pfdn-kcbw-n4m7`; indirect framework usage via `Mail\Markdown`/`Str::markdown`; `--dry-run` shows clean `2.10.13 => 2.11.1`) | `1` |

---

## 2. S01 Regression Coverage (`tests/Feature/SecurityAuditRegressionTest.php`)

1. `test_login_intended_redirect_blocks_backslash_and_external_open_redirects`
   - Verifies `/\evil.com`, `\\evil.com`, `///evil.com`, `https://evil.com/phish`, CRLF injection (`/catalog\r\nSet-Cookie:a=1`), and customer cross-guard redirect `/admin/dashboard` all fall back cleanly to `account.overview`.
2. `test_security_headers_applied_and_recovery_preserves_no_referrer`
   - Confirms `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Cache-Control: no-store, private` on storefront responses, while `/forgot-password` preserves `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex, nofollow`.
3. `test_order_show_hides_paid_amount_and_financial_review_reason_without_payments_view`
   - Verifies staff without `payments.view` do not see `paid_amount_agorot` or `financial_review_reason` on `admin.orders.show`, while staff holding `payments.view` do.
4. `test_admin_reports_reject_malformed_dates_with_422_instead_of_500`
   - Verifies invalid `date_from`/`date_to` across `dashboard`, `reports.orders`, `reports.sales`, `reports.financial`, `reports.employees`, `reports.orders.export`, and `reports.financial.export` return `422` validation errors rather than `500` date-parser crashes.
5. `test_cross_employee_notifications_upload_spoofing_and_live_restore_are_blocked`
   - Confirms employee A receives `403` attempting to mark employee B's private notification read; forged `.png` plain-text upload returns `422`; and `POST /admin/backups/{backup}/restore` remains blocked with `503` even for `backups.restore` holders when not running under `testing`.

---

## 3. Security-Relevant Pre-Existing Automated Suites Verified Inside Full PHPUnit Run

- `AccountsTest`, `F15F16CustomerAccountTest`, `F17F18MerchantWholesaleTest`: login, session regeneration/logout invalidation, deactivation invalidation (`VerifyAccountSession`), single-use 15-min recovery tokens, wholesale confidentiality, owner-only merchant approval, anti-escalation policies.
- `OrdersTest`, `OrderWorkflowTest`, `CouponsTest`, `InventoryTest`, `PricingOffersTest`, `PaymentsAndRefundsTest`: authoritative server pricing, coupon concurrency/reservations, stock limits, single-refund ceilings, positive balance checks, signed order confirmation URLs.
- `MediaBannersSearchTest`, `ReportsAndBackupsTest`, `NotificationsAndWhatsAppTest`, `F19ResilienceTest`: upload MIME/dimension checks, Excel formula-injection neutralization, private backup storage & traversal prevention, outbox `requires_review = true` historical guard when `WHATSAPP_ENABLED=false`.

---

## 4. Non-Executed / External Scope

- **Live Hosted Environment / TLS / Firewall Testing**: Not executed (local Windows audit only; prohibited by S01 rules).
- **Live Meta WhatsApp Cloud API Delivery**: Intentionally disabled (`WHATSAPP_ENABLED=false`); outbound provider calls blocked via `UnconfiguredWhatsAppProvider`.
- **Backup Restoration on Production Schema**: Intentionally blocked in non-`testing` environments (`HTTP 503`); verified exclusively on isolated MariaDB schemas `black_white_backup_src` -> `black_white_backup_target` on port `33317`.
