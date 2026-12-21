# P01 — Performance and caching handover

## Owner summary

The local XAMPP web server and MariaDB were not running during this pass. Their actual response time, bottleneck, and safe simultaneous-user capacity could not be measured. I made three small, reversible optimizations supported by the current code paths: stopped duplicate catalog filter requests, reused two homepage schema checks within the same request, and added a long browser cache header only for fingerprinted Vite assets. I did not cache prices, stock, quotes, orders, private pages, or whole HTML. No Redis service or hosting change was made.

## Actual local inventory and baseline

| Item | Observation |
| --- | --- |
| Project/runtime | Laravel 12.77.0; PHP CLI 8.2.12 from `C:\xampp\php\php.exe`, loaded `C:\xampp\php\php.ini`; Vite 7.3.8; Apache binary 2.4.58, config syntax OK. |
| Services and URL | No `httpd` or `mysqld` process/listener on ports 80/3306 during diagnostics. `.env` has `APP_URL=http://localhost`, `APP_ENV=local`, `APP_DEBUG=true`; no `public/hot`; built Vite manifest exists. The inspected Apache global `DocumentRoot` is `C:/xampp/htdocs`; the included vhosts file has only commented examples. There was no active Apache vhost pointing to this project's `public` directory. Thus the exact slow XAMPP URL and Apache PHP SAPI could not be verified. |
| Stores | `.env` selects `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`. Laravel config supports file/array/Redis but no Redis service was installed or selected. The database cache is also used for existing backup/restore locks, so a blanket flush or store switch would risk unrelated state. |
| Extensions | CLI lists PDO MySQL, PDO SQLite, GD, fileinfo, Intl and ZIP. CLI did not load `Zend OPcache`; Apache's loaded PHP modules and OPcache status could not be checked without a running server. No Xdebug module appeared in CLI output. |
| Existing assets | Four responsive hero WebM files total about 4.95 MB, four MP4 files about 6.96 MB; only one appropriate version is intended per view. Built storefront JS 99.87 KB raw/33.78 KB gzip; CSS 106.02 KB raw/20.67 KB gzip; admin JS 22.52 KB raw/6.17 KB gzip; admin CSS 34.65 KB raw/6.64 KB gzip. No current HTTP transferred-byte or decode trace was available. |
| Prior evidence | `docs/LOAD_TEST_REPORT.md` records earlier isolated mixed-load degradation and Windows Apache child crashes. `docs/FRONTEND_F07_1_OFFERS_REPORT.md` records single-worker preview limitations. Neither is an Apache/MariaDB P01 baseline for the current checkout/section build. |
| Baseline test | `C:\xampp\php\php.exe vendor/bin/phpunit --no-progress` from `Z:\`: 89 tests, 863 assertions, 1 pre-existing `LocalizationAuditTest` false positive on a Blade directive, 42.559 seconds. The local drive alias was already present; no mapping was created or removed. |

No cold/warm browser timing, TTFB, LCP/CLS/INP, HTTP waterfall, Apache/PHP worker sample, slow-query trace, MariaDB EXPLAIN or safe concurrent-user number is claimed. Windows CIM hardware inventory was inaccessible to this client. A same-runtime before/after latency table would be fabricated under these conditions.

## P01 changes and reasoning

1. `resources/js/f05.js`: a filter change schedules a delayed GET. Pressing the form submit button or a pagination/clear link before that delay previously allowed two requests for the same interaction. Submit, clear and pagination now cancel the pending debounce; identical in-flight URLs are deduplicated, while a different URL aborts the superseded read. The mobile Show results button applies the current form immediately and then closes the panel. Existing server-rendered form fallback, URL history, validation, last-good results and stale-response token remain. This is a code-path request-count reduction (potential 2 to 1), **not** a measured latency gain.
2. `app/Services/CatalogService.php` and `routes/web.php`: the homepage previously called `Schema::hasColumn('offers', 'placement')` in both offer items and boundary calculations and checked `Schema::hasTable('products')` in more than one branch. Within a single request, those metadata results now reuse one value each. No persisted/shared cache, price, audience or time-dependent offer value is memoized. Normal application requests get a fresh service and recheck schema. This removes one duplicate offers column check and one duplicate products table check from the populated homepage code path; measured database time remains unknown.
3. `public/.htaccess`: a `Cache-Control: public, max-age=31536000, immutable` header is set only when the URL matches a fingerprinted file under `build/assets` with CSS, JS, WOFF2 or WebP extension and Apache `mod_headers` is present. HTML, JSON, public uploads, unversioned images, video, accounts, checkout, admin and signed responses keep their existing policies. Apache config syntax passed, but the `.htaccess` rule's actual response header must be verified on the eventual project vhost.
4. Existing baseline failure: `tests/Feature/LocalizationAuditTest.php` now ignores whitespace between Blade directive names and expressions. It had treated PHP code `@if ($banners->isNotEmpty())` as fixed user-facing text. This was a test parser correction, not a performance optimization.

No migration, index, route name, store driver, transaction, pricing algorithm, stock rule, service-worker cache allowlist or XAMPP global configuration changed for P01. Static Vite assets have content-hashed URLs; public product/banner media remain on their existing URL and were not made immutable.

## Cache decision and safe operations

The existing **database** store stays active because no representative Apache/MariaDB benchmark or invalidation evidence supports moving it. No new application data cache key, TTL, generation or invalidation path was introduced. Avoid `cache:clear` and `optimize:clear` on the current store: they could remove backup/restore locks and unrelated application keys. To disable the new browser cache rule, remove only the `BW_IMMUTABLE_ASSET` rewrite and matching header lines from `public/.htaccess`, then verify static headers again; existing browser-cached hashed URLs naturally change with a new Vite build.

Laravel's configured Redis store is an **optional future hosting choice** only after verifying driver/package support, private service access, unique database/prefix, lock/session semantics, cost and a representative load test. No Redis download, installation, switch or dependency was made. Use fresh scoped keys and after-commit invalidation tests before caching public metadata. Product/merchant prices, stock, checkout and personalized HTML must remain authoritative and private.

Local development: keep `APP_ENV=local` and current working DB/session/cache settings, with Vite dev mode only when intentionally editing. A future isolated production-like benchmark must use a dedicated test DB, `APP_DEBUG=false` for that process, built Vite assets and an explicit test cache/session namespace; do not use the owner's real `black_white` DB or clear its cache. Future production must point the web root to `public`, set `APP_DEBUG=false`, use a working backed-up DB and a deployment process that builds assets and runs granular config/route/view caches with controlled invalidation. Verify all secrets stay outside Git. [Laravel's cache documentation](https://laravel.com/php/docs/12.x/cache) and [deployment documentation](https://laravel.com/php/docs/12.x/deployment) describe the framework commands; no deployment command was applied to this environment.

## Verification

| Check | Actual result |
| --- | --- |
| Full isolated SQLite PHPUnit after changes | `89 tests, 863 assertions`, passed; 44.279 s. |
| Full Pint | `C:\xampp\php\php.exe vendor/bin/pint --test` passed. |
| JavaScript syntax | `node --check resources/js/f05.js` passed. |
| Vite production build | `npm run build` passed, 85 modules, 3.85 s. JS gzip remained 33.78 KB to 2 decimals; the before/after byte delta is not reliable evidence of runtime improvement. |
| PWA cache guard | `node --test tests/pwa-cache.test.cjs`: 1 passed. |
| PHP/Composer | Apache `httpd.exe -t`: `Syntax OK`; Composer `validate --no-check-publish` valid; `check-platform-reqs --no-dev` succeeded. |
| MariaDB/Apache HTTP and load | Blocked: services not running; no live header, visual interaction, query or load verification. |

## Remaining measured work before performance claims

1. Start the owner's existing XAMPP Apache/MariaDB services only after verifying MariaDB data permissions and backup status; a previous startup reported `InnoDB: ibdata1 must be writable`. Any global config edit or service restart needs an explicit backup/rollback and owner confirmation under this brief. Configure and verify a vhost serving this project's `public` directory only; keep it loopback-only.
2. On the same XAMPP URL, record at least three cold and warm runs for home/catalog/product and F05/F08/F09/F10 interactions. Capture Document count, request bytes, TTFB, query count/time, media waterfall, JS long tasks and correct results in all three locales, both themes, guest/customer/approved merchant. Check that the new hashed asset header appears and private HTML stays `no-store`.
3. Use an isolated MariaDB schema with synthetic products/orders and guarded loopback load tooling. Compare 1/5/10/20/40 concurrent clients with the same Apache/PHP runtime, safe error stop thresholds and DB/resource sampling. Do not reuse the earlier single-worker preview figures as capacity. Then consider targeted metadata cache or query/index work only where traces show a bottleneck, with post-commit invalidation and offer-boundary tests.

**No production capacity or Hostinger performance claim is supported by this pass.**

## All Products follow-up

The `/catalog` route already served all published products. Desktop and mobile navigation now expose it directly. The page adds section links in home discovery order and a server-validated product-type filter; it keeps the existing brand, category, price, size, stock and sort controls and AJAX partial updates. This improves discovery and does not claim a measured speedup. No cache store, index, production DB or server configuration was changed.

Verification after this follow-up: full isolated Laravel suite `90 tests, 881 assertions` passed; Pint passed; Vite production build passed (`85 modules`, `4.27 s`). The targeted F05 catalog suite passed `3 tests, 27 assertions`. The first sandboxed test/build attempts failed to read Composer files and write Vite temporary files (`Cannot open bootstrap script ...vendor/autoload.php`, `EPERM ...node_modules/.vite-temp/...`); rerunning those checks with normal local permissions succeeded. XAMPP MariaDB/Apache capacity and response-time measurements remain unverified, so no concurrent-user limit is stated.
