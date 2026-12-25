# Black & White — SEO01 Audit Checklist

| Area | Requirement | Status | Notes / Evidence |
| :--- | :--- | :--- | :--- |
| **Localized Metadata** | Unique localized `<title>`, `<meta name="description">`, OG tags across `ar`, `en`, `he` | **Completed** | Homepage, collections, brands, categories, products, info pages (`lang/*/seo.php`, `StorefrontSeo`, `layout.blade.php`) |
| **Manager SEO Fields** | Prefer `seo_title_*` & `seo_description_*` with accurate published fallbacks | **Completed** | `StorefrontSeo::metadata()`, tested in `CatalogTest` & `StorefrontSeoTest` |
| **No Fake Claims** | Zero fabricated ratings, reviews, or unverified product claims | **Completed** | No `aggregateRating`/`review` in `StorefrontSeo` |
| **Language Switching** | Preserve equivalent page and honor `?lang=` on public pages incl. `/info/*` | **Completed** | Fixed `SetLocale.php` to include `info.*` |
| **Canonical & Hreflang** | Self-referencing canonicals + reciprocal `hreflang` + `x-default`; omit missing translations | **Completed** | `StorefrontSeo::availableLocales()` & `layout.blade.php` |
| **Duplicate Filter / Search Control** | Prevent indexing of `?q=` internal search & multi-filter combinations | **Completed** | Emits `<meta name="robots" content="noindex, follow">`, omits `hreflang` tags |
| **Redirect Cleanup** | Exclude redirecting routes (`catalog.brands`, `catalog.brand`) from `sitemap.xml` | **Completed** | Uses `/catalog?brands[0]=id`; `brand()` issues `301` preserving `lang`; `slug()` checks `published()` (`404` on drafts) |
| **Historical Slugs** | Safe redirect when historical slugs exist; document schema limit | **Completed (Limited)** | Current slugs redirect `301` to `/catalog/products/{id}`; no `slug_histories` migration exists (documented) |
| **Sitemap & Robots** | Valid XML from `config('app.url')`; exclude draft/archived/private URLs; accurate `robots.txt` | **Completed** | Validated with `DOMDocument::loadXML()` (`StorefrontSeoTest`) + `Disallow: /search` |
| **Social Sharing** | Absolute `og:image` + dimensions, `og:type`, `og:title`, `og:description`, canonical `[data-share-url]` | **Completed** | Verified in HTML (`StorefrontSeoTest`); Web Share passes `{ title, url }` |
| **JSON-LD Structured Data** | Valid `Product` + retail `Offer` (and `Organization` + `WebSite` on `/` ) | **Completed** | Validated JSON decode & retail pricing in `StorefrontSeoTest` & `CatalogTest` |
| **Wholesale Confidentiality** | Wholesale price never appears in HTML JSON-LD or social meta even for wholesale users | **Completed** | Tested acting as approved wholesale merchant (`StorefrontSeoTest`) |
| **Private / Admin `noindex`** | `noindex, nofollow` on `/login`, `/cart`, `/checkout`, `/orders/track`, `/account/*`, `/admin/*` | **Completed** | `layout.blade.php` + `admin-layout.blade.php` + `StorefrontSeoTest` |
| **Live External Verification** | Googlebot / Google Rich Results / live Facebook & WhatsApp link scraper fetch | **Blocked / Not Executed** | Pending domain purchase & deployment (`DEP01`) |
