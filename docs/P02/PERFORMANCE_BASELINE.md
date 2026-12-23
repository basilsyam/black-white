# Black & White — P02 Performance Baseline & Before/After Measurements

## 1. Environment & Hardware Inventory

- **Host CPU**: `13th Gen Intel(R) Core(TM) i7-13700H` (`10` physical cores / `16` logical processors)
- **Host RAM**: `15.71 GiB` total (`3.84 GiB` free during run)
- **OS & Runtime**: Windows (`PHP 8.2.12` CLI/ZTS, `Laravel 12.77.0`, `Vite 7.3.8`, `Apache 2.4.58`, `MariaDB 10.4.32`)
- **Dataset (Isolated SQLite `p02_bench.sqlite`, `APP_DEBUG=false`, `CACHE_STORE=database`)**:
  - `120` published products (`60` perfumes, `30` bakhoor, `30` gift_box), `240` active variants, `6` brands, `5` categories, `1` active retail+wholesale offer on `18` products, `16` home picks, `3` home price brackets, `6` search suggestions, `1` active coupon (`P02SAVE`), `30` orders (`20` confirmed), `1` owner, `1` staff employee, `1` approved wholesale merchant.
- **Measurement Method**: Laravel HTTP `Kernel` execution (`1` warmup + `3` timed passes for median ms + `1` `DB::enableQueryLog()` capture run).

---

## 2. Built Assets & Media Inventory

### Vite Production Bundle (`npm run build` — `91 modules`, `3.01s`)
| File | Raw Size | Gzip Size |
| :--- | ---: | ---: |
| `public/build/assets/app-g-pNks1K.css` | `139.85 kB` | `26.30 kB` |
| `public/build/assets/admin-D_g6jMo3.css` | `53.36 kB` | `10.01 kB` |
| `public/build/assets/app-BjiswhTl.js` | `116.66 kB` | `37.97 kB` |
| `public/build/assets/admin-R8fR0G2T.js` | `26.08 kB` | `7.01 kB` |
| `public/build/assets/f19-resilience-BEuTkBeO.js` | `3.08 kB` | `1.28 kB` |
| `public/build/assets/theme-init-VP-smjJk.js` | `0.16 kB` | `0.11 kB` |
| `public/build/manifest.json` | `5.86 kB` | `0.85 kB` |
| `public/build/assets/bw-logo-CBNKm5Ke.webp` | `39.79 kB` | — |
| Local `.woff2` font chunks (`cairo`, `plex`, `manrope`, `hebrew`) | `369.53 kB` total (`23` files, `1.20–45.69 kB` each) | — |

### Public Media (`public/media/`)
- **Hero Video Variants** (only **1** active device file attached at runtime by `f01-hero.js` based on viewport/orientation + VP9 WebM/MP4 support + `prefers-reduced-motion` + `saveData`):
  - `bw-desktop`: `958,555 B` (`.webm`), `1,405,356 B` (`.mp4`), `57,602 B` (`.webp` poster)
  - `bw-mobile`: `1,332,454 B` (`.webm`), `1,891,588 B` (`.mp4`), `70,472 B` (`.webp` poster)
  - `bw-tablet`: `1,510,449 B` (`.webm`), `2,316,894 B` (`.mp4`), `80,784 B` (`.webp` poster)
  - `bw-ultrawide`: `1,143,157 B` (`.webm`), `1,743,916 B` (`.mp4`), `72,928 B` (`.webp` poster)
- **Banners & Gender Filters**: Responsive `.webp` assets (`5.3 KB – 99.8 KB`). Note one legacy demo PNG exists (`public/media/banners/featured-perfumes/demo-product.png`, `63,649 B`); preserved untouched.

---

## 3. Route Benchmark: Before vs After P02 (Isolated SQLite `p02_bench.sqlite`)

| Route / Scenario | Before Status | Before Queries (Dup) | Before SQL / Median | After Status | After Queries (Dup) | After SQL / Median | Notes |
| :--- | ---: | ---: | ---: | ---: | ---: | ---: | :--- |
| Guest: Home `/` | `200` | `62` (`9` dup) | `78.81ms` / `1197.74ms` | `200` | **`59` (`6` dup)** | **`12.56ms` / `169.10ms`** | Removed duplicate schema checks & redundant price-bracket subquery |
| Guest: Catalog `/catalog` | `200` | `10` (`0`) | `12.78ms` / `241.16ms` | `200` | `10` (`0`) | `2.40ms` / `68.55ms` | Benefits from `pv_prod_active_del_stock_idx` |
| Guest: Catalog Filtered/Sorted | `200` | `10` (`0`) | `5.98ms` / `156.41ms` | `200` | `10` (`0`) | `2.47ms` / `59.94ms` | `type=perfume&sort=price_asc` |
| Guest: Catalog Partial | `200` | `8` (`0`) | `4.44ms` / `64.43ms` | `200` | `8` (`0`) | `1.87ms` / `45.45ms` | `X-Catalog-Partial: 1` |
| Guest: Product Detail | `200` | `18` (`5` dup) | `6.28ms` / `71.52ms` | `200` | **`14` (`1` dup)** | `3.89ms` / `58.83ms` | Eager-loaded `offerAllocations.offer` |
| Guest: Search Suggestions | `200` | `12` (`5` dup) | `1.49ms` / `7.63ms` | `200` | **`10` (`3` dup)** | `3.51ms` / `11.06ms` | Batched URL resolution (`O(1)` vs `O(N)`) |
| Guest: Search Autocomplete | `200` | `14` (`3` dup) | `8.79ms` / `13.67ms` | `200` | `14` (`3` dup) | `4.29ms` / `19.05ms` | Throttle cache reads account for 4 cache queries |
| Guest: Cart `/cart` | `200` | `1` (`0`) | `0.22ms` / `22.89ms` | `200` | `1` (`0`) | `0.21ms` / `16.32ms` | `delivery_regions` only |
| Guest: Cart Quote (`3` lines + coupon) | `200` | `27` (`9` dup) | `9.10ms` / `12.74ms` | `200` | **`23` (`5` dup)** | `3.72ms` / `16.65ms` | Eliminated `2*N` variant offer N+1 queries |
| Wholesale: Home `/` | `200` | `62` (`9` dup) | `77.41ms` / `818.54ms` | `200` | **`59` (`6` dup)** | **`14.46ms` / `180.50ms`** | Audience isolated pricing preserved |
| Wholesale: Catalog `/catalog` | `200` | `10` (`0`) | `21.49ms` / `216.89ms` | `200` | `10` (`0`) | `2.60ms` / `78.89ms` | — |
| Wholesale: Product Detail | `200` | `18` (`5` dup) | `17.21ms` / `506.13ms` | `200` | **`14` (`1` dup)** | `3.52ms` / `55.50ms` | Eager-loaded `offerAllocations.offer` |
| Wholesale: Cart Quote | `200` | `27` (`9` dup) | `43.62ms` / `53.15ms` | `200` | **`23` (`5` dup)** | `3.12ms` / `15.40ms` | Fixed `offerAllocations.offer` N+1 |
| Wholesale: Account Overview | `200` | `6` (`0`) | `5.32ms` / `243.33ms` | `200` | `6` (`0`) | `1.03ms` / `22.28ms` | — |
| Admin: Dashboard | `200` | `25` (`1` dup) | `13.35ms` / `63.94ms` | `200` | **`20` (`0` dup)** | **`2.19ms` / `15.60ms`** | Consolidated aggregates + reused sum |
| Admin: Orders Index | `200` | `8` (`0`) | `3.83ms` / `60.67ms` | `200` | `8` (`0`) | `1.26ms` / `15.89ms` | — |
| Admin: Order Show | `200` | `24` (`1` dup) | `10.80ms` / `87.35ms` | `200` | `24` (`1` dup) | `4.10ms` / `18.49ms` | Full financial/workflow/notes eager loads |
| Admin: Reports Orders | `200` | `8` (`0`) | `4.51ms` / `52.58ms` | `200` | `8` (`0`) | `1.84ms` / `21.55ms` | — |
| Admin: Reports Sales | `200` | `2` (`0`) | `1.64ms` / `40.70ms` | `200` | `2` (`0`) | `0.69ms` / `13.72ms` | Grouped snapshot join |
| Admin: Reports Inventory | **`500`** | `5` (`0`) | `4.92ms` / `15.57ms` | **`200`** | **`9` (`0`)** | `3.03ms` / `28.99ms` | Fixed missing `InventoryMovement::order()` |
| Admin: Reports Financial | `200` | `8` (`1` dup) | `3.34ms` / `65.63ms` | `200` | `8` (`1` dup) | `1.41ms` / `13.00ms` | Converted transfer summary loop to `2` grouped queries |
| Admin: Reports Promotions | **`500`** | `0` (`0`) | `0.00ms` / `6.57ms` | **`200`** | **`6` (`0`)** | `0.82ms` / `10.81ms` | Fixed `Coupon::withTrashed()` & converted loops to grouped SQL |
| Admin: Reports Employees | `200` | `6` (`2` dup) | `6.75ms` / `73.07ms` | `200` | **`4` (`0` dup)** | `0.64ms` / `10.61ms` | Flat `O(1)` regardless of employee count |
| Admin: Products Index | `200` | `7` (`0`) | `18.45ms` / `162.57ms` | `200` | `7` (`0`) | `1.39ms` / `19.81ms` | — |

---

## 4. MariaDB 10.4.32 `EXPLAIN` Verification (`bw_loadtest_p02`, `200` Products / `400` Variants / `40` Orders)

| Query Target | Type | Selected Key | Rows Examined | Extra |
| :--- | :--- | :--- | ---: | :--- |
| `orders` `submitted_at BETWEEN` (`dashboard`) | `range` | `orders_submitted_at_idx` | `1` | `Using index condition; Using temporary; Using filesort` |
| `orders` `confirmed_at BETWEEN` (`dashboard`) | `range` | `orders_confirmed_at_idx` | `1` | `Using index condition; Using where` |
| `order_histories` `WHERE actor_id IN (...) AND created_at >= ? GROUP BY actor_id, action` | `ref` | `order_hist_actor_time_action_idx` | `1` | `Using where; Using index; Using temporary; Using filesort` (Covering index) |
| `order_payments` `WHERE recorded_by IN (...) AND created_at >= ? GROUP BY recorded_by` | `ref` | `order_pay_recorder_time_idx` | `1` | `Using where; Using index` (Covering index) |
| `products` `EXISTS (product_variants ...)` (`storefront`) | `ALL` / `eq_ref` / `ref` | `NULL` / `distinct_key` / `product_variants_is_active_index` | `200` / `400` | Semi-join materialized `pv` lookup on `200` published rows |
| `products` `name_en LIKE '%Perfume%'` (`search`) | `ALL` | `NULL` | `200` | Leading wildcard `%` disables B-tree prefix index (documented; preserves substring match semantics) |
