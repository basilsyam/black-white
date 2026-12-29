# PHP 8.4 verification — 2026-12-29

## State observed
- The owner had already switched `C:\xampp\php` to PHP **8.4.29**, retaining **8.2.12** in `C:\xampp\php82` before this verification. This audit did not perform that switch or restart Apache/MariaDB.
- Laravel **12.77.0** boots on both versions. Composer platform checks pass on both; the locked packages report no PHP 8.4.29 conflict.
- Apache's existing local PHP info endpoint reports 8.4.29. The existing port-8000 Artisan server runs `C:\xampp\php\php.exe` (8.4.29). Apache configuration check: `Syntax OK`.
- Required PDO MySQL, PDO SQLite, GD, fileinfo, ZIP, Intl, mbstring, OpenSSL and other framework extensions are loaded on 8.4.

## Backup verification
Existing owner-created backup: `D:\backups\pre-php84-2026-12-29`.
Contains `perfume_project` (including `.env`, Git working files, dependencies and media), `black_white.sql`, `all_databases.sql`, `htdocs`, old PHP and Apache configuration copies. This audit did not create the original snapshot or verify the all-databases dump.

SHA-256 comparisons of **717 files** in app, config, database, lang, public (excluding the duplicate storage junction), resources, routes, storage/app, and `.env`/Composer manifests/lockfiles/npm lockfile found **zero differences** at verification time, before the new report/build. This is not a byte-for-byte verification of every dependency, log, or Git object in the full backup. There are 34 files in the current public storage directory; its junction points to the expected project storage. A real uploaded WebP returned HTTP 200.

`black_white.sql`: 167399 bytes, 75 CREATE TABLE statements, dump-completion marker, no USE statement. SHA-256:
`9f47de25b627c19546363c0b39db75e38ede477caa343f698f911cf4864e2743`

Restored successfully using the local MariaDB client into the new isolated database `bw_php84_restore_check_20261229_081822`: **75 tables, 122 rows**. Compared row counts with the original database: only sessions differed (2 restored, 6 live at comparison). Other table counts matched. This verifies import and counts, not a complete application recovery rehearsal or row-by-row equality. No restore, migration, or business-data write was run against the original database. Read-only migration status shows all 32 migrations applied. HTTP checks can naturally create/update sessions.

The application database account correctly refused CREATE DATABASE; verification then used the local administrative account only for the separate restore check. Application permissions were not changed. The isolated restored database remains for inspection and contains private data; it must not be published or used as a live app database.

## Actual checks
| Check | Result |
|---|---|
| PHP 8.4: `php vendor/phpunit/phpunit/phpunit --display-deprecations --display-phpunit-deprecations` | 164 tests, 1806 assertions, zero failures, 1 skipped; 73.767 seconds, reported peak 104 MB |
| Skipped test | LocalPerfProbeTest, intentional opt-in timing test requiring BW_PERF_PROBE=1; confirmed with --display-skipped |
| `php vendor/bin/pint --test` | passed |
| `npm run build` | passed, 94 modules, 4.86 seconds |
| `node tests/pwa-cache.test.cjs` | 2 passed |
| Composer check-platform-reqs | passed on PHP 8.4.29 and 8.2.12 |
| `php artisan --version` | Laravel 12.77.0 on both runtimes |
| Actual local HTTP GETs | HTTP 200: home ar/en/he, /catalog, /catalog/perfumes, /catalog/bakhoor, /catalog/gift-boxes, /catalog/offers, /login, /cart, /checkout, /orders/track, one stored WebP |

The suite uses forced SQLite :memory:, not the customer MariaDB database. MariaDB was checked through read-only migration status and isolated SQL restore; concurrent order/inventory testing was **not** rerun. No authenticated manual browser checkout or admin edit was performed. An initial HTTP probe used nonexistent `/catalog/products`; the real catalog route is `/catalog` and passed. The restricted test process initially could not open the bootstrap file; the authorized process successfully ran the complete suite above.

## Repair made
The preserved PHP 8.2 installation initially failed startup: its php.ini still pointed extension_dir and browscap to `C:\xampp\php`, now holding PHP 8.4 DLLs. Saved `C:\xampp\php82\php.ini.before-path-fix`, then changed only its references to the old PHP folder to `C:\xampp\php82`. PHP 8.2 now starts, loads its own extensions, passes Composer requirements and boots Laravel. No active 8.4 configuration, PATH, Apache module configuration, app code, dependencies or business rules were changed in this audit.

To run an individual CLI command with the retained runtime, use its explicit path, e.g. `C:\xampp\php82\php.exe artisan --version`. This is not a full Apache rollback; do not rename PHP folders or switch DLLs while Apache is running. The full test suite was run on 8.4 only.

## Other local projects: limited compatibility scan
PHP 8.4 syntax lint of first-party PHP files (excluding vendor/node_modules/backups/cache):
| Project under C:\xampp\htdocs | Files | Syntax errors |
|---|---:|---:|
| basel-ecommerce | 32 | 0 |
| DrawofDana | 32 | 0 |
| GoldenBracelets | 19 | 0 |
| php2 | 25 | 0 |
| ProductManger | 202 | 2 |
| TechFix | 44 | 0 |
| wedding-invitation | 30 | 0 |

ProductManger errors are in `scratch/inspect_pdf.php` (unclosed parenthesis) and `scratch/make_backup_zip.php` (unexpected equals). Both reproduce on PHP 8.2.12; these files were not changed. TechFix Composer platform requirements pass on 8.4. This is syntax/platform verification, **not** proof that every project's workflows work. Recursive Composer discovery in D: and htdocs found the perfume app, TechFix and temporary package-source manifests; this is not a complete inventory of every PHP script on the computer.

No deployment, Git push, dependency update, deletion of the old runtime, or changes to customer business records were performed.
