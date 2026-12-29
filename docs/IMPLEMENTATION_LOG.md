# Implementation log

## PERFORMANCE 02 — Local HTTP, browser and product upload

See [PERFORMANCE_02.md](PERFORMANCE_02.md) for the isolated MariaDB measurements, PHP CLI startup option, browser limitations and outstanding order notification assertion. For the admin product form, preserve creation_command across retries of the same creation attempt and issue a fresh UUID for a new product. Upload retries target the saved ID. Rebuild the Vite manifest together with the Blade layout when changing page entries.

## OFFERS 02 — storefront promotional offers display for customers and merchants (2026-12-25)

Implemented Stage 2 of the promotional offers system (audience-isolated storefront presentation on homepage, all-offers page, and offer details page) without enabling cart/order calculation, gift claiming, or usage/stock reservation (`OFFERS 03`).

- **Storefront Service, Routing & Feature Control**:
  - Added `config/promotions.php` (`storefront_enabled` via `PROMOTIONAL_OFFERS_STOREFRONT_ENABLED`, `cart_calculation_enabled = false`) and `.env.example` entry to allow hiding the storefront promotional-offers experience in production prior to `OFFERS 03`.
  - Refined `PromotionalOffer::localized()` so empty-string translations safely fall back in the project's canonical order (`locale -> ar -> en -> he`) without machine translation, and aligned English ILS currency labels in `lang/en/promotional_offers.php` with the store's `₪` convention.
  - Added `App\Services\PromotionalOfferStorefrontService` enforcing server-side audience resolution (`PricingAudience::resolve()`), active time-window boundaries (`starts_at <= now() < ends_at`), confirmed target/bundle availability checks (excluding broken offers whose required targets/bundle items are unpublished/deleted/deactivated), batched authentic `ProductImage` resolution with zero fabricated imagery, and paginated audience-priced product/gift grids (`products_page`, `gifts_page`) via `CatalogService::presentProduct()`.
  - Added `App\Http\Controllers\PromotionalOfferController`, public routes `GET /promotional-offers` (`promotional-offers.index`) and `GET /promotional-offers/{promotionalOffer}` (`promotional-offers.show`), `?lang=ar|en|he` support in `SetLocale`, and `Cache-Control: private, no-store` + `Vary: Cookie` headers across `/`, `/promotional-offers`, and `/promotional-offers/{id}` (`404` on cross-audience or inactive/expired/unfulfillable direct URLs).
- **Views, Navigation, Styling & Privacy**:
  - Added `<x-home-promotional-offers>` (rendered on `resources/views/home.blade.php`), `<x-promotional-offer-card>`, `resources/views/promotions/storefront/{index,show}.blade.php`, navigation links in `f01-header.blade.php` and `storefront-footer.blade.php`, `resources/css/promotional-offers.css` (imported in `app.css`), and 3-locale `storefront` keys in `lang/{ar,en,he}/promotional_offers.php`.
  - Isolated mixed RTL/LTR names, brand/category/variant labels, dates, and `₪` amounts with `<bdi>`, preserved existing `<x-product-card>` unit pricing/controls, omitted any misleading offer-apply/claim buttons, displayed transparent Stage 2 preview & non-reservation notices, kept `<meta name="robots" content="noindex, nofollow">` on `/promotional-offers*`, and verified Service Worker non-interception in `tests/pwa-cache.test.cjs`.
- **Verification**:
  - Added `tests/Feature/PromotionalOffersStorefrontTest.php` (`4 tests, 109 assertions`) covering retail/wholesale audience isolation, pending/rejected/inactive merchant exclusion, login/logout audience switching, cross-audience & out-of-window/broken `404`, 3-locale RTL/LTR + empty states + `<bdi>` + authentic image vs. visual fallback + gift/bundle details, private cache headers, SEO/sitemap non-leakage, `storefront_enabled = false` gate, and intact `/cart/quote` + `PricingService`.
  - Full PHPUnit suite (`129 tests, 1553 assertions`, `OK`, `72.90 s`), Pint (`passed`), Vite build (`92 modules`, `3.21s`), and PWA cache test (`1/1`) all passed. No new database migration was required for Stage 2 (`2026_12_28_000001_create_promotional_offers_tables` from `OFFERS 01` remains pending on local MariaDB).

## OFFERS 01 — promotional offers & rules management (2026-12-25)

Implemented Stage 1 of the new promotional offers system (admin management and rule definitions) without modifying existing unit-level product discounts (`offers`), coupons, cart, checkout, or order calculation behavior.

- **Schema & Models**:
  - Added reversible migration `database/migrations/2026_12_28_000001_create_promotional_offers_tables.php` creating `promotional_offers`, `promotional_offer_targets`, `promotional_offer_bundle_items`, and `promotional_offer_audits`.
  - Added `App\Models\PromotionalOffer`, `PromotionalOfferTarget`, `PromotionalOfferBundleItem`, and `PromotionalOfferAudit` with strict single-audience isolation (`retail` vs. approved `wholesale` via `PricingAudience::resolve()`), `displayStatus()`, dynamic category/brand `matchesVariant()`, and integer agorot `rule_config` storage.
  - Added the 4 new tables to `config/backup.php` (`included_tables`).
- **Validation, Service & Admin UI**:
  - Added `App\Http\Requests\PromotionalOfferRequest` enforcing manual AR/EN/HE names and descriptions, `Asia/Hebron` -> UTC schedule conversion, exact integer agorot conversion via `App\Support\Money::toAgorot()`, non-contradictory usage/price limits, bundle minimum-unit & duplicate checks, and explicit wholesale variant price verification.
  - Added `App\Services\PromotionalOfferService` (transactional CRUD, activate/pause with optimistic locking, audit logging, and localized human-readable `summarizeRule()` preview).
  - Added `App\Http\Controllers\Admin\PromotionalOfferController`, 11 admin routes under `/admin/promotional-offers` gated by `promotions.manage_discounts` (and `reports.view_audit` for `/history`), sidebar link in `resources/views/components/admin-nav.blade.php`, localized Blade views under `resources/views/promotions/admin/{index,form,show,history}.blade.php`, interactive JS in `resources/js/promotional-offer-admin.js` (imported in `resources/js/admin.js`), styling in `resources/css/admin.css`, and full 3-locale dictionaries in `lang/{ar,en,he}/promotional_offers.php`.
- **Tests & Verification**:
  - Added `tests/Feature/PromotionalOffersTest.php` (`6 tests`) covering server-side RBAC, CRUD/activate/pause/audit for all three offer types (`quantity_fixed_price`, `buy_x_get_y_gift`, `fixed_price_bundle`), retail/wholesale isolation & unapproved merchant exclusion, dynamic category/brand targeting for future products, contradictory rule rejection, and immutability of historical orders + intact `PricingService` / `OfferService` / `CouponService`.
  - Verified: full PHPUnit suite (`125 tests, 1444 assertions`, `OK`, SQLite `:memory:`), `vendor/bin/pint --test` (`passed`), `npm run build` (`92 modules`, `4.90s`, `OK`), `node --check` on JS modules (`OK`), and `php -l` on all new PHP files (`OK`).
  - Local MariaDB status: `php artisan migrate:status` shows `2026_12_28_000001_create_promotional_offers_tables` as `Pending` alongside 5 earlier pending migrations (`2026_12_24`–`2026_12_27`); no live database data was altered. No git push or deployment was performed.

## SEO01 — search engine optimization and product sharing (2026-12-23)

Audited and refined storefront technical SEO, localized metadata, canonical/hreflang rules, `sitemap.xml` / `robots.txt`, and social-sharing + retail JSON-LD output without changing approved UI design, commercial rules, or database data.

- **SEO & Sharing Improvements**:
  - Updated `app/Http/Middleware/SetLocale.php` to honor `?lang=ar|en|he` on `info.*` public routes alongside `home` and `catalog.*`.
  - Enhanced `app/Support/StorefrontSeo.php` and `app/Http/Controllers/CatalogController.php`: normalized relative media/share image paths to absolute `config('app.url')` URLs; omitted empty locale translations in `availableLocales()`; removed redirecting `/catalog/brands` and `/catalog/brands/{id}` entries from `sitemap.xml` in favor of canonical `/catalog?brands[0]=id` (`301` redirect preserving `lang`); restricted `/catalog/products/slug/{slug}` strictly to `Product::published()` (`404` on draft/archived); added localized homepage, info, collection, category, and single-brand metadata via `lang/{ar,en,he}/seo.php`; added homepage `Organization` + `WebSite` JSON-LD and `sku`/`itemCondition`/absolute `image` on retail-only `Product` JSON-LD; marked internal search (`?q=`) and duplicate multi-filter queries `noindex, follow` without `hreflang` tags.
  - Updated `resources/views/components/layout.blade.php`, `admin-layout.blade.php`, `home.blade.php`, `catalog/storefront/{index,show}.blade.php`, `info/page.blade.php`, `product-card.blade.php`, `resources/js/share.js`, and `routes/web.php` (`Disallow: /search` in `/robots.txt`).
  - Expanded `tests/Feature/StorefrontSeoTest.php` (`3 tests, 83 assertions`) covering XML syntax validation, JSON-LD parsing, wholesale isolation in structured data, filter `noindex`, info locales, unpublished slug `404`, and `og:image` sharing tags.
- **Verification**: Pint (`passed`), Vite build (`2.71s`, `91` modules), PWA cache test (`1/1`), and complete PHPUnit suite (`116 tests, 1325 assertions`, `36.79 s`) passed. Subsequently upgraded `league/commonmark` (`2.10.13 => 2.11.1`, `composer audit` `0` advisories), excluded `customer_password_recovery_tokens` from `config/backup.php`, and documented backup encryption-at-rest blocker and offline recovery procedure in `docs/BACKUP_RESTORE.md` and `docs/S01/`.
- **Deliverables**: `docs/SEO01/{FINAL_SEO_REPORT,SEO_CHECKLIST,SEO_TEST_EVIDENCE}.md`.

## S01 — security, authorization and sensitive data audit (2026-12-23)

Performed an evidence-based defensive security audit across authentication, sessions, owner/employee/merchant RBAC, retail vs. wholesale confidentiality, input/output handling, pricing/coupon/inventory concurrency, payments/refunds, uploads, XLSX exports, backups/restore, notifications/WhatsApp outbox, PWA caching, and dependency manifests without modifying live data (`black_white`) or pushing/deploying.

- **Security Fixes & Hardening**:
  - Added `app/Http/Middleware/SecurityHeaders.php` (registered in `bootstrap/app.php`) and `public/.htaccess` headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, default `Referrer-Policy: strict-origin-when-cross-origin` preserving `no-referrer` on recovery views).
  - Hardened `AccountController::resolveSafeIntendedUrl()` against backslash, ASCII control-character, double-slash, embedded-credential, and customer cross-guard open-redirect vectors.
  - Gated `financial_review_reason` and `paid_amount_agorot` in `resources/views/orders/admin/show.blade.php` inside `@can('payments.view')`.
  - Added strict query validation (`date_format:Y-m-d`, enums, bounds) across `Admin\ReportController` endpoints (eliminating HTTP `500` on malformed dates) and explicit `Cache-Control: private, no-store` headers on `exportOrders` / `exportPayments`.
  - Fixed PHP 8.2 `Indirect modification of overloaded property App\Models\MediaAsset::$variants` crash in `MediaAsset::url()` uncovered during MariaDB backup/restore verification, and guarded unreadable temp reads in `MediaService::storeImage()`.
  - Added `tests/Feature/SecurityAuditRegressionTest.php` (`5 tests, 46 assertions`).
- **Verification**: After final edits, Pint (`passed`), Vite build (`3.36s`), PWA cache test (`1/1`), full PHPUnit (`115 tests, 1259 assertions`), isolated MariaDB `10.4.32` (`33317`) `BackupRestoreIntegrationTest` (`1/1`, `17` assertions), `ConcurrencyIntegrationTest` (`10/10`, `37` assertions), and `npm audit --json` (`0` vulnerabilities) all passed. `composer audit --no-interaction` reported `1` Medium upstream advisory (`league/commonmark` `2.10.13`, `PKSA-pfdn-kcbw-n4m7`), retained as an open pre-launch task after confirming indirect framework paths (`Illuminate\Mail\Markdown`, `Str::markdown`) and a clean `--dry-run` upgrade to `2.11.1`.
- **Deliverables**: `docs/S01/{FINAL_SECURITY_REPORT,SECURITY_FINDINGS,AUTHORIZATION_MATRIX,TEST_EVIDENCE}.md`.

## P02 — performance, caching and safe load testing (2026-12-23)

Conducted performance profiling, DB/query optimization, caching/PWA review, and isolated MariaDB concurrency + Apache load testing without altering production data (`black_white`), business rules, or active session/cache/queue drivers.

- **Performance & Bug Fixes**:
  - Added `App\Support\RequestSchema` to memoize `Schema::hasTable`/`hasColumn` checks per HTTP request (`routes/web.php`, `CatalogService`, `HomePicksService`, `HomePriceFilterService`, `WholesaleSetting`) and avoided redundant `hasAnyQualifyingProduct()` correlated subqueries on `/` when the primary `priceBracketQuery()` page already returns items.
  - Added `offerAllocations.offer` eager loading in `CatalogController::show()` and `CouponService::quoteLines()` to eliminate `2*N` offer lazy-loads on PDP and `/cart/quote` + `/checkout`.
  - Converted `SearchService::activeSuggestions()` from `O(N)` per-suggestion queries to `<= 3` batched `whereIn` queries.
  - Consolidated `FinancialService::reportingAggregates()` (3 queries -> 1) and `ReportingService` (`dashboard()`, `transferAccountSummary()`, `employeeActivity()`, `couponReport()`, `offerReport()`) from `O(N)` loops to grouped SQL aggregations; fixed two HTTP 500 crashes by adding `InventoryMovement::order(): BelongsTo` and replacing invalid `Coupon::withTrashed()` with `Coupon::query()`.
  - Added reversible `database/migrations/2026_12_27_000001_add_p02_performance_indexes.php` (`orders` date indexes, `product_variants` availability composite, `order_histories` and `order_payments` employee covering indexes) and fixed MariaDB 10.4 compatibility (`1067 Invalid default value for 'recorded_at'`) in `database/migrations/2026_12_24_000002_create_order_return_inquiries.php`.
- **Verification**: Full isolated PHPUnit (`110 tests, 1213 assertions`), Pint (`passed`), Vite build (`91 modules`, `3.01s`), PWA cache test (`1/1`), MariaDB 10.4.32 multi-process concurrency suite on port `33317` (`10 tests, 37 assertions`), MariaDB `EXPLAIN` plan checks on `bw_loadtest_p02`, and isolated Apache `2.4.58` loopback load/idempotency tests (`5/5` checkout replay -> `1` persisted order; `1/5/10/20` browse/search `0` errors with pre-set `APP_KEY`).
- **Deliverables**: `docs/P02/{FINAL_P02_REPORT,PERFORMANCE_BASELINE,LOAD_TEST_RESULTS,CACHING_REVIEW,HOSTING_REQUIREMENTS}.md`.

F03/F04 share the F02 rail/card and existing product selection and banner workflow. See FRONTEND_F03_F04_REPORT.md for test results and outstanding admin configuration, media, browser and load checks. Video looping continues while the page is open subject to browser behavior and manual pause.

Frontend F02 adds the selected-perfumes rail and reusable product cards, an additive selection flag, existing banner workflow integration and responsive supplied assets. See FRONTEND_F02_REPORT.md for testing, migration requirement and remaining media-management / browser checks.

Frontend F01 public UI is implemented in the shared Blade layout, with responsive panels, theme, localized fonts and owner video derivatives. See `FRONTEND_F01_REPORT.md` for measurements, verification and browser-environment limitations. No backend business logic changed.

## Isolated backend/MariaDB pressure test — 2026-12-18

Follow-up (2026-12-18): A guarded loopback Apache wrapper and independent MariaDB schema `bw_loadtest_c3d84a28` were used. `Product::availabilityState()` now consumes loaded `activeVariants`, removing the catalog N+1. A valid post-fix browse sweep measured catalog 8 queries/request (previous median 28) and search 3 queries/request (previous 24–26). It completed 1–20 concurrent users with HTTP 200, then Apache logged `AH00326` thread exhaustion; no `AH00428`/3221225477 was reproduced. The first follow-up attempt with a missing app key was excluded.

`OrderService::persistOrder` now locks the delivery-region row immediately before `Order::create`, because foreign-key checks otherwise acquire shared region locks and a later exclusive upgrade can deadlock. The locked region is refreshed after insert to detect an in-transaction fee change and roll back order/idempotency/outbox writes. MariaDB concurrency coverage added a trigger-driven region fee change and passed 9 tests/30 assertions.

Added reusable guarded load-test assets under `tests/load-test/`: the browser harness accepts only `http://127.0.0.1:33318`, supports browse/checkout/mixed modes, and the server wrapper requires isolated mode, `loadtest`, loopback host, port 33317 and a `bw_loadtest_` database name. Added `docs/load-test-evidence/results-followup.json`, `results-checkout-fixed.json`, `results-mixed-fixed.json`, and `mariadb-search-explain.txt`.

See `LOAD_TEST_REPORT.md` for commands, environment and limitations. Used independent MariaDB data directory/schema `bw_loadtest`, loopback-only ports, 500 synthetic products/1,500 variants and disabled outbound delivery. All 375 checkout submissions returned 201 and persisted as distinct orders. Highest measured short-burst throughput: 28.1 orders/s at 32 concurrent guests; 64 guests succeeded with submit P95 1.571 seconds. Row-lock waits increased; the shared delivery-region row is a candidate for profiling.

The earlier browsing sweeps failed with native Apache/PHP worker crashes (exit 3221225477), including without OPcache and keep-alive. The follow-up did not reproduce that native crash, but Apache thread exhaustion/transport failure at higher concurrency remains unresolved. Browsing/whole-system capacity remains unverified and requires production-like isolated retesting. No application/coupon business rules changed. Full PHPUnit and Pint were rerun after the final lock-order fix; npm build was not required because no frontend/build files changed. Temporary Apache/MariaDB processes and disposable data are stopped/removed at task completion.

Changed files: `app/Models/Product.php`, `app/Services/OrderService.php`, `tests/Feature/CatalogTest.php`, `tests/Integration/ConcurrencyIntegrationTest.php`, `tests/load-test/{bench.mjs,guarded-server.php}`, `docs/LOAD_TEST_REPORT.md`, `docs/PROJECT_CONTEXT.md`, `docs/IMPLEMENTATION_LOG.md`, `docs/FINAL_QA_REPORT.md`, and sanitized `docs/load-test-evidence/{results.json,results4.json,results5.json,results6.json,results-followup.json,results-checkout-fixed.json,results-mixed-fixed.json,mariadb-search-explain.txt,apache-crash.txt}`. Interrupted diagnostic runs are identified in the report. No deployment performed.

Prompt 12.2 commercial, financial and recovery corrections are tracked in REQUIREMENTS_TRACEABILITY.md. See FINAL_QA_REPORT.md for execution results and remaining limitations.

The order edit PATCH contract now returns a 409 review with both totals for commercial changes and commits only after confirmation. The live restore endpoint stays disabled. The MariaDB suite supports BW_CONCURRENCY_PORT so destructive fixture resets can run against a disposable server rather than the project database.

Stage 12 verification and open items are recorded in FINAL_QA_REPORT.md. See DEPLOYMENT_GUIDE.md and FRONTEND_HANDOVER.md for the release and UI contracts.

## Stage 12.1 — critical backend verification and corrective review (2026-12-17)

Added genuine MariaDB concurrency integration tests using separate PHP processes and database connections. The suite covered final coupon usage, limited-inventory confirmation, confirm/cancel races, duplicate restoration, duplicate payment, concurrent refund completion, stale employee edits and duplicate order creation/receipt events. It passed 8 tests with 26 assertions. Fixed payment duplicate replay handling after an order lock and enabled safe deadlock retries.

Added an isolated MariaDB backup/restore rehearsal with separate source and target schemas. It covered database records, payment records, inventory movements, coupon reservations, employee permissions, product/banner media references and media files. It passed 1 test with 15 assertions. Fixed media restoration: backup entries now include the disk name and `RestoreService` verifies/restores media files.

Regenerated the Composer autoloader and verified standard lockfile installation in a separate temporary directory. The alternate-directory install installed 112 packages and package discovery passed with no local `Z:` or workspace path in the generated autoloader.

Added localization and SEO audit tests. Key parity passed for Arabic, English and Hebrew, fixed Blade text was recursively localized, retail JSON-LD was verified without wholesale price leakage, Latin product names use `bdi dir="auto"` in RTL pages, and localized product slugs redirect with HTTP 301 to retained product-ID URLs.

The existing external Git remote was removed during repository protection review. No code was published or pushed by this corrective review.

## Stage 01 — foundation (2026-12-16)

Inspected the Laravel skeleton, manifests, lockfiles, routes, configuration, migrations, user model/factory, tests and existing assets. No prior handover docs or Git repository were present. The existing .env was left untouched and its contents were not disclosed. No migration or database write was performed.

Added a session locale middleware, validated locale switch and dictionaries, public and admin layout components, placeholder home, MySQL example configuration, UTC/business timezone and isolated database/locale feature tests. No speculative product schemas or exposed admin routes were added. Arabic default, home redirect after language change, and integer minor units or DECIMAL with half-up rounding are documented assumptions.

Changed files: .env.example; config/app.php; bootstrap/app.php; routes/web.php; app/Http/Middleware/SetLocale.php; app/Http/Requests/UpdateLocaleRequest.php; app/Http/Controllers/LocaleController.php; resources/views/components/layout.blade.php; resources/views/components/admin-layout.blade.php; resources/views/home.blade.php; lang/ar/ui.php; lang/en/ui.php; lang/he/ui.php; phpunit.xml; tests/Feature/LocaleTest.php; tests/Feature/DatabaseIsolationTest.php; docs/PROJECT_CONTEXT.md; docs/BUSINESS_RULES.md; docs/UI_CONTRACT.md; docs/IMPLEMENTATION_LOG.md.

Verification: `composer validate --no-check-publish` and `composer check-platform-reqs --lock` passed. PHP 8.2.12 has PDO MySQL, PDO SQLite, GD, fileinfo, ZIP and Intl. PHP syntax checks passed for the initial changed PHP files. `npm install --ignore-scripts --no-audit --no-fund` reported up to date. Composer install failed: Packagist DNS could not resolve repo.packagist.org (curl error 6), and downloads reported permission denied writing vendor/composer temporary zip files. `php artisan --version` and `php artisan test` failed because vendor/autoload.php is missing. Framework version and runtime behavior remain unverified. Restore network and writable Composer temporary paths, retry `composer install --no-interaction --prefer-dist`, then run `php artisan --version`, `php artisan test`, `vendor/bin/pint --test`, and, after configuring a dedicated database, `php artisan migrate`.

`npm run build` succeeded with Vite 7.3.8; `php -l tests/Feature/DatabaseIsolationTest.php` also passed. The generated public/build files are ignored by the existing .gitignore. The default Composer setup script generates a key and runs migrations, so use the explicit setup steps in PROJECT_CONTEXT.md for an existing environment.

No Git metadata exists here, so tracked/committed secrets and a Git diff cannot be verified. .gitignore excludes .env and the example contains no real secret. See PROJECT_CONTEXT.md for next-stage integration and deployment notes.

## Stage 01 verification follow-up

Recovered Laravel's runtime dependencies from the original lockfile and verified `php artisan --version` (12.77.0) and `php artisan route:list`. A loopback HTTP smoke check used cookies and CSRF tokens to switch languages. Fresh home requests preserved Arabic RTL, Hebrew RTL and English LTR.

Initialized a disposable XAMPP MariaDB 10.4.32 instance on loopback and created the `black_white_stage01` schema. With `DB_CONNECTION=mysql` and a temporary `DB_URL` pointing at that schema, `php artisan migrate --no-interaction` applied all three stock migrations. `php artisan migrate:status` listed users, cache and jobs as ran in batch 1. This used separate data files and environment overrides.

PHP on this Windows machine reported the Unicode workspace cache directories as unwritable even though direct writes worked. A temporary ASCII drive mapping made the writability check pass. Runtime verification used `APP_PACKAGES_CACHE`, `APP_SERVICES_CACHE` and `VIEW_COMPILED_PATH` in a writable temp directory. `bootstrap/app.php` registers the Windows temp-drive prefix so Laravel recognizes these absolute cache paths. `tests/TestCase.php` now supplies a disposable random test key, independent of the local application key. The existing local .env still needs an application key before ordinary HTTP use.

From a temporary ASCII drive mapping to the workspace, `php vendor/bin/phpunit --filter LocaleTest` passed on PHPUnit 11.5.58 with 2 tests and 15 assertions. To reproduce on Windows, map an unused drive letter with `subst Y: (Get-Location).Path` in PowerShell, run the command from `Y:\` and remove the mapping with `subst Y: /D` from another drive. The handover changes also include `app/Http/Requests/UpdateLocaleRequest.php` formatting and `docs/PROJECT_CONTEXT.md`. No project manifest or lockfile was changed.

The full locked `composer install --no-interaction --prefer-dist --no-progress` remains incomplete. The retry through the mapped drive found the Faker archive but stalled downloading `laravel/pint` v1.30.7. A direct HTTPS request to the exact locked GitHub archive timed out with curl error 28 after 50 seconds and 532,048 of 43,918,759 bytes. The PHPUnit dependencies used for the locale check were installed from their original pinned versions using a temporary manifest that omitted the two initially unavailable development packages. The full suite and Pint are pending a successful full install.

## Stage 02 — accounts and permissions (2026-12-17)

Added account migration, session authentication, interactive owner setup, merchant applications and decisions, employee management, permission registry and policies, pricing audience resolver, session revocation, audit records, localized screens and account tests. Main changes are in app/Events, app/Http/Controllers, app/Http/Middleware, app/Http/Requests, app/Models, app/Policies, app/Providers, app/Services, app/Support, bootstrap/app.php, database/migrations/2026_12_17_000001_add_account_management.php, routes, resources/views/accounts, resources/views/components, resources/js, resources/css, lang/ar, lang/en, lang/he, tests/Feature/AccountsTest.php and the five handover documents.

On an isolated MariaDB 10.4.32 instance, `php artisan migrate --no-interaction` and `php artisan migrate:status` passed, including migration of a pre-existing email account and the unique owner and username indexes. `php artisan route:list` and `npm run build` passed. `php artisan test --filter=AccountsTest` passed 7 tests and 127 assertions using an ASCII drive mapping.

The initial full `php artisan test` had 7 failures and 5 passes: six account tests had a test fixture typo, corrected and rerun successfully, while DatabaseIsolationTest failed because Faker was not installed in the incomplete Composer development dependency set. The complete suite has not been rerun after that fix. Full `composer install` and Pint remain blocked as documented above. Complete Composer installation before rerunning `php artisan test` and `vendor/bin/pint --test`.

Local setup: configure the existing .env and dedicated database, install locked dependencies, run `php artisan migrate`, then interactively run `php artisan accounts:create-owner`. The existing blank APP_KEY must be generated only for a fresh installation. On this Windows installation use an ASCII drive mapping as documented above. No real database migration or owner creation was performed.

## Stage 02 dependency and check follow-up (2026-12-17)

Installed all locked Composer dependencies, including Faker v1.24.1 and Pint v1.30.7. GitHub's Pint archive was downloaded from the locked commit and its included executable matched the separately downloaded official executable by SHA-256. The standard optimized autoload generation stalled for several minutes on this Windows workspace and was interrupted. `composer install --no-interaction --prefer-dist --no-progress --no-autoloader` then confirmed nothing remained to install, update or remove. A temporary copy of composer.json with only optimize-autoloader disabled was used for `composer dump-autoload --no-interaction`; Laravel package discovery succeeded. The original composer.json and composer.lock remain unchanged. The resulting autoloader is unoptimized.

Pint corrected formatting in app/Http/Controllers/AccountController.php, app/Http/Middleware/VerifyAccountSession.php, app/Policies/AccountPolicy.php, app/Services/Accounts.php, app/Support/Permissions.php, lang/ar/ui.php, lang/en/ui.php, lang/he/ui.php, routes/console.php and tests/Feature/AccountsTest.php. After these fixes, `php vendor/bin/pint --test` passed and `php artisan test` passed 12 tests with 147 assertions. Both commands ran from a temporary ASCII drive mapping; the tests used the isolated SQLite in-memory configuration. This supersedes the earlier incomplete-suite and missing-Pint status above.

## Stage 03 — catalog, products, variants and inventory (2026-12-17)

Added unified catalog schema (`brands`, `categories`, `products`, `category_product`, `product_variants`, `product_images`, `inventory_movements`), `App\Support\Money` exact agorot helper, localized catalog models (`Brand`, `Category`, `Product`, `ProductVariant`, `ProductImage`, `InventoryMovement`) with `HasLocalizedAttributes` trait, `CatalogService`, `InventoryService`, Form Requests (`BrandRequest`, `CategoryRequest`, `ProductRequest`, `ProductVariantRequest`, `InventoryAdjustmentRequest`), admin controllers (`Admin\BrandController`, `Admin\CategoryController`, `Admin\ProductController`, `Admin\InventoryController`), storefront `CatalogController`, Blade views under `resources/views/catalog/admin` and `resources/views/catalog/storefront`, `lang/{ar,en,he}/catalog.php`, and feature tests (`tests/Feature/CatalogTest.php`, `tests/Feature/InventoryTest.php`).

Verification: `php artisan test` passed 24 tests with 221 assertions (isolated SQLite in-memory configuration via temporary ASCII drive mapping `Z:` because `vendor/composer/autoload_static.php` maps `App\` to `Z:\/app` on this Windows machine). `php vendor/bin/pint --test` passed. `npm run build` succeeded with Vite 7.3.8. Note: `2026_12_17_000002_create_catalog_tables.php` was executed in SQLite `:memory:` during tests; MariaDB migration and MySQL concurrency verification remain to be run against the local MariaDB instance when configured.

## Stage 04 — media, banners, search and performance (2026-12-17)

Added centralized media storage (`config/media.php`, `MediaAsset`, `MediaService`, `ProductImageService`), GD-based server-side image validation, EXIF orientation correction/stripping, WebP conversion and responsive sizing (`card` 400w, `detail` 800w, `gallery` 1400w, `desktop` 1600w, `mobile` 800w) without upscaling, shared-image reference protection on duplicated products, scheduled responsive `Banner` management (`BannerService`), manual localized `SearchSuggestion` management, Unicode-aware live `SearchService` with `public-search` rate limiting and audience price isolation, enhanced catalog filtering/sorting, and lightweight vanilla JS modules (`resources/js/gallery.js`, `resources/js/banner-slider.js`, `resources/js/search.js`).

Verification: `npm run build` succeeded with Vite 7.3.8 (66 modules). Feature tests (`tests/Feature/MediaBannersSearchTest.php`) and `php vendor/bin/pint --test` executed on SQLite `:memory:` via `subst Z:`. Note: MariaDB migration (`2026_12_17_000003_create_media_banners_search_tables.php`) and `php artisan storage:link` remain to be run against the local MariaDB/public storage environment when configured.

## Stage 05 — centralized pricing engine, offers and discounts (2026-12-17)

Added `2026_12_17_000004_create_pricing_offers_tables.php` (`offers`, `offer_category`, `offer_brand`, `offer_product`, `offer_variant`, `offer_variant_allocations` with `active_slot` virtual unique constraint, and `pricing_audits`), extended `App\Support\Money` with `toBasisPoints`, `applyPercentageDiscount`, and `multiply`, implemented `PricingService` (single source of truth + `quoteLine` revision detection + manual override contract) and `OfferService` (multi-scope targeting, conflict preview, partial replacement, scheduled eligibility, base-price change guard, audit logging), integrated effective-price filtering/sorting and `offers`/`daily_offers` collections into `CatalogService` and `SearchService`, and added `Admin\OfferController`, `OfferRequest`, `lang/{ar,en,he}/pricing.php`, admin offer views, and `tests/Feature/PricingOffersTest.php`.

Verification: Fixed `vendor/composer/autoload_static.php` project namespace paths (`Z:\` -> `__DIR__ . '/../..'`) so `php artisan` runs directly from `D:\عطر`, and generated local `APP_KEY`. Executed `php artisan test`, `php vendor/bin/pint --test`, and `npm run build` directly in `D:\عطر`. MariaDB migration and MySQL concurrency verification remain to be run against the local MariaDB instance when configured.

### Stage 03–04 local verification before Stage 05

Provisioned `black_white` on XAMPP MariaDB 10.4.32 with a dedicated loopback database account restricted to that schema. The private local .env now uses MariaDB through the Laravel mysql connection. All six migrations ran and were confirmed by migrate:status. Public storage is linked directly to the physical storage directory, so it works after the temporary drive mapping is removed.

Inventory retries now return the existing movement only if the actor, variant, movement type, quantity and reason match the original request. Reusing the key for a different adjustment returns HTTP 409. The regression test checks that a variant remains unchanged after a conflicting replay.

Verified `php artisan test` (28 tests, 276 assertions on isolated SQLite), `php vendor/bin/pint --test` and `npm run build` through an ASCII Windows drive mapping. Verified HTTP 200 on the home, catalog and autocomplete routes using the configured MariaDB database. The local database starts empty. To use admin screens, create the owner interactively with `php artisan accounts:create-owner`.

## Stage 06 — coupon engine, limits and reservations (2026-12-17)

Added `2026_12_17_000005_create_coupons_tables.php` with normalized unique coupon codes, audience-specific discount configuration, merchandise/delivery scopes, immutable reservation snapshots, unique order reservations, usage indexes and coupon audit history. Added `Coupon`, `CouponReservation`, `CouponAudit`, `PhoneNumber`, `CouponService`, `CouponRequest`, `CouponValidationRequest`, public coupon validation, admin coupon CRUD/status/archive routes/views, localized coupon dictionaries and reusable coupon-validator JavaScript.

`CouponService` reuses `PricingService::quoteLine`, resolves audience from server account state, calculates exact agorot discounts, allocates one coupon per product, compares fixed-per-order coupons globally, selects the highest valid delivery coupon and applies stable code tie-breaking. Reservations lock coupons in sorted ID order, validate reserved plus consumed capacity and phone limits inside a transaction, use a unique `(coupon_id, order_reference)` constraint and retry deadlocks. Consumption, release and return-to-reserved transitions are idempotent and audited.

Verification: `php artisan test --filter=CouponsTest` passed 9 tests and 26 assertions. `php artisan test` passed 43 tests and 377 assertions. `php vendor/bin/pint --test` passed after formatting all changed PHP files. `npm run build` succeeded with Vite 7.3.8 and 67 modules. MariaDB migration and live MySQL concurrency verification remain to be run against the configured local database; SQLite is the isolated test database used here.

## Stage 07 — cart, wishlist, checkout and order creation (2026-12-17)

Added `2026_12_17_000006_create_orders_tables.php` for database-backed delivery regions, orders, immutable order items, order history, scoped idempotency records and notification outbox rows. Added `DeliveryRegion`, `Order`, `OrderItem`, `OrderHistory`, `OrderIdempotency`, `NotificationOutbox`, `OrderService`, `CartController`, `CheckoutController`, `Admin\OrderController`, `Admin\DeliveryRegionController`, checkout/cart Form Requests and `OrderSubmitted` post-commit event.

The cart and wishlist use versioned Local Storage keys containing only identifiers, quantities, coupon codes, region identifiers and an idempotency key. `OrderService` reuses `PricingService` and `CouponService`, validates current stock/publication availability, recalculates authoritative totals, compares the accepted quote fingerprint, creates order/item snapshots atomically, reserves applicable coupons and writes a unique initial receipt outbox record. It does not deduct inventory. Idempotency is scoped by account/session, hashes the payload without storing sensitive checkout data, returns the original order for equivalent retries and rejects conflicting payload reuse.

Added localized cart, wishlist, checkout, signed success, admin order and delivery-region Blade views; vanilla JS for cart/wishlist persistence, server quote refresh, stale-response protection, checkout retry, explicit reconfirmation and safe cart clearing; product-detail add-to-cart/wishlist/share controls; and Arabic, English and Hebrew `order.php` dictionaries.

Verification: `php artisan test` passed 46 tests and 393 assertions on isolated SQLite. `php vendor/bin/pint --test` passed. `npm run build` succeeded with Vite 7.3.8 and 70 modules. `php artisan migrate --no-interaction` applied the pricing, coupon and order migrations to the configured local MariaDB database and `php artisan migrate:status` showed all migrations ran. The MariaDB migration initially exposed a Stage 05 `created_at` default incompatibility; the migration was corrected to use `useCurrent()`, partial Stage 05 tables were removed from the dedicated local schema, and the migration was retried successfully.

Known limits: browser interaction tests were not run, live MySQL concurrency tests were not run, WhatsApp provider credentials and delivery are intentionally not implemented, and employee confirmation/inventory deduction/payment workflows remain for Prompt 08.

## Stage 08 — order management, workflow and inventory transactions (2026-12-17)

Verified Stages 01–07 (`php artisan test` passed 46 tests, 393 assertions; `php vendor/bin/pint --test` passed). Added `2026_12_17_000007_add_order_workflow_and_management.php` (`order_statuses` with 9 seeded core/default statuses, `orders` workflow/version/financial-review columns, `order_items.confirmed_quantity` + manual price audit columns, `inventory_movements` order/item foreign keys, `order_notes`, `order_histories` snapshot/revision fields, and `order_workflow_operations` idempotency table).

Implemented `OrderStatus`, `OrderNote`, `OrderWorkflowOperation`, `OrderWorkflowUpdated` post-commit event, `OrderStatusService`, `OrderWorkflowService`, `OrderManagementService`, extended `InventoryService` with order-linked movement types, expanded `Admin\OrderController` (search/filters, manual orders, confirm, transition, cancel with restoration review, reconfirm, contact, notes, financial review, customer/address & line editing), added `Admin\OrderStatusController`, localized `lang/{ar,en,he}/order.php`, admin Blade views under `resources/views/orders/admin/`, and `tests/Feature/OrderWorkflowTest.php`.

Verification: Executed `php artisan test`, `php vendor/bin/pint --test`, and `npm run build` (Vite 7.3.8, 70 modules). MariaDB migration (`2026_12_17_000007_add_order_workflow_and_management.php`) and live MySQL concurrency tests remain to be run against the configured MariaDB database.

## Stage 09 — payments, installments, financial records and refund workflow (2026-12-17)

Added `2026_12_17_000008_create_payments_and_refunds_tables.php` (`transfer_accounts`, `order_payments` with `(order_id, idempotency_key)` unique constraint, `refund_reviews` with `active_slot` virtual unique constraint, `order_refunds` with single-refund-per-order unique `order_id`, `financial_audits`, and `orders.financial_version` + `orders.overpayment_detected`).

Implemented `TransferAccount`, `OrderPayment`, `RefundReview`, `OrderRefund`, `FinancialAudit`, `FinancialTransactionRecorded` post-commit event, `FinancialService` (authoritative summary, derived payment status, coupon lifecycle sync, reporting queries/aggregates), `PaymentService` (account management, cash/transfer/partial/multiple payments, excess acknowledgment, corrections, logical voiding with refund-consistency guard), and `RefundService` (review requests, approve/reject decisions, single-refund completion with stale-approval check, authorized refund record correction). Integrated `FinancialService::syncOrderFinancials()` into `OrderManagementService` and `OrderWorkflowService`.

Added `Admin\TransferAccountController`, `Admin\PaymentController`, `Admin\RefundController`, routes, `lang/{ar,en,he}/financial.php`, admin views (`transfer-accounts/{index,form}.blade.php`, updated `orders/admin/show.blade.php` and `layout.blade.php`), and `tests/Feature/PaymentsAndRefundsTest.php`.

Verification: Executed `php artisan test`, `php vendor/bin/pint --test`, and `npm run build`. MariaDB migration (`2026_12_17_000008_create_payments_and_refunds_tables.php`) and live MySQL concurrency tests remain to be run against the configured MariaDB database.

## Stage 10 — internal notifications, WhatsApp receipts and integration preparation (2026-12-17)

Added `config/notifications.php`, `WHATSAPP_ENABLED=false` in `.env.example`, `2026_12_17_000009_create_notifications_and_whatsapp_tables.php` (`admin_notifications`, `notification_preferences`, `outbound_messages`, `notification_audits`), `AdminNotification`, `NotificationPreference`, `OutboundMessage`, `NotificationAudit`, `App\Contracts\WhatsApp\{WhatsAppProviderInterface,OutboundWhatsAppMessage,WhatsAppSendResult}`, `UnconfiguredWhatsAppProvider`, `WhatsAppReceiptService`, `NotificationService`, `PendingOrderReminderService`, event listeners in `AppServiceProvider`, scheduled Artisan commands (`notifications:check-reminders`, `notifications:process-outbox`) in `routes/console.php`, `Admin\NotificationController`, `Admin\OutboundMessageController`, `resources/js/notifications.js`, `lang/{ar,en,he}/notifications.php`, admin notification/outbox views, `docs/WHATSAPP_INTEGRATION.md`, and `tests/Feature/NotificationsAndWhatsAppTest.php`.

Verification: Executed `php artisan test`, `php vendor/bin/pint --test`, and `npm run build`. MariaDB migration (`2026_12_17_000009_create_notifications_and_whatsapp_tables.php`) and colleague's Meta WhatsApp API adapter remain outside Stage 10.

## Stage 11 — dashboard, analytics, Excel reports and backup management (2026-12-17)

Added `config/backup.php`, `2026_12_17_000010_create_backups_tables.php` (`backup_records`, `restore_audits`), `BackupRecord`, `RestoreAudit`, `ReportingService` (Asia/Hebron timezone windows, non-multiplying aggregations, dashboard/order/sales/inventory/financial/promotions/employee reports), native OOXML multi-sheet `XlsxExporter` (using `ZipArchive` with formula-injection protection, RTL support, frozen headers, numeric cells), `BackupService` (locked creation, SHA-256 manifest verification, media consistency check, retention pruning), `RestoreService` (verified pre-restore backup, atomic table restore, outbound message review safeguard, post-restore checks), `Admin\ReportController`, `Admin\BackupController`, scheduled `backups:run-scheduled` command in `routes/console.php`, `lang/{ar,en,he}/reports.php`, admin views (`reports/admin/*`, `backups/admin/index.blade.php`), `docs/REPORTING_DEFINITIONS.md`, `docs/BACKUP_RESTORE.md`, and `tests/Feature/ReportsAndBackupsTest.php`.

Verification: Executed `php artisan test`, `php vendor/bin/pint --test`, and `npm run build`. MariaDB migrations (`000007`–`000010`) remain to be run against the local MariaDB instance.

### F07.1 — 2026-12-21
Implemented shared offer management/editor/quick action and atomic optional product offers, audience/variant targeting, discovery placement, draft copy and lifecycle, replay protection, shared preview/countdown, audit and on-demand snapshot statistics. Pricing remains percentage or fixed final price, as explicitly approved by owner. Final Laravel suite 81 tests/788 assertions; full Pint and Vite build passed. Isolated MariaDB suite 11 tests/54 assertions passed. Demo imagery/data is isolated; both additive migrations applied to local black_white only after verified backup ID 1. See FRONTEND_F07_1_OFFERS_REPORT.md for changed files, setup, browser evidence and exact pressure limits. No production deployment or capacity certification; F08 remains a separate stage.

### P01 — 2026-12-21

Read the P01 performance brief and inspected runtime/config/source and earlier load evidence. Apache and MariaDB were stopped; Apache's inspected default DocumentRoot was `C:/xampp/htdocs`, so the current user's slow XAMPP application URL and a comparable HTTP baseline could not be verified. The existing database cache/session/queue settings remain. Made reversible code-path improvements: deduplicated in-flight catalog filter GETs and canceled superseded debounce on explicit actions, reused offers/products schema metadata checks within one homepage request, and applied an Apache header only to fingerprinted Vite static files. Fixed the pre-existing Blade-localization audit false positive. No public price/full-page cache, Redis, migration or global XAMPP setting change. Baseline suite: 89 tests/863 assertions with one audit false positive; final suite: 89 tests/863 assertions passed. Full Pint, JavaScript syntax, Vite build, PWA cache test, Composer validation/platform check and Apache syntax check passed. Actual Apache response header and performance gains remain unverified until the local services and isolated benchmark are available. Details and exact commands: `docs/P01_PERFORMANCE_CACHING_REPORT.md`.
### All Products catalog follow-up (December 2026)

- Added the localized All Products link to desktop and mobile storefront navigation. The existing `/catalog` page now shows quick links in the home discovery order (offers, perfumes, gift boxes, bakhoor) and an All Products product-type filter. The existing server-side filtering, pricing, pagination and collection routes remain authoritative.
- Added a three-locale feature test for the link and type control. Verification: `C:\xampp\php\php.exe artisan test` passed (90 tests, 881 assertions); `C:\xampp\php\php.exe vendor/bin/pint --test` passed; `npm run build` passed (85 modules, 4.27 s).
- No MariaDB or Hostinger capacity number was measured. P01's isolated benchmark prerequisites and deployment verification remain open in `docs/P01_PERFORMANCE_CACHING_REPORT.md`. No real database, cache or deployment state was changed.

### F11–F14 and international phone support (December 2026)

Implemented the product detail, checkout, private order tracking and localized information pages, plus locally supplied international calling-code selection and server E.164 validation. Added four additive migrations for order public references/payment method, storefront links, original badge and additional product information. Added tests for retail perfume caps, international phone normalization, tracking access and page flows. Full isolated suite: **96 tests / 953 assertions passed**; Pint and Vite build passed. Verified manual local backup `3f3982c9-cf42-4adc-858a-7d8cdad7248a`, then applied all four migrations to configured local MariaDB (batch 7) and confirmed Laravel 12.77.0 boots on PHP 8.2.12. See `docs/FRONTEND_F11_F14_REPORT.md` for scope, changed areas and release limits. No deployment or provider delivery was performed.

### C01 policy alignment and UX

Added checkout policy acknowledgement/version snapshots and manual return/exchange inquiry registration inside existing order details. Customer contact remains a user-initiated WhatsApp link; existing finance and shipping remain unchanged. Baseline suite 96/953; final suite 115/1259 passed. Pint and Vite build passed. See `docs/C01_POLICY_UX_REPORT.md` for routes, schema, decisions, owner review and remaining verification. C01 MariaDB migration remains pending because the verified pre-migration backup attempt found a missing `customer_addresses` table in the concurrently changed backup allowlist. Visual browser matrix remains pending.

### OFFERS 03 — Cart & Order Promotional Offer Execution (2026-12-25)

- **Schema & Models**: Added `2026_12_29_000001_add_promotional_offer_execution_tables.php` (adding order/item snapshot & discount columns, `line_type` `standard`/`gift`, `order_items_order_variant_idx` replacing unique constraint so same variant can exist as purchased + gift, and `promotional_offer_reservations` + `promotional_offer_reservation_audits` with MariaDB-safe short FK names), `PromotionalOfferReservation`, `PromotionalOfferReservationAudit`, and model relations.
- **Server Calculation & Lifecycle**: Implemented `PromotionalOfferEngine` and integrated it into `CouponService` (enforcing `max_entered_codes = 1`, mixed-cart `allow_with_coupons` exclusion, post-offer `minimum_merchandise_agorot`, and delivery coupon independence), `OrderService` (authoritative quote fingerprint, atomic `reserveForOrder`, `409` quote-change detection, `OrderIdempotency`), `OrderWorkflowService` (`confirm`, `cancel`, `reconfirm`, `transitionStatus` gift stock & reservation lifecycle), `OrderManagementService` (`reconcileOrderAfterLineEdit`), `FinancialService` (`consumeForOrder` on `paid` + `delivered`, `returnToReservedForOrder` on reversal), `CartController`, and `Admin\OrderController`.
- **UI & Localization**: Connected `offer-interactive.js`, `cart.js`, `checkout.js`, `promotional-offers.css`, storefront/cart/checkout/admin Blade views, and `lang/{ar,en,he}/promotional_offers.php`.
- **Verification**:
  - Full PHPUnit suite (`php vendor/bin/phpunit` on SQLite `:memory:`): **138 tests, 1606 assertions passed** (including new `PromotionalOffersExecutionTest` 9/9 and updated single-coupon tests in `CouponsTest`, `OrderWorkflowTest`, `PromotionalOffersStorefrontTest`, `PromotionalOffersTest`).
  - MariaDB multi-process concurrency suite (`ConcurrencyIntegrationTest` on `127.0.0.1:3306`, `black_white_concurrency`): new last-offer-use and last-gift-stock concurrency tests passed (2/2, 5 assertions); full concurrency suite run recorded alongside Pint, `npm run build` (93 modules, 3.96s), and `node --test tests/pwa-cache.test.cjs` (1/1).
  - Note: Local production `black_white` MariaDB migration (`2026_12_29_000001_add_promotional_offer_execution_tables.php`) was not executed against live data; `ConcurrencyIntegrationTest` ran `migrate:fresh` against the isolated `black_white_concurrency` database.

### OFFERS 04 — Returns, Exchanges, Inspection & Final Verification (2026-12-25)

- **Schema & Models**: Added `2026_12_30_000001_extend_return_inquiries_for_offers_04.php`, `OrderReturnAudit`, and extended `OrderReturnInquiry` and `OrderReturnInquiryItem`. Added `order_return_audits` to `config/backup.php`.
- **Services, Controllers & UI**: Extended `ReturnInquiryService` (`record` with offer/change-of-mind/gift-snapshot evaluation, `decide`, `receiveAndInspect`, `fulfillReplacement`, `escalateRefund`), `ReturnPolicyGuidance`, `Admin\ReturnInquiryController`, `Admin\OrderController::show`, `routes/web.php`, `resources/views/orders/admin/show.blade.php`, and `lang/{ar,en,he}/promotional_offers.php`.
- **Verification**:
  - Added `tests/Feature/PromotionalOffersReturnsTest.php` and `test_concurrent_return_inspections_cannot_double_restore_stock` in `tests/Integration/ConcurrencyIntegrationTest.php`.
  - Final Pint (`vendor/bin/pint --test`), Vite build (`npm run build`, 93 modules, 2.10s), PWA cache check (`node --test tests/pwa-cache.test.cjs`), MariaDB return-inspection concurrency test (`1/1`, 3 assertions), and full PHPUnit suite (`vendor/bin/phpunit`: **142 tests, 1629 assertions**) passed.
  - Created `docs/OFFERS_FINAL_REPORT.md`. Local live `black_white` MariaDB migrations (`2026_12_28_000001`, `2026_12_29_000001`, `2026_12_30_000001`) remain to be applied after a verified pre-migration backup.

### TELEGRAM + INVOICE + ALERTS (2026-12-25)

- **Telegram**: Updated `.env.example` (empty keys), local `.env` (test credentials, redacted from docs/logs), `TelegramOrderNotificationService` (full Arabic sales-group formatter, safe splitting, token redaction, `OutboundMessage` tracking), `SendTelegramOrderNotification` (`$tries = 3`, backoff), `AppServiceProvider`, and `Admin\OutboundMessageController` + `outbox`/`outbox-show` views for retry. Verified live delivery to sales group using an in-memory dummy order (`TELEGRAM_LIVE_DELIVERY=SUCCESS`).
- **Invoices**: Added `2026_12_31_000001_create_order_invoices_table.php`, `OrderInvoice`, `OrderInvoiceService`, `OrderInvoiceController`, `orders/invoice.blade.php`, updated `checkout/success.blade.php`, `accounts/customer/orders.blade.php`, `orders/admin/show.blade.php`, `OrderService`, `OrderManagementService`, `CustomerAccountController`, `config/backup.php`, and `lang/{ar,en,he}/order.php`.
- **Alerts**: Added `<x-alert>`, `<x-confirm-dialog>`, `resources/js/ui-alerts.js`, `lang/{ar,en,he}/ui.php` alert keys, and `.bw-alert` / `.bw-confirm-dialog` CSS in `app.css` & `admin.css`; integrated into `layout.blade.php`, `admin-layout.blade.php`, `app.js`, `admin.js`, `promotional-offer-admin.js`, and `f08-admin.js`.
- **Verification**: Added `tests/Feature/TelegramInvoiceAlertsTest.php`. Pint, Vite build, PWA cache check, and full PHPUnit suite verified. Local live `black_white` MariaDB migrations (`2026_12_28_000001`–`2026_12_31_000001`) remain pending a verified pre-migration backup.

### PROFILE + TELEGRAM PHONE (2026-12-26)

- **Profile Phone & Validation**: Updated `PhoneNumber` (`nationalInput`, `hasDuplicateCallingCode`, `whatsappDigits`, and `+972` `56`/`59` support), `AccountRequest` (server-side country/duplicate-code validation for `profile.update`), `AccountController::profile()` (fixed mass-assignment bug so `users.phone` persists via `forceFill`), `resources/views/components/phone-field.blade.php`, `resources/views/accounts/profile.blade.php`, `lang/{ar,en,he}/phone.php`, and `resources/css/app.css` (LTR pair, `inputmode="tel"`, example hint, responsive layout).
- **Telegram WhatsApp Button & Account Menu**: Updated `TelegramOrderNotificationService` (`reply_markup.inline_keyboard` `تواصل عبر واتساب` -> `https://wa.me/<digits>` when saved order phone is valid) and `resources/views/components/f01-account.blade.php` (`account.password` link for customers).
- **Verification**: Added `tests/Feature/ProfileTelegramPhoneTest.php` (`ProfileTelegramPhoneTest` + `AccountsTest` + `TelegramInvoiceAlertsTest` + `LocalizationAuditTest`: **19 tests, 297 assertions** passed), Pint `--test`, and Vite build.

### PHP 8.4 verification — 2026-12-29
Owner had switched XAMPP PHP to 8.4.29. Verified retained backups (717 application/media/config files match), isolated MariaDB dump restoration (75 tables), current local HTTP pages/images and PHP extensions. Full PHP 8.4 suite: 164 tests / 1806 assertions / 1 intentional skip, no failures; Pint, Vite and PWA passed. Corrected only preserved PHP 8.2 php.ini paths after backing it up; fallback now boots Laravel. See PHP84_VERIFICATION.md for actual commands, limits, other-project syntax errors and isolated restore DB. No live business-data writes or deployment.
