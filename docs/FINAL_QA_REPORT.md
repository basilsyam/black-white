# Stage 12 QA report

Pressure-test addendum (2026-12-18): see `LOAD_TEST_REPORT.md`. Checkout bursts succeeded through 64 concurrent synthetic guests (375 persisted orders). A guarded follow-up browse rerun confirmed and fixed the catalog `availabilityState()` N+1: catalog queries fell from 28 to 8 and search from 24–26 to 3. A corrected checkout/mixed rerun used database-backed sessions, isolated MariaDB, and disabled external delivery. It completed 1–20 concurrent mixed users with all HTTP 200/201 responses. The 40-user stage exceeded the 5% error stop threshold with 93 transport errors and 3 CSRF 419 responses. The valid rerun did not reproduce the earlier exit 3221225477, but higher-concurrency transport failure remains unresolved. The last complete stage was 20 concurrent users. This is not production capacity sign-off; production-like isolated mixed-load testing remains required.

## Prompt 12.2 follow-up

The correction matrix lists each root cause, affected implementation and its regression coverage. The main changes are in OrderService, OrderManagementService, OrderWorkflowService, CouponService, the admin order and report controllers, BackupService, RestoreService, backup configuration, the review and reporting views, and the three correction dictionaries. No application schema migration was needed.

- The full isolated SQLite suite passed 72 tests with 706 assertions, including the new commercial confirmation, manual order replay, expired reserved coupon, phone collision, oversized export and blocked-media recovery checks.
- The follow-up full isolated SQLite suite passed 74 tests with 728 assertions. Pint passed. MariaDB concurrency passed 9 tests with 30 assertions, including the trigger-driven delivery-region fee race.
- The existing MariaDB suite passed 9 tests with 41 assertions, including eight two-worker concurrency cases. After adding populated generated-column fixtures, the targeted MariaDB restore test passed 1 test with 17 assertions. The final MariaDB commercial subset passed 18 tests with 225 assertions.
- `composer audit --locked`, `php vendor/bin/pint --test`, `npm run build` and `node --test tests/pwa-cache.test.cjs` passed. Tests used isolated SQLite or disposable MariaDB 10.4.32 databases and an ASCII Windows drive mapping. MariaDB tests now accept BW_CONCURRENCY_PORT to select a verified disposable loopback instance.
- An initial restore verification run failed when media archives were blocked and a later run exposed a hardcoded test-server port. The test path now stages and verifies media, and every MariaDB test connection uses the selected disposable port. The live web endpoint returns 503 even for authorized admins.

The prior Stage 12 release limitations still apply. This follow-up localizes the changed controls, messages and Excel headings, but is not a complete localization audit. Backup streaming bounds database row batches, but large media workloads still need a memory and recovery drill. Live restore, deployment and external WhatsApp delivery remain unavailable in this follow-up.

## Scope and evidence

Reviewed the existing Laravel implementation for Stages 01–11 using the Stage 12 requirements, repository handovers, routes, migrations, application code and tests. Only the original Stage 02 prompt and the attached Stage 12 prompt were found on disk. Detailed conformance to unavailable original prompts remains unverified. This workspace lacks Git metadata.

The baseline passed 64 Laravel tests with 576 assertions. The final expanded SQLite suite passed 65 tests with 594 assertions after the Stage 12 code and style fixes. On a disposable MariaDB 10.4.32 instance all 13 migrations applied and 26 selected tests passed with 194 assertions, covering coupons, order workflow, checkout idempotency, payments, refunds, Excel, database backup and restoration. These tests exercise stale operation and replay handling but do not drive truly simultaneous HTTP clients. The restoration case exercises database records; media recovery still requires a full isolated rehearsal.

## Changes and verified behavior

The existing local black_white database applied its four pending additive migrations for order workflow, finance, notifications and backups. With Laravel's development router, the home, catalog, manifest, service worker, sitemap and robots URLs returned HTTP 200. The bare PHP static server initially returned 404 for sitemap.xml because it was started without the Laravel router. Local PHP CLI checks used the Windows Z: workspace mapping because the generated local Composer autoloader currently refers to that drive.

- Public storefront manifest, temporary PNG icons, safe service worker, Arabic/English/Hebrew fallback documents, install action and connectivity feedback. `node --test tests/pwa-cache.test.cjs` passed. The test runs service worker handlers with simulated browser APIs and verifies that protected routes and mutations stay outside the Cache API.
- Added equivalent locale links, canonical and hreflang tags, configured-domain sitemap and robots output, private-page noindex and public retail Product/Offer JSON-LD. Product, category and brand pages use existing editable SEO fields. Laravel tests verify locale links, sitemap exclusions and retail offer price even on a wholesale page. Existing product URLs are retained. Slug redirects and a complete structured-data suite remain open.
- Fixed a MariaDB backup failure caused by the SQLite version query. Restore now requires a verified pre-restore backup before live replacement and restricts database changes to configured archive tables. Cart coupon controls use DOM text and data attributes, and the duplicated admin links were removed. Checkout disables order submission without connectivity and refreshes the existing quote on reconnect.
- `composer validate --no-check-publish`, `composer check-platform-reqs`, `php vendor/bin/pint --test` and `npm run build` passed. Tested with PHP 8.2.12, Laravel 12.77.0, Node 24.19.0 and npm 11.17.0. Final measured Vite artifacts before dependency recheck were 77.73 kB JavaScript (27.51 kB gzip) and 54.35 kB CSS (11.60 kB gzip). No large-catalog performance or device measurements were collected.

## Readiness

Composer audit originally reported PKSA-m2sm-vwsc-j9wy in Guzzle 7.19.0. A targeted update moved the locked and installed package to 7.19.1. The repeated locked audit reported no advisories, and the full suite still passed 65 tests with 592 assertions.

Stage 12 is partially implemented. Production readiness requires physical mobile and desktop install/offline checks, full localization and accessibility review, simultaneous-client concurrency tests, media restoration rehearsal, staging checks against the selected host and completion of the remaining SEO requirements. Push delivery remains disabled pending infrastructure and credentials. The separate WhatsApp provider remains deferred. No production deployment, hosting purchase or domain registration occurred.

## Stage 12.1 corrective review

### Concurrency

Added `tests/Integration/ConcurrencyIntegrationTest.php` and a separate-process worker. The suite uses a disposable MariaDB 10.4.32 schema, independent PHP processes and independent database connections. It executed eight genuine concurrent scenarios:

- Final coupon usage competition.
- Two employees confirming an order against one remaining inventory unit.
- Concurrent confirmation and cancellation.
- Duplicate inventory restoration.
- Duplicate payment submission.
- Concurrent refund completion.
- Stale employee order-line modification.
- Duplicate order creation and receipt event creation.

Command: `php vendor/bin/phpunit --configuration phpunit.mysql.xml --filter=ConcurrencyIntegrationTest`

Result: **8 tests, 26 assertions passed**.

Confirmed and fixed defects:

- `PaymentService::recordPayment()` could fail a concurrent duplicate replay with stale financial-version validation after the original payment committed. It now rechecks the idempotency key after locking the order.
- The payment transaction did not retry deadlocks. It now uses safe transaction retries.

### Backup and media restoration

Added `tests/Integration/BackupRestoreIntegrationTest.php` and an isolated source/target MariaDB rehearsal. The source schema contained an owner, employee permissions, product, inventory movement, order, payment, coupon reservation, product image, banner and media files. The backup was verified and restored into a separate target schema.

Command: `php vendor/bin/phpunit --configuration phpunit.mysql.xml --filter=BackupRestoreIntegrationTest`

Result: **1 test, 15 assertions passed**.

Confirmed and fixed defect:

- `RestoreService` restored database rows but did not restore media files. `BackupService` now stores disk-qualified media entries, and `RestoreService` verifies and restores them to the configured disk.

### Environment portability

The generated local Composer autoloader previously contained `Z:\` project namespace paths. `composer dump-autoload --no-interaction --no-scripts --no-plugins` regenerated portable paths. A separate temporary directory then passed a standard lockfile install:

Command: `composer install --no-interaction --prefer-dist --no-progress --no-ansi`

Result: **112 packages installed, optimized autoload generated, package discovery passed**.

The alternate-directory autoloader contains no `Z:\` or current-workspace path. Remaining platform requirements are PHP 8.2+, PDO MySQL/MariaDB and SQLite for the default test suite, GD, fileinfo, ZIP, Intl and Composer platform extensions.

### Localization, mixed direction and SEO

Added `LocalizationAuditTest`:

- Arabic, English and Hebrew key sets match.
- Fixed Blade text is recursively localized.
- `welcome.blade.php` remains the unused Laravel starter template and is excluded.

Added `StorefrontSeoTest` coverage for:

- Retail-only Product/Offer JSON-LD price.
- `bdi dir="auto"` around Latin product names in an RTL page.
- HTTP 301 localized product-slug redirect to the retained product-ID URL.

### Repository protection

Git metadata existed. The external `origin` remote was removed so this corrective review does not publish or push code. `.gitignore` excludes `.env`, credentials, vendor, generated assets, private storage and stage-specific runtime artifacts.

### Remaining blockers

- Physical mobile/desktop PWA install/offline checks were not performed.
- A complete screen-reader and keyboard accessibility audit was not performed.
- External WhatsApp delivery remains disabled.
- No production deployment, domain registration or hosting purchase occurred.
- The original Prompt 01–12 text is unavailable, so detailed original-prompt conformance remains documented in `REQUIREMENTS_TRACEABILITY.md`.
