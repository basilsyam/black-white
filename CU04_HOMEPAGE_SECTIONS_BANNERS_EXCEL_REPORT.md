# CU04 — Homepage sections, banners, and Excel

## Existing structure

The homepage had separate fixed Blade sections for offers, curated picks, perfumes, gift boxes, price filters, and bakhoor. CatalogService already enforced publication, audience pricing, active variants, availability, and discounted pricing. Banner media was processed by MediaService. CU03 supplied a 31-column XLSX contract with staged preview and approval. These services remain the source of product and price eligibility.

## Changes

- Added `homepage_sections` for ordered sections, titles in AR/EN/HE, schedules, display counts, banner modes, responsive light/dark media, and product source. The migration seeds the seven existing homepage sections and leaves existing product, offer, and price records intact.
- Added `homepage_section_product` for additional manual memberships and `homepage_section_names` for stable name aliases. The former has a composite primary key. Name aliases remain after renaming and prevent ambiguous names.
- Added an administration page with JSON save, delete, reorder, and paged product search. Requests use existing staff authorization, CSRF, validation, MediaService, and audit log. The three core type sections reject deletion.
- Automatic and mixed sections reuse CatalogService storefront eligibility and price filtering. Manual memberships are ordered first and deduplicated. The homepage uses section order and omits sections with no eligible products. The catalog routes stay independent.
- Added an optional 32nd Excel column, `أقسام العرض`. Existing 31-column files are accepted. Empty updates retain existing memberships, `N` clears them, and provided names replace them. Names in AR/EN/HE resolve to IDs and export uses current English names. Unknown and automatic-only sections fail preview validation.
- Added optional searchable section memberships to manual product forms. Added price-range minimum bounds to the existing price-filter module. The minimum is inclusive and the maximum is exclusive. A blank maximum means no upper bound. Existing threshold-only records retain their behavior. Empty homepage price sections now stay hidden.

## Files changed for CU04

`database/migrations/2027_01_02_000001_create_homepage_sections.php`, `database/migrations/2027_01_02_000002_extend_home_price_ranges.php`, `app/Models/HomepageSection.php`, `app/Models/HomePriceFilter.php`, `app/Models/Product.php`, `app/Services/HomepageSectionService.php`, `app/Services/HomePriceFilterService.php`, `app/Services/CatalogService.php`, `app/Services/HomePicksService.php`, `app/Services/MediaService.php`, `app/Services/ProductImportExportService.php`, `app/Http/Controllers/Admin/HomepageSectionController.php`, `app/Http/Controllers/Admin/HomePriceFilterController.php`, `app/Http/Controllers/Admin/ProductImportExportController.php`, `app/Http/Controllers/CatalogController.php`, `app/Http/Requests/HomepageSectionRequest.php`, `app/Http/Requests/ProductRequest.php`, `app/Support/Cu03ExcelContract.php`, `routes/web.php`, `resources/views/home.blade.php`, `resources/views/components/cu04-section-banner.blade.php`, `resources/views/components/dynamic-home-section.blade.php`, `resources/views/components/featured-perfumes.blade.php`, `resources/views/components/home-picks.blade.php`, `resources/views/components/home-price.blade.php`, `resources/views/components/home-price-grid.blade.php`, `resources/views/components/home-promotional-offers.blade.php`, `resources/views/components/product-card.blade.php`, `resources/views/components/admin-nav.blade.php`, `resources/views/catalog/admin/products/form.blade.php`, `resources/views/catalog/admin/price-filters/index.blade.php`, `resources/views/catalog/admin/price-filters/_rows.blade.php`, `resources/views/settings/homepage-sections.blade.php`, `resources/js/admin.js`, `resources/js/homepage-sections.js`, `resources/css/admin.css`, `resources/css/f01.css`, `lang/{ar,en,he}/cu04.php`, `tests/Feature/Cu04HomepageSectionsTest.php`, `tests/Integration/Cu04HomepageSectionsMysqlTest.php`, `tests/Feature/CatalogTest.php`, `tests/Feature/HomeF08F09F10Test.php`, `tests/Feature/PromotionalOffersStorefrontTest.php`, `tests/Feature/ClientUpdate03FullWorkflowTest.php`, `scripts/cu04-mysql-check.ps1`, `scripts/cu04-browser-check.mjs`.

## Banner sizes

Recommended source images are desktop 2172 × 724, tablet 1440 × 480, and mobile 720 × 240, all 3:1. The same recommendations apply to dark-mode alternatives. MediaService validates real JPEG, PNG, or WebP input and produces optimized responsive files. The page uses the base image when a dark alternative is absent.

## Verification

- Full SQLite PHPUnit suite used an ASCII temporary bootstrap because Windows PHP reports the Unicode project path unreadable to PHPUnit's bootstrap check: **208 tests, 2578 assertions, 1 skipped, exit 0**. After the final product-form search edit, focused CU04 and catalog tests passed: **16 tests, 110 assertions**.
- PWA test `node --test tests/pwa-cache.test.cjs`: **2 passed**.
- Vite `npm run build`: **passed, 98 modules** after the final UI edit.
- Scoped Pint `--test` on new CU04 PHP files: **passed**. Files were formatted through an ASCII temporary copy because Pint cannot write directly under this Unicode project path. `git diff --check` passed, with only line-ending notices.
- MariaDB integration: a dedicated XAMPP MariaDB 10.4.32 data directory was initialized, and its `@@datadir` and port were verified before creating the three test schemas. The CU04-specific MariaDB test passed with **1 test and 2 assertions**. The broader suite initially failed in four cases because an existing Telegram notification job attempted external network access. With `TELEGRAM_ENABLED=false` only in the isolated test process, the entire MariaDB integration suite passed: **15 tests, 64 assertions, exit 0**. No customer database was used.
- Browser check used an isolated migrated MariaDB database, PHP 8.4.29 built-in server, and headless Edge. It captured **12 public screenshots** covering 390 px and 1440 px, AR/EN/HE and both themes, with correct `lang`/direction and no horizontal overflow. An unauthenticated admin URL redirected to login. A synthetic owner then logged in, opened the section editor without overflow, and created a section through the form without a page reload; the new row appeared and the success status was visible. One desktop admin screenshot was captured in Hebrew dark mode. The successful screenshots used an empty catalog. A later run seeded three products, but headless Edge disconnected while navigating to the first homepage (`Detected unsettled top-level await` at `Page.navigate`), before it could capture populated sections. Admin mobile and English/Arabic visuals were not exercised.
- No before/after performance baseline was recorded, so no speed improvement is claimed.

## Migration and rollback

Run migrations only after a database backup and review on the target environment. The first migration adds new section tables and seeded configuration. The second adds a minimum to existing price filters and changes the unique index to allow distinct ranges sharing an upper bound. Rollback refuses to recreate the old unique index when multiple ranges share that upper bound. No migration was executed against `black_white` or the production environment.

For a reviewed deployment, the migration command is `php artisan migrate --force`. Verification here used `php vendor/phpunit/phpunit/phpunit --bootstrap <temporary ASCII bootstrap> --no-progress`, `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/cu04-mysql-check.ps1`, `node --test tests/pwa-cache.test.cjs`, `php vendor/bin/pint --test <CU04 PHP paths>`, and `npm run build`. The MariaDB helper creates a separate temporary data directory and verifies its identity before running migrations or tests. It must not be pointed at the live database.

## Owner checks

1. Open the new homepage section manager, create a manual section and save a product and banner without navigating away.
2. Rename the section and import a workbook containing the former name. Check the preview, approve, and export.
3. Hide a core section and confirm its catalog page still opens.
4. Compare retail and approved merchant views of price ranges and offers.
5. Review desktop, tablet, and mobile layouts in AR/EN/HE and both themes.

## Limits still requiring verification

The section manager uses a native multiple-select for category and brand filters. Product search is paged and debounced. The product form's extra-section choices are searchable checkboxes. Authenticated admin mobile visuals remain unverified. Pint was scoped to CU04 PHP files rather than the full pre-existing dirty worktree. Telegram delivery was disabled only for isolated integration tests and was not tested externally.

## Follow-up corrections and verification

- Corrected category conditions to require every selected root group, accept alternatives within the same group, and match descendant categories. Added a regression with gender and season branches; focused CU04 tests passed with **6 tests, 15 assertions**.
- Added an up control to reorder manually selected products before saving. Avoided three obsolete featured-product queries when the dynamic section tables are present.
- The populated browser retry **passed**. Three synthetic products (perfume, bakhoor and gift box) rendered four homepage sections. All 12 viewport/locale/theme combinations had correct direction and no horizontal overflow. The synthetic owner logged in, opened the manager, and created a section through the standard form with the page URL retained and the new row immediately visible. This closes the prior Edge navigation blocker for this run. Data, user and migrations were confined to the verified temporary MariaDB instance.
- Vite rebuilt successfully (98 modules); scoped Pint passed; both PWA tests passed. These checks do not establish a performance improvement or exhaustively prove every possible input.
