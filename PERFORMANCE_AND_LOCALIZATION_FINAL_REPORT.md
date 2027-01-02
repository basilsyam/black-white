# PERFORMANCE & LOCALIZATION FINAL REPORT
**Project:** BLACK & WHITE (Laravel 12.77.0 / PHP 8.4.29 / MariaDB 10.4.32 / Vite 7.3.8)  
**Stage:** `FINAL PRE-LAUNCH 01` — Phase A (Performance) & Phase B (Localization)  
**Date:** 2026-12-30  

---

## 1. Environment & Baseline Summary
- **Runtime:** `PHP 8.4.29 (cli ZTS Visual C++ 2022 x64)` at `C:\xampp\php\php.exe`, `Composer 2.10.3`, `Laravel 12.77.0`, `Vite 7.3.8`.
- **Database:** `MariaDB 10.4.32` (`127.0.0.1:3306`) for local app (`DB_CONNECTION=mysql`). Tests run strictly on isolated `SQLite :memory:` via `phpunit.xml` — the client `black_white` database was **never** mutated.
- **Drivers (`.env`):** `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `APP_ENV=local`, `APP_DEBUG=true`.
- **Apache / PHP:** `Apache 2.4.58` has `mod_deflate`, `mod_expires`, `mod_headers`, and `mod_rewrite` loaded in `C:\xampp\apache\conf\httpd.conf`. **`Zend OPcache` is NOT enabled** in `C:\xampp\php\php.ini` (global XAMPP configuration was left untouched per owner constraints).
- **Pre-fix baseline suite:** `175 passed, 1 skipped (LocalPerfProbeTest), 1917 assertions`.

---

## 2. Phase A — Performance Findings & Optimizations

### 2.1 Proven Bottlenecks & Fixes Applied
1. **Duplicate public metadata queries across storefront pages:**
   - Added [`PublicCatalogCache.php`](file:///D:/عطر/app/Support/PublicCatalogCache.php) with versioned keys (`bw.public.visible_brands.v1`, `bw.public.visible_categories.v1`, `bw.public.storefront_links.v1`, `bw.public.home_section_configs.v1`, `bw.public.home_price_filters.v1.*`), 600s TTL, and per-request attribute memoization.
   - Strictly public metadata only — **no** customer accounts, orders, invoices, wholesale prices, private merchant offers, payments, carts, or admin permissions are cached.
   - Post-commit invalidation (`DB::afterCommit` + immediate `Cache::forget`, never `Cache::flush`) wired via `saved`/`deleted`/`restored` hooks in [`Brand.php`](file:///D:/عطر/app/Models/Brand.php), [`Category.php`](file:///D:/عطر/app/Models/Category.php), [`StorefrontLink.php`](file:///D:/عطر/app/Models/StorefrontLink.php), [`HomeSectionConfig.php`](file:///D:/عطر/app/Models/HomeSectionConfig.php), and [`HomePriceFilter.php`](file:///D:/عطر/app/Models/HomePriceFilter.php).
2. **Homepage (`GET /`) redundant eager-loading & duplicate SQL:**
   - Unified eager-loading (`['brand', 'activeVariants.offerAllocations.offer', 'images.mediaAsset']`) and `presentProduct()` across all 6 homepage product rails in `CatalogController` / `CatalogService` / `HomePicksService` / `HomePriceFilterService`.
   - Removed unused `categories` from default storefront query eager loads.
   - Merged 2 `MIN()` queries in `CatalogService::homeOfferBoundary` into 1 conditional aggregate query.
3. **Blade component rendering overhead on tight product loops:**
   - Inlined heart/cart SVGs and memoized per-locale static labels + `$serverNowMs` in [`product-card.blade.php`](file:///D:/عطر/resources/views/components/product-card.blade.php).
   - Switched tight loops in `featured-perfumes.blade.php`, `home-picks.blade.php`, `home-price-grid.blade.php`, `home-perfumes-grid.blade.php`, and `catalog/storefront/results.blade.php` to `@include('components.product-card', ...)`.
4. **Admin & Workflow query memoization:**
   - Request-memoized `OrderWorkflowService::semanticsFor` status map.
   - Added `ids[]` batch filtering on `GET /catalog` and `compact=1` option on `CatalogController::show`.
5. **Frontend waterfalls & Hero video:**
   - Changed hero video in [`f01-hero.blade.php`](file:///D:/عطر/resources/views/components/f01-hero.blade.php) from `preload="auto"` to `preload="none"` while preserving `autoplay muted loop playsinline`.
   - Updated [`f01-header.js`](file:///D:/عطر/resources/js/f01-header.js) to eliminate the sequential `N` `GET /catalog/products/{id}` waterfall in Cart & Wishlist drawers by reading `quoted.lines[].image_url` directly and batching missing/wishlist IDs into **1** `GET /catalog?ids[]=...` request.
   - Updated [`cart.js`](file:///D:/عطر/resources/js/cart.js): fixed `state.items` → `state.lines` crash on `[data-cart-fix-limit]`, added `AbortController` + monotonic `activeCartQuoteSeq` with `AbortError` guard on `POST /cart/quote`, and batched `/wishlist` page hydration into **1** `GET /catalog?ids[]=...` request.

### 2.2 Isolated Benchmark — Before vs After (60 Products / 120 Variants / 15 Orders)
Measured in the exact same CLI runtime on isolated `SQLite :memory:` + `CACHE_STORE=database`:

| Page / Action | Before Warm (ms) | After Warm (ms) | Change | Queries (Before → After) | Bytes (After) | Notes |
| --- | ---: | ---: | ---: | --- | ---: | --- |
| `01. Home /` | 906.52 | 138.21 | **-84.8%** | `78 → 42` (-36 Q) | 234,188 | SQL `37.77ms → 9.45ms`; `offers` dups `6 → 0`; `home_section_configs` dups `2 → 0` |
| `02. Perfumes /catalog/perfumes` | 558.46 | 57.46 | **-89.7%** | `9` | 88,038 | `1.29ms` SQL |
| `03. Bakhoor /catalog/bakhoor` | 243.80 | 52.95 | **-78.3%** | `9` | 87,960 | `1.24ms` SQL |
| `04. Gift Boxes /catalog/gift-boxes` | 513.34 | 53.10 | **-89.7%** | `9` | 88,538 | `1.24ms` SQL |
| `05. Promo Offers /promotional-offers` | — | 50.66 | — | `18` | 33,258 | `4.53ms` SQL |
| `06. Catalog Filter + Search` | — | 35.92 | — | `10` | 49,498 | `1.44ms` SQL |
| `06b. Live Autocomplete AJAX` | — | 4.52 | — | `9` | 110 | `1.13ms` SQL |
| `07. Product Detail PDP` | 297.46 | 55.47 | **-81.4%** | `22` | 70,473 | `2.38ms` SQL |
| `08. Wishlist /wishlist` | — | 19.89 | — | `0` | 28,434 | Client-side batched `GET /catalog?ids[]=...` |
| `09. Cart /cart` | — | 20.92 | — | `1` | 35,502 | `0.11ms` SQL |
| `09b. Cart Quote AJAX` | 103.13 | 13.97 | **-86.5%** | `39 → 37` | 9,637 | SQL `20.50ms → 2.00ms` |
| `10. Checkout /checkout` | — | 27.04 | — | `2` | 65,961 | `0.19ms` SQL |
| `11. Login /login` | — | 21.65 | — | `0` | 31,233 | — |
| `12. Customer Account /account` | 141.92 | 24.02 | **-83.1%** | `6` | 35,516 | `0.58ms` SQL |
| `12b. Customer Orders /account/orders` | — | 27.94 | — | `8` | 44,114 | `0.85ms` SQL |
| `13. Merchant Catalog (Wholesale)` | 275.76 | 56.08 | **-79.7%** | `9` | 89,989 | `1.44ms` SQL |
| `14. Admin Dashboard /admin/dashboard` | — | 16.77 | — | `20` | 37,574 | `1.18ms` SQL |
| `15. Sales Orders List /admin/orders` | — | 14.86 | — | `7` | 27,385 | `0.68ms` SQL |
| `16. Order Detail /admin/orders/{id}` | — | 27.47 | — | `28` | 50,264 | `1.96ms` SQL |
| `17. Order Editor Preview AJAX` | — | 27.46 | — | `62 → 60` | 3,859 | `3.67ms` SQL (includes full rollback-safe preview transaction) |
| `18. Admin Reports Sales` | 52.35 | 14.88 | **-71.6%** | `2` | 37,234 | `0.45ms` SQL |
| `18b. Admin Reports Financial` | — | 18.18 | — | `11` | 28,005 | `1.43ms` SQL |
| `19. Admin Products /admin/products` | — | 21.24 | — | `5` | 55,329 | `0.53ms` SQL |
| `20. Admin Promo Offers` | — | 15.63 | — | `4` | 33,657 | `0.31ms` SQL |

> **Note on measurement honesty:** The isolated CLI Warm figures above reflect warm PHP class loading in-process plus our code/query/Blade optimizations (note that initial Before runs and final After runs had different host OS cache warmth; the **SQL query count reductions** `78 → 42`, `39 → 37`, `62 → 60` and **SQL duration drops** are directly comparable). Live HTTP measurements on single-threaded `php -S 127.0.0.1:8000` (without OPcache) showed `Home /` Warm `1692ms → 1510ms`, `/promotional-offers` Warm `1589.3ms → 1108.3ms`, and `/catalog/gift-boxes` Warm `1192ms → 1077ms`, with an ~800–990ms baseline floor even on 0-query `/login` caused strictly by `Zend OPcache` being disabled in `C:\xampp\php\php.ini`. Real-device browser `INP` and pixel `CLS` were not measured in CLI and require a live browser Lighthouse/DevTools check on staging/Hostinger.

### 2.3 Frontend Code-Path Improvements
- **Cart Drawer:** reduced from `1 + K` sequential HTTP requests to **`1`** HTTP request (`POST /cart/quote`).
- **Wishlist Drawer & `/wishlist` Page:** reduced from `K` sequential `GET /catalog/products/{id}` requests (each loading similar products) to **`1`** batched `GET /catalog?ids[]=...` request.

---

## 3. Phase B — Localization Repairs (`ar`, `en`, `he`)

### 3.1 Repaired Static & Dynamic Translation Keys
All additions preserve identical keys and `:placeholders` across `lang/ar/*.php`, `lang/en/*.php`, and `lang/he/*.php`:

| File | Added / Repaired Keys | Impact |
| --- | --- | --- |
| `lang/{ar,en,he}/ui.php` | `ui.currency`, `ui.common.confirm`, `ui.common.reset`, `ui.common.storefront`, `ui.common.manual_admin`, `ui.alerts.status`, `ui.alerts.notice` | Fixed live raw keys `ui.currency` and `ui.common.confirm` on `/account` and `/account/orders` in all 3 locales |
| `lang/{ar,en,he}/phone.php` | `phone.tracking_invalid` | Matched `OrderTrackingController.php:76` |
| `lang/{ar,en,he}/validation.php` | `validation.invalid` | Matched `CouponService.php:494` |
| `lang/{ar,en,he}/f07.php` | `f07.load_more`, `f07.paused`, `f07.inactive`, `f07.archived` | Removed `f05.more` fallback hack in `catalog/admin/offers/editor.blade.php` |
| `lang/{ar,en,he}/order.php` | `order.invalid_phone`, `order.perfume_limit_exceeded`, `order.statuses.{no_response, changes_requested, shipped, returned}`, `order.workflow.idempotency_required` | Covered `OrderEditorService`, `ReturnInquiryService`, `OrderManagementService`, `InternationalPhone`, and status badges |
| `lang/{ar,en,he}/catalog.php` | `catalog.variant_label`, `catalog.types.incense`, `catalog.movement_types.{order_increase_deduction, order_replacement_deduction, order_reconfirmation_deduction, order_decrease_restoration, order_replacement_restoration, order_cancellation_restoration, order_reversal_restoration}`, `catalog.ux.variant_*` (15 keys) | Eliminated raw `catalog.movement_types.*` keys in inventory history and localized the entire product variant builder in `catalog/admin/products/form.blade.php` |
| `lang/{ar,en,he}/promotional_offers.php` | `promotional_offers.statuses.archived`, `promotional_offers.audit_actions.{archived, restored, duplicated}` | Complete coverage for promotional offer lifecycle & audit history |

### 3.2 Code & View Fixes
- Added `OrderStatus::labelFor(string $code, ?string $locale = null): string` in [`OrderStatus.php`](file:///D:/عطر/app/Models/OrderStatus.php) — checks `Lang::has("order.statuses.{$code}")` first (**0 extra SQL** for built-in statuses) and falls back to the localized `name_{locale}` from the `order_statuses` table for custom statuses created in `/admin/order-statuses`.
- Wired `OrderStatus::labelFor()` across `orders/admin/index.blade.php`, `orders/admin/show.blade.php`, `orders/track.blade.php`, `orders/print.blade.php`, `accounts/customer/orders.blade.php`, `accounts/customer/overview.blade.php`, `reports/admin/dashboard.blade.php`, and `OrderTrackingController.php`.
- Replaced hardcoded Arabic variant builder text and inline JS strings in [`form.blade.php`](file:///D:/عطر/resources/views/catalog/admin/products/form.blade.php) with `__('catalog.ux.variant_*')` and `@json(...)`.
- Cleaned up `__('f05.more')` hack in [`editor.blade.php`](file:///D:/عطر/resources/views/catalog/admin/offers/editor.blade.php) to use `__('f07.load_more')`.
- **Bonus bug caught by full test run:** Removed a stray leading `p` character before `<?php` on line 1 of [`AccountPolicy.php`](file:///D:/عطر/app/Policies/AccountPolicy.php) (`p<?php` → `<?php`).

### 3.3 Upgraded Automated Localization Tests
Extended [`LocalizationAuditTest.php`](file:///D:/عطر/tests/Feature/LocalizationAuditTest.php) from 2 to **5** test methods:
1. `test_locale_key_sets_match` — full key parity across `ar`, `en`, `he`.
2. `test_locale_placeholders_match` — verifies `:param` placeholder parity across all 3 locales.
3. `test_static_translation_keys_exist_in_all_locales` — scans `app/`, `resources/views/`, and `routes/` for static `__()`, `trans()`, `@lang()`.
4. `test_key_pages_render_without_raw_translation_keys_and_with_correct_direction` — renders 10 storefront/account routes across `ar` (`dir="rtl"`), `en` (`dir="ltr"`), and `he` (`dir="rtl"`).
5. `test_fixed_blade_text_is_localized` — guards against hardcoded Blade text.

---

## 4. Verification Results
- **Production Vite Build (`npm run build`):** `PASS` (`95 modules transformed`, `940ms`, `app-Bi9O73Pv.js` `114.68 kB` / `37.83 kB gzip`, `admin-CSvMik6I.js` `54.76 kB` / `14.36 kB gzip`).
- **PWA Node Tests (`node --test tests/pwa-cache.test.cjs`):** `PASS` (`2 passed, 0 failed`).
- **Laravel Pint:** `PASS` (auto-fixed style issues in 6 files).
- **Rendered Raw Key Scan (25 routes × 3 locales = 75 responses):** **`0` pages with raw translation keys**.
- **Full PHPUnit Suite (`artisan test --compact`):** **`178 passed, 1 skipped (LocalPerfProbeTest), 1979 assertions`** in `27.14s` (`LocalizationAuditTest`: 5/5 passed, 133 assertions).

---

## 5. Remaining Limitations / Pre-Hostinger Notes
- `LocalPerfProbeTest` was skipped (requires running target HTTP probe config).
- Isolated MariaDB concurrency suite (`phpunit.mysql.xml` on port `33317`) was not running locally; SQLite tests do **not** prove MariaDB InnoDB lock behavior.
- Enable **OPcache**, run `php artisan config:cache`, `php artisan route:cache`, and `php artisan view:cache` on Hostinger production, and verify Apache gzip/brotli + long-lived `public/build` cache headers after deployment.
