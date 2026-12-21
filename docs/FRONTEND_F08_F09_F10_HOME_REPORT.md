# F08 + F09 + F10 Homepage Consolidation Report

## 1. Summary & Owner-Approved Homepage Order
Implemented the consolidated homepage update combining:
- **F08 (`Black & White Picks`)**: Mixed curated horizontal rail (perfumes, bakhoor, gift boxes) with manual ordering, bounded continuation, and dedicated admin/sales management.
- **F09 (`Perfumes by Gender`)**: Replaces the old Selected Perfumes homepage section with Men (default) / Women / Unisex circular portrait filters, static grid (12 desktop / 6 mobile), numbered pagination, and localized "View all perfumes" link carrying the selected gender.
- **F10 (`Shop by Price`)**: Dynamic text-only price bracket tiles (default `< 150 ₪`, `< 250 ₪`, `< 350 ₪`, up to 4 configurable brackets) using strict `<` comparison on effective variant price (including active F07.1 offers), ascending price sort, static paginated grid, and admin/sales settings.

Exact homepage order in `resources/views/home.blade.php`:
1. Header & Hero Video (`<x-f01-header />`, `<x-f01-hero />`) — unchanged.
2. Featured Offers (`F07.1`, hidden if no eligible home offers).
3. Black & White Picks (`F08`, `<x-home-picks />`, hidden if no eligible selected products).
4. Perfumes by Gender (`F09`, `<x-home-perfumes />`).
5. Gift Boxes (`<x-featured-perfumes collection="gift_boxes" ... />`).
6. Shop by Price (`F10`, `<x-home-price />`, hidden if disabled or no qualifying products).
7. Bakhoor (`<x-featured-perfumes collection="bakhoor" ... />`).
8. Banner Slider & Storefront Footer (`<x-banner-slider />`, `<x-storefront-footer />`).

## 2. Additive Migrations & Rollback
1. `database/migrations/2026_12_22_000001_add_perfume_gender_to_products.php`:
   - Adds nullable indexed `products.perfume_gender` (`men | women | unisex`) and composite index `products_type_gender_pub_idx`.
   - No guessed backfill of existing products; unclassified perfumes remain visible in `/catalog/perfumes` and excluded from F09 gender rail until assigned.
2. `database/migrations/2026_12_22_000002_create_home_curation_and_price_tables.php`:
   - `home_curated_items` (`section_key`, `product_id`, `sort_order`, `added_by`, unique `home_curated_unique`).
   - `home_price_filters` (`market`, `threshold_agorot`, `label_ar/en/he`, `is_active`, `sort_order`, `updated_by`, unique `home_price_market_threshold_unique`).
   - `home_section_configs` (`key`, `is_enabled`, `version`, `updated_by`) for optimistic concurrency control (`409 Conflict` on stale edits/reorders).
   - `home_curation_audits` (`actor_id`, `section`, `action`, `payload`, `created_at`) for F08 & F10 audit logging.
   - Rollback: `php artisan migrate:rollback --step=2` (standard reversible `down()` methods). Note: these additive migrations were not executed on the live/production database.

## 3. Permissions & Reusable Services
- **Permissions (`app/Support/Permissions.php`)**:
  - `settings.manage_home_picks`: Required for F08 Picks management (dedicated page, product list toggle, product create/edit Picks checkbox).
  - `settings.manage_price_filters`: Required for F10 Shop by Price settings.
  - Both are independent of `catalog.manage_products` and `promotions.manage_discounts` and are not granted to employees by default.
- **Services**:
  - `App\Services\HomePicksService`: Section-scoped membership, bounded storefront query (`limit + 1`), idempotent add/remove/bulk-remove, optimistic-locked global reorder and relative move (`up/down/top/bottom`), and `HomeCurationAudit` logging.
  - `App\Services\HomePriceFilterService`: Lazy default initialization (`150/250/350 ₪` only when `shop_by_price` config is absent), max 4 filters, duplicate/positive validation, optimistic-locked updates/reorder/delete, and bounded `EXISTS` visibility check.
  - `App\Services\CatalogService`: Added `perfume_gender` filtering, `newest_created` sort (`created_at DESC, id DESC`), and `priceBracketQuery()` reusing `effectiveVariantPriceSql()` with strict `<` comparison and stock eligibility.
  - `App\Services\ProductOfferService`: Atomic product + optional offer + optional Picks creation with `creation_command` idempotent replay.

## 4. Assets & Bundle Sizes
- Copied 6 F09 static WebP portrait assets to `public/media/filters/gender/{men,women,unisex}-{240,480}.webp`. No reference screenshots copied to `public/`.
- Production Vite build (`npm run build`):
  - Storefront JS: `33.78 kB` gzip (vs `32.94 kB` baseline = `+0.84 kB`).
  - Storefront CSS: `19.64 kB` gzip (vs `19.15 kB` baseline = `+0.49 kB`).
  - Admin JS: `6.08 kB` gzip; Admin CSS: `5.95 kB` gzip.

## 5. Verification & Remaining Scope
- `HomeF08F09F10Test`, `CatalogTest`, `F05CatalogTest`, and `LocalizationAuditTest`: **17 passed (168 assertions)** on isolated SQLite.
- Full Laravel test suite and Pint check run recorded in final handover.
- **Not performed in this pass**: Live MariaDB concurrent load stage benchmarking (1/5/10/20/40 clients) and exhaustive browser screenshot matrix across all viewports/themes/zoom levels.

## 6. Demo image and gift box correction (2026-12-21)

- Demo photos are present in `public/media/demo/{perfume,bakhoor,gift_box}.webp`, and the generated `demo-home` variants are present under `storage/app/public/demo-home`. The public storage junction exists.
- Product media URLs on the local `public` disk now use `/storage/...` so they load from the same host and port as the storefront. The previous absolute URL followed `APP_URL=http://localhost`, while the owner's browser used `http://127.0.0.1:8000`; that mismatch explains the broken images in the supplied screenshot.
- `HomeDemoSeeder` creates one gift box variant labelled `صندوق` / `Box` / `מארז`. A repeat run updates only old `DEMO-BOX-*` variants with the former `كلاسيك`/`فاخر` labels: the first label changes and the second variant is deactivated, preserving variant and order history.
- Storefront presentation also handles old `DEMO-BOX-*` records immediately: it shows one active option with the plain localized label `صندوق` / `Box` / `מארז` and omits the old second demo option. This does not alter normal gift box variants or any saved order data. The three-language presentation has a regression test.
- An isolated demo-only repair script is at `storage/framework/testing/fix-demo-boxes.php` (ignored by Git). It changed zero rows in the old `f05-preview.sqlite` database because that database contains no matching new demo boxes. The main `black_white` MariaDB could not be updated in this session: XAMPP `mysqld --console` reported `InnoDB: The innodb_system data file 'ibdata1' must be writable`, then aborted. The initial repair attempt failed with SQLSTATE HY000/2002 to 127.0.0.1:3306. Do not state that the existing MariaDB demo labels were repaired. Once the XAMPP data directory is writable and MariaDB starts, run `C:\xampp\php\php.exe storage/framework/testing/fix-demo-boxes.php` from the project root to apply the guarded correction; refresh the site afterward.
- Verification: PHP lint passed for the edited PHP files, `MediaBannersSearchTest` passed (4 tests, 55 assertions) on isolated SQLite, and Pint `--test` passed for the three edited tracked PHP files. Actual live browser image requests and MariaDB rendering could not be checked while the local services were unavailable.
