# Black & White — P02 Performance, Caching & Safe Load Testing Report

**Date**: 2026-12-23  
**Scope**: Performance Profiling, Query & Index Optimization, Asset & Caching Audit, Isolated MariaDB Concurrency & Load Verification (`F01–F19`, Admin/Sales Dashboards, Reporting)  
**Production Impact**: Zero mutation to `black_white` MariaDB schema/data, zero driver changes (`CACHE_STORE=database`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database` preserved), no S01 or deployment actions executed.

---

## 1. Executive Summary

Using an isolated synthetic benchmark database (`120` published products, `240` active variants, `30` orders) and an isolated multi-process/multi-threaded `MariaDB 10.4.32` + `Apache 2.4.58` test environment (`127.0.0.1:33317` / `127.0.0.1:18088`), **P02** identified and resolved confirmed backend N+1 queries, redundant schema-inspection scans, duplicate dashboard/report aggregates, missing database indexes, **two HTTP 500 report bugs**, and a **MariaDB 10.4 migration blocker** (`SQLSTATE[42000]: 1067 Invalid default value for 'recorded_at'`).

### Confirmed Improvements (Same Dataset & Harness)
- **Fixed Two Production-Latent HTTP 500 Report Crashes**:
  - `GET /admin/reports/inventory`: `500` -> **`200 OK` (`9 Q`, `3.03ms` SQL)** by adding missing `InventoryMovement::order(): BelongsTo`.
  - `GET /admin/reports/promotions`: `500` -> **`200 OK` (`6 Q`, `0.82ms` SQL)** by replacing invalid `Coupon::withTrashed()` (`Coupon` uses `status`, not `SoftDeletes`) and batching `4*N` / `N` loops into grouped queries.
- **Query & SQL Time Reductions**:
  - `Guest / Wholesale Home /`: `62 Q` (`78.81ms` / `77.41ms` SQL) -> **`59 Q` (`12.56ms` / `14.46ms` SQL)** (eliminated duplicate `Schema` table/column scans via request-scoped `RequestSchema` and avoided redundant `hasAnyQualifyingProduct()` correlated subquery when `priceBracketQuery()` already returned rows).
  - `Product Detail`: `18 Q` (`5` dup) -> **`14 Q` (`1` dup)** by eager-loading `activeVariants.offerAllocations.offer`.
  - `Cart Quote` (`3` lines + coupon): `27 Q` (`9` dup) -> **`23 Q` (`5` dup)** (`2*N` N+1 offer-allocation queries eliminated regardless of cart size).
  - `Search Suggestions`: `12 Q` (`5` dup) -> **`10 Q` (`3` dup)** (`O(N)` per-suggestion lookups converted to `<= 3` batched `whereIn` lookups).
  - `Admin Dashboard`: `25 Q` (`13.35ms` SQL) -> **`20 Q` (`2.19ms` SQL)** (`0` duplicate queries; consolidated payment method sums, refund review aggregates, merchant counts, and reused audience breakdown sum).
  - `Admin Reports Employees`: `6 Q` (`2` dup, `O(2N)` scaling) -> **`4 Q` (`0` dup, flat `O(1)` scaling)** across any employee count.
- **MariaDB 10.4 Compatibility & Concurrency**:
  - Fixed `2026_12_24_000002_create_order_return_inquiries.php` (`reported_at` & `recorded_at` `->useCurrent()`) after MariaDB 10.4 (`explicit_defaults_for_timestamp=OFF`) rejected migration execution with error `1067`.
  - Added `2026_12_27_000001_add_p02_performance_indexes.php` and verified via MariaDB `EXPLAIN` (`orders_submitted_at_idx`, `orders_confirmed_at_idx`, `order_hist_actor_time_action_idx`, `order_pay_recorder_time_idx`).
  - Re-ran full **10-test multi-process MariaDB Concurrency Suite**: **`10/10` tests, `37` assertions passed** in `03:19.800`.

---

## 2. Modified Files & Migrations

| File | Change |
| :--- | :--- |
| [RequestSchema.php](file:///d:/عطر/app/Support/RequestSchema.php) | New request-scoped `Schema::hasTable` / `hasColumn` memoizer (`request()->attributes`) so schema checks execute at most once per request without cross-test pollution. |
| [2026_12_27_000001_add_p02_performance_indexes.php](file:///d:/عطر/database/migrations/2026_12_27_000001_add_p02_performance_indexes.php) | Reversible migration adding `orders` date indexes (`submitted_at`, `confirmed_at`, `delivered_at`), `product_variants` composite `(product_id, is_active, deleted_at, stock_quantity)`, `order_histories` covering index `(actor_id, created_at, action)`, and `order_payments` covering index `(recorded_by, created_at)`. |
| [2026_12_24_000002_create_order_return_inquiries.php](file:///d:/عطر/database/migrations/2026_12_24_000002_create_order_return_inquiries.php) | Added `->useCurrent()` to `reported_at` and `recorded_at` to fix MariaDB 10.4 error `1067` on `explicit_defaults_for_timestamp=OFF`. |
| [CatalogController.php](file:///d:/عطر/app/Http/Controllers/CatalogController.php) | Eager-loaded `activeVariants.offerAllocations.offer` on PDP (`show()`). |
| [CouponService.php](file:///d:/عطر/app/Services/CouponService.php) | Eager-loaded `offerAllocations.offer` in `quoteLines()`. |
| [SearchService.php](file:///d:/عطر/app/Services/SearchService.php) | Batch-loaded `Product`/`Brand`/`Category` targets in `activeSuggestions()`. |
| [FinancialService.php](file:///d:/عطر/app/Services/FinancialService.php) | Consolidated 3 `order_payments` aggregate queries into 1 conditional sum (`->setEagerLoads([])->reorder()`) safe under `ONLY_FULL_GROUP_BY`. |
| [ReportingService.php](file:///d:/عطر/app/Services/ReportingService.php) | Consolidated `dashboard()` queries; converted `transferAccountSummary()`, `employeeActivity()`, `couponReport()`, and `offerReport()` from `O(N)` loops to grouped SQL queries; replaced `Coupon::withTrashed()`. |
| [InventoryMovement.php](file:///d:/عطر/app/Models/InventoryMovement.php) | Added `order(): BelongsTo` matching `order_id` FK. |
| [web.php](file:///d:/عطر/routes/web.php), [HomePicksService.php](file:///d:/عطر/app/Services/HomePicksService.php), [HomePriceFilterService.php](file:///d:/عطر/app/Services/HomePriceFilterService.php), [CatalogService.php](file:///d:/عطر/app/Services/CatalogService.php), [WholesaleSetting.php](file:///d:/عطر/app/Models/WholesaleSetting.php) | Switched runtime table/column checks to `RequestSchema`; ordered `/` F10 price filter pagination before `hasAnyQualifyingProduct()` fallback and cleared eager-loads/orderBy on `exists()`. |

---

## 3. Verification Summary (Run After Final Code & Migration Edits)

- **Laravel Pint (`C:\xampp\php\php.exe vendor/bin/pint --test`)**: **PASSED** (`exit 0`).
- **Vite Production Build (`npm run build`)**: **PASSED** (`vite v7.3.8`, `91` modules, `3.01s`).
- **PWA Cache Boundary (`node tests/pwa-cache.test.cjs`)**: **PASSED** (`1/1` passed, `63.80ms`).
- **Full Isolated PHPUnit Suite (`C:\xampp\php\php.exe vendor/bin/phpunit`)**: **PASSED** (`110 tests, 1213 assertions`, `00:49.220`).
- **MariaDB Concurrency Integration Suite (`tests/Integration/ConcurrencyIntegrationTest.php`, port `33317`)**: **PASSED** (`10 tests, 37 assertions`, `03:19.800`).
- **Loopback Apache + MariaDB Load & Replay Test (`127.0.0.1:18088` -> `127.0.0.1:33317`)**:
  - `5` concurrent identical `POST /checkout` requests with same `idempotency_key`: **5/5 HTTP `201`** returning identical `order_number` `BW-20261223-NKRJBI`, `1` order persisted in DB.
  - Browse/search concurrency (`1`, `5`, `10`, `20` concurrent workers): **100% HTTP `200`, `0` errors** once `APP_KEY` was supplied via `SetEnv` (see Windows ZTS `Dotenv` finding in [LOAD_TEST_RESULTS.md](file:///d:/عطر/docs/P02/LOAD_TEST_RESULTS.md)).
  - Cart quote concurrency (`1`, `5` concurrent workers `100% HTTP 200`; `10` workers `23` HTTP `200` + `7` expected HTTP `429` throttle responses).

---

## 4. Open Issues, Limitations & Next Steps

1. **Windows Multi-Threaded ZTS `mod_php` vs Linux PHP-FPM**: Running `httpd` with `php8apache2_4.dll` without pre-set `APP_KEY` triggered `1/25` `MissingAppKeyException` at `concurrency=5` due to per-request `Dotenv` `putenv()` contention across threads. On production Linux hosting, run **PHP-FPM** + `php artisan config:cache` so `.env` is compiled once and not parsed per request.
2. **Search Leading-Wildcard Query**: `SearchService::autocomplete` uses `LIKE '%query%'` across localized names/descriptions/brand/categories, which prevents B-tree prefix index usage (`EXPLAIN` confirmed `type=ALL` scan). Left unchanged per P02 business-rule preservation (`search` substring matching).
3. **Hostinger Plan Unverified**: Deployment requirements are documented in [HOSTING_REQUIREMENTS.md](file:///d:/عطر/docs/P02/HOSTING_REQUIREMENTS.md); actual Hostinger Unlimited `max_user_connections`, PHP workers, cron, and `symlink` availability must be inspected before go-live.
4. **Companion Reports**:
   - [PERFORMANCE_BASELINE.md](file:///d:/عطر/docs/P02/PERFORMANCE_BASELINE.md)
   - [LOAD_TEST_RESULTS.md](file:///d:/عطر/docs/P02/LOAD_TEST_RESULTS.md)
   - [CACHING_REVIEW.md](file:///d:/عطر/docs/P02/CACHING_REVIEW.md)
   - [HOSTING_REQUIREMENTS.md](file:///d:/عطر/docs/P02/HOSTING_REQUIREMENTS.md)
