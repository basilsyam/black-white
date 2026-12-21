# F05.1 catalog — work in progress

This is not an acceptance sign-off. F05.1 remains incomplete and must not be treated as production-ready.

## Work completed in this pass
- Replaced the catalog listing view with a responsive grid using the shared F02 product card and server-rendered filters. Added a lightweight partial update stream with cancellation and stale-response protection.
- Added multi-brand OR filtering and request validation. Price bounds and size now apply to the same active variant, with stock checked on that variant when availability is selected. Pricing uses the existing audience-aware offer calculation.
- Removed the standalone Brands navigation link from the header, mobile drawer, and footer. Existing brand URLs redirect to the catalog with a brand filter; the all-brands page redirects to the catalog. Existing JSON routes remain available.
- Created an opt-in seeder that refuses to run unless the application is local and using a specifically named isolated SQLite database `f05-preview.sqlite`. A separate local preview database was migrated and seeded with 27 explicitly named demo products, three brands and three categories. The store's MySQL database was not seeded. Demo products do not have photos or promotions.
- Preview was started at http://127.0.0.1:8001/catalog using the isolated database. This local server and the temporary Z: mapping run only while its terminal session remains active. The primary development site at port 8000 still uses its existing database.

## Files changed in this pass
- `app/Http/Controllers/CatalogController.php`, `app/Services/CatalogService.php`
- `resources/views/catalog/storefront/index.blade.php`, `resources/views/catalog/storefront/results.blade.php`, `resources/views/components/f01-header.blade.php`, `resources/views/components/storefront-footer.blade.php`
- `resources/css/f05.css`, `resources/css/app.css`, `resources/js/f05.js`, `resources/js/app.js`
- `database/seeders/F05PreviewSeeder.php`, `tests/Feature/F05CatalogTest.php`, `.gitignore`
- `docs/FRONTEND_F05_1_CATALOG_REPORT.md`

## Verification
- Before the final validation and the new test file, `php artisan test` passed 76 tests / 748 assertions against the isolated in-memory test database. The added targeted test passed 2 tests / 9 assertions; it covers multi-brand filtering, audience price isolation, invalid numeric syntax and same-variant price bounds. Run the complete suite again after remaining work.
- `npm run build` passed. Baseline bundles were CSS 17.10 kB gzip and JS 31.67 kB gzip; current CSS 17.61 kB and JS 32.18 kB gzip.
- Pint on the four changed PHP files was corrected and then passed. This was not a full-repository Pint run.
- Browser: Arabic catalog loaded in the local preview; selecting Aurora reduced the result count from 27 to 9 without document navigation. Other locales, viewport sizes, themes, accessibility, cross-facet interactions and failure/race cases have not been comprehensively tested. No screenshots, network waterfall, Lighthouse or new load results were captured.
- Prior load observations remain documented in `docs/LOAD_TEST_REPORT.md`; they do not demonstrate Hostinger capacity.

## Known incomplete acceptance requirements
- Mobile individual filter pills and accessible modal bottom sheets, focus/inert behavior, active chips and no-reload clear-all are missing. Current mobile UI is a single basic filter panel.
- Facet counts, bounded facet search, size choices from actual values, offer filter, category switching across collection contexts, result restoration, append/load-more, preserved card state, and complete SEO/canonical behavior require work. Current pagination replaces the grid.
- Brand options are all visible brands rather than only relevant eligible facets. No query-count or 1k/10k benchmark was measured. Hero, homepage, checkout and administration were not redesigned.
- The 27 preview records have no product images and are only available on the separately started local preview, not the normal port 8000 site. The demo server must never be deployed as a store.
- Full browser regression, mobile/desktop screenshots in both themes, offline/reconnect, accessibility, complete suite after final changes, full Pint and isolated performance/load tests remain outstanding.

## Local preview setup
Set `APP_ENV=local`, `DB_CONNECTION=sqlite`, `DB_DATABASE` to a separate absolute path ending in `f05-preview.sqlite`, `SESSION_DRIVER=file`, and `CACHE_STORE=file`; create that empty SQLite file, run `php artisan migrate`, then `php artisan db:seed --class=F05PreviewSeeder`, and start a separate loopback server. Never use production data or point the demo at the store's MySQL database. The preview seeder itself verifies the environment, driver, and database filename.
