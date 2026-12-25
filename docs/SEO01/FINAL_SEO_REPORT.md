# Black & White — SEO01 Final Technical SEO & Product Sharing Report

**Stage**: SEO01  
**Date**: 2026-12-23  
**Scope**: Technical SEO, localized metadata (`ar` / `en` / `he`), canonical & reciprocal `hreflang` rules, `sitemap.xml` & `robots.txt`, product JSON-LD & social-sharing metadata, duplicate-filter / privacy `noindex` rules, and P02/S01 preservation.  
**Live Domain Note**: The final Palestinian production domain has not yet been confirmed or registered (`APP_URL` remains configuration-driven via `config('app.url')`). No live indexing, Google Search Console submission, or external social scraper fetches were performed, and no ranking or indexing guarantees are claimed.

---

## 1. Executive Summary

An audit of the storefront SEO pipeline identified and resolved several real gaps without changing approved visual designs, commercial pricing rules, routes, or database data:

1. **Info Route Language Switching (`SetLocale`)**: `/info/{about|returns|privacy|terms|contact}?lang=ar|en|he` previously ignored the `?lang=` query parameter because `SetLocale` only accepted `home` and `catalog.*`, breaking direct `hreflang` and `sitemap.xml` alternate navigation. Updated to include `info.*`.
2. **Redirecting URLs Inside `sitemap.xml` & Internal Links**: `StorefrontSeo` previously included `catalog.brands` (`301` redirect to `catalog.index`) and `catalog.brand` (`302` redirect to `catalog.index?brands[]=id`). `StorefrontSeo` now emits canonical `/catalog?brands[0]={id}&lang=...` entries, `CatalogController::brand()` permanently redirects (`301`) preserving `lang`, and `product-card.blade.php` links directly to the canonical brand-filtered catalog URL.
3. **Unpublished Slug Leakage (`CatalogController::slug`)**: `/catalog/products/slug/{slug}` previously redirected (`301`) even unpublished/draft products instead of returning `404`. Now strictly scoped to `Product::published()`.
4. **Relative Image URLs in OG & JSON-LD**: `StorefrontSeo` previously passed relative `/storage/...` URLs into `og:image` and `Product.image`. All social and structured-data image URLs are now normalized to absolute `config('app.url')`-based URLs (`StorefrontSeo::absoluteUrl()`), defaulting non-product pages and photo-less items to `pwa-512.png`, and attaching `og:image:width` / `og:image:height` when available from `MediaAsset` variants.
5. **Localized Page Metadata & Homepage Schema**: Added dedicated localized `title`/`description` fallbacks (`lang/{ar,en,he}/seo.php`) for homepage, catalog collections (`all`, `perfumes`, `bakhoor`, `gift_boxes`, `new_arrivals`, `coming_soon`, `best_sellers`, `offers`, `daily_offers`), single brand/category catalog pages, and info pages, plus homepage `Organization` + `WebSite` JSON-LD using only real configured brand identity and links.
6. **Duplicate Filter / Internal Search & Admin `noindex`**: Internal search (`?q=...`), multi-filter combinations, sort variants, and out-of-policy filter queries now emit `<meta name="robots" content="noindex, follow">` without `hreflang` bloat, while `/robots.txt` adds `Disallow: /search` and `admin-layout.blade.php` adds `<meta name="robots" content="noindex, nofollow">`.

---

## 2. Modified & Created Files

### Application & Views
- `app/Http/Middleware/SetLocale.php` — Honors `?lang=` on `info.*` alongside `home` and `catalog.*`.
- `app/Support/StorefrontSeo.php` — Absolute media/brand/category/product URL helpers, `availableLocales()` omitting untranslated locale slots, filter-aware `page()` canonical/robots/alternates, cleaned XML `sitemap()`, homepage/collection/info metadata helpers, homepage `Organization` + `WebSite` JSON-LD, and enriched retail-only `Product` JSON-LD (`sku`, `itemCondition`, absolute `gallery`/`detail` `image`, retail `Offer`).
- `app/Http/Controllers/CatalogController.php` — Passes single-brand, category, or collection SEO metadata to `catalog.storefront.index`; converts `brand()` HTML redirect to `301` preserving `lang`; restricts `slug()` strictly to `Product::published()`.
- `resources/views/components/layout.blade.php` — Emits dynamic `robots`, gated `hreflang` + `x-default`, `description`, `og:type`, `og:site_name`, `og:locale`, `og:locale:alternate`, `og:url`, `og:title`, `og:description`, `og:image` (+ dimensions), and Twitter Card tags (`summary_large_image` / `summary`).
- `resources/views/components/admin-layout.blade.php` — Adds `<meta name="robots" content="noindex, nofollow">`.
- `resources/views/home.blade.php` — Passes `homeMetadata()` and `homeStructuredData()` to `<x-layout>`.
- `resources/views/catalog/storefront/index.blade.php` — Renders resolved `$pageTitle` / `$seoMetadata['title']` per collection, brand, or category.
- `resources/views/info/page.blade.php` — Passes `infoMetadata($page)`.
- `resources/views/catalog/storefront/show.blade.php` — Uses localized canonical product URL for `[data-share-url]` and WhatsApp product inquiry link.
- `resources/views/components/product-card.blade.php` — Links brand badge directly to canonical `catalog.index` brand filter (`brands[]`).
- `resources/js/share.js` — Passes `{ title: document.title, url }` to Web Share API when supported.
- `routes/web.php` — Adds `Disallow: /search` in `/robots.txt`.
- `lang/ar/seo.php`, `lang/en/seo.php`, `lang/he/seo.php` — Localized storefront and collection titles, descriptions, and metadata fallbacks.

### Tests & Documentation
- `tests/Feature/StorefrontSeoTest.php` — Expanded from 2 to 3 comprehensive test scenarios (`83` assertions).
- `docs/SEO01/FINAL_SEO_REPORT.md`
- `docs/SEO01/SEO_CHECKLIST.md`
- `docs/SEO01/SEO_TEST_EVIDENCE.md`
- `docs/IMPLEMENTATION_LOG.md`

---

## 3. Route, Canonical & Language Decisions

1. **Canonical Query-Based Locale Scheme**: Existing routes share stable paths (`/`, `/catalog`, `/catalog/products/{id}`, `/info/*`) with `?lang={ar|en|he}`. `StorefrontSeo` emits self-referencing canonicals, reciprocal `hreflang="ar|en|he"` alternates, and `hreflang="x-default"` pointing to Arabic (`ar`), omitting any locale where a record has an empty `name_{locale}`.
2. **Duplicate Filter & Search URL Policy**:
   - Indexable with `index, follow`: homepage (canonical strips ephemeral `f09_*`/`f10_*` widget params), collection pages (`perfumes`, `bakhoor`, `gift_boxes`, `new_arrivals`, `coming_soon`, `best_sellers`, `offers`, `daily_offers`), single visible `category_id`, single visible `brands[]`, clean pagination (`page > 1` on clean indexable views), and `/info/*`.
   - Non-indexable with `noindex, follow` (and `hreflang` tags suppressed): internal search `?q=...`, price ranges (`min_price`/`max_price`), non-default `sort`, multi-brand intersections, `variant_label`, `availability`, `type`/`gender` combinations, or hidden/non-existent brand/category IDs.
3. **Private & Transactional Routes**: `/login`, `/register`, `/forgot-password`, `/password/reset`, `/cart`, `/wishlist`, `/checkout`, `/orders/track`, `/account/*`, `/merchant/*`, and `/admin/*` emit `<meta name="robots" content="noindex, nofollow">` (and recovery routes also send `X-Robots-Tag: noindex, nofollow` + `Referrer-Policy: no-referrer`). Authentication/authorization remains the sole access boundary (`robots.txt` is advisory only).

---

## 4. Sitemap & Structured Data Coverage

- **`/sitemap.xml`**: Streamed valid UTF-8 XML (`Cache-Control: public, max-age=300`) covering:
  - Indexable static/collection/info routes (`home`, `catalog.index`, collections, `info.*`) in `ar`, `en`, and `he`.
  - Visible non-deleted brands as `/catalog?brands[0]={id}&lang=...` with `lastmod`.
  - Visible non-deleted categories as `/catalog?category_id={id}&lang=...` with `lastmod`.
  - Published products eligible for public viewing (`hasAvailableStock()`, `allow_sold_out_page = true`, or `is_coming_soon = true`) as `/catalog/products/{id}?lang=...` with `lastmod`.
  - Excludes all drafts, scheduled-future products, soft-deleted/archived items, hidden-when-sold-out products with `0` stock, hidden brands/categories, `/admin`, `/account`, `/cart`, `/checkout`, `/login`, and `/catalog/brands` redirects.
- **Structured Data (`JSON-LD`)**:
  - **Homepage**: `Organization` (configured name, `url`, `logo`, real social links from `StorefrontLinks`) + `WebSite`.
  - **Product Detail**: `Product` (`name`, plain-text `description`, optional `Brand`, absolute `image`, `url`, active primary variant `sku`) and a single `Offer` strictly priced using `PricingService::priceVariant($variant, 'retail')` (`ILS`, `InStock` / `OutOfStock`, `NewCondition`), suppressed cleanly when `coming_soon`. Never leaks wholesale prices—even when an approved wholesale merchant loads the page. Never emits fabricated ratings or reviews.

---

## 5. Known Limitations & Unverified Items

1. **No Historical Slug Archive Table**: Storefront product URLs canonically use `/catalog/products/{id}`, while `/catalog/products/slug/{slug}` handles current slugs (`301` redirect for published products). Because the database schema has no `slug_histories` table, renaming a product's slug does not retain redirects from previously deleted slugs (a separate schema migration would be required if historical slug tracking is wanted later).
2. **Multi-Variant Product Pricing in JSON-LD**: `StorefrontSeo::product()` outputs one primary available variant `Offer` (`@type: Offer`, keeping compatibility with existing `CatalogTest` and `StorefrontSeoTest` expectations) rather than `AggregateOffer` ranges across variants with differing volumes/prices. Documented as a deliberate design choice.
3. **Photo-less Products Fallback**: Published products without uploaded `ProductImage` assets fall back in `og:image`/`twitter:image` to `pwa-512.png` rather than leaving `og:image` empty; managers should still upload WebP/JPEG product photography for optimal sharing previews.
4. **Domain Not Yet Live / External Crawlers Untested**: Because the Palestinian production domain is unconfirmed and deployment has not occurred (`DEP01` is separate), live crawls by Googlebot, Facebook Sharing Debugger, and WhatsApp link preview bots remain unverified.
5. **Unresolved Deployment Blockers from Prior Stages (P02 / S01)**:
   - **Open Pre-Launch Dependency Task (`S01-F05`)**: `league/commonmark` (`2.10.13`, `PKSA-pfdn-kcbw-n4m7`) remains unresolved and must **not** be dismissed based on direct `app/`/`resources/` absence alone (`laravel/framework v12.77.0` integrates it indirectly in `Illuminate\Mail\Markdown` / `Mailable` and `Str::markdown()`). `--dry-run` confirmed safe upgrade `2.10.13 => 2.11.1`; execute `composer update league/commonmark` and re-test before launch.
   - Apply production `.env` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<final-domain>`, `SESSION_SECURE_COOKIE=true`, PHP-FPM + `config:cache`, HSTS/CSP).

---

## 6. Post-Domain Configuration Checklist

Once the final Palestinian domain is purchased and DNS/TLS are provisioned:
1. Update `APP_URL` in production `.env` to `https://<confirmed-domain>` (no trailing slash) and run `php artisan config:cache`.
2. Verify `https://<confirmed-domain>/robots.txt` references `Sitemap: https://<confirmed-domain>/sitemap.xml` and `sitemap.xml` URLs match the exact `https://` canonical host.
3. Verify direct public HTTPS reachability of `/storage/products/*`, `/media/hero/*`, and `/pwa-512.png` (`storage:link` + Apache/Nginx static serving).
4. Submit `https://<confirmed-domain>/sitemap.xml` in Google Search Console and test a sample product link in Meta Sharing Debugger & WhatsApp preview.

---

## 7. Stop Condition

All SEO01 changes, regression tests, and handover documentation are complete locally. **Deployment and `DEP01` were not started.**
