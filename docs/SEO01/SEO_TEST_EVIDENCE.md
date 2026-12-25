# Black & White — SEO01 Test & Verification Evidence

All automated checks below were executed cleanly in isolated local test environments after the final SEO01 code edit. No live database data was touched, and no external search engine or social platform was contacted.

---

## 1. Executed Checks (Post-Final Edit)

| Command | Scope / Environment | Result | Details | Exit |
| :--- | :--- | :--- | :--- | :--- |
| `C:\xampp\php\php.exe vendor/bin/pint --test` | Full PHP codebase style verification | **PASSED** | `{"tool":"pint","result":"passed"}` | `0` |
| `npm run build` | Vite `7.3.8` asset compilation (`resources/js/share.js`, fonts, CSS) | **PASSED** | `91` modules transformed in `2.71 s`; `app` JS `116.68 kB` (`37.98 kB` gzip) | `0` |
| `node tests/pwa-cache.test.cjs` | `public/sw.js` cache boundary test | **PASSED** | `1/1` passed (`69.67 ms`) | `0` |
| `C:\xampp\php\php.exe vendor/bin/phpunit tests/Feature/StorefrontSeoTest.php` | Dedicated SEO, XML, JSON-LD, wholesale isolation & robots suite (`sqlite :memory:`) | **PASSED** | `3 tests, 83 assertions` (`2.88 s`) | `0` |
| `C:\xampp\php\php.exe vendor/bin/phpunit` | Complete Feature + Unit suite (`phpunit.xml`, `sqlite :memory:`) | **PASSED** | `116 tests, 1325 assertions` (`36.79 s`, `96.00 MB`) | `0` |

---

## 2. Detailed Assertions Verified in `StorefrontSeoTest.php`

1. **`test_sitemap_canonical_info_locales_and_robots_use_configured_domain`**
   - Homepage (`/?lang=en`) emits `rel="canonical" href="https://store.example.test/?lang=en"`, `<meta name="robots" content="index, follow">`, `<meta name="description">`, absolute `og:image`, and decodable `@graph` JSON-LD containing `Organization` and `WebSite`.
   - Info page (`/info/about?lang=en`) switches `SetLocale` to `en`, renders English body (`About us`), `lang="en" dir="ltr"`, self canonical, and reciprocal `hreflang="ar"` + `hreflang="he"`.
   - `/login`, `/cart`, `/checkout`, `/orders/track`, and authenticated `/admin/dashboard` emit `noindex, nofollow`.
   - `/catalog?q=oud&lang=en` and `/catalog?min_price=10&max_price=500&lang=en` emit `<meta name="robots" content="noindex, follow">` and omit `<link rel="alternate" hreflang=...>`.
   - `/robots.txt` advertises `https://store.example.test/sitemap.xml` and includes `Disallow: /search` and `Disallow: /checkout`.

2. **`test_sitemap_xml_validates_and_excludes_draft_archived_and_private_urls`**
   - `DOMDocument::loadXML()` validates `/sitemap.xml` XML syntax cleanly.
   - Confirms inclusion of published products (`?lang=ar|en|he`), visible brands (`catalog?brands%5B0%5D=ID`), and visible categories (`catalog?category_id=ID`).
   - Confirms exclusion of draft products, soft-deleted/archived products, hidden brands, redirecting `/catalog/brands` & `/catalog/brands/{id}`, `/checkout`, `/cart`, and `/admin`.
   - Verifies `/catalog/brands/{brand}?lang=en` returns `301` redirect to `/catalog?brands%5B0%5D={id}&lang=en`, single-brand catalog renders manager SEO title/description, and unpublished/archived slugs on `/catalog/products/slug/*` return `404`.

3. **`test_structured_data_retail_offer_wholesale_isolation_social_meta_and_slug_redirect`**
   - Product HTML renders `og:type="product"`, absolute `og:image` (`https://store.example.test/storage/products/sauvage-gallery.webp`), `og:image:width="1400"`, `og:image:height="1400"`, `twitter:card="summary_large_image"`, and localized canonical `[data-share-url]`.
   - Decodes `<script type="application/ld+json">` verifying `Product`, `sku`, absolute `image`, retail `"price":"100.00"`, `InStock`, and absence of fabricated `aggregateRating`.
   - Loads the same product page authenticated as an **approved wholesale merchant** and confirms HTML JSON-LD still exposes only retail `"100.00"` (never wholesale `"70.00"`).
   - Verifies reciprocal `hreflang` omits an empty `name_he` translation slot.
   - Confirms published slug redirect (`/catalog/products/slug/seo-en-...` -> `/catalog/products/{id}`).

---

## 3. Non-Executed / External Scope

- **Live Google Search Console / Google Rich Results Live URL Test**: Not executed (unregistered/unhosted domain).
- **Live WhatsApp / Facebook Open Graph Scraper Tests**: Not executed (no public internet domain deployed).
- **MariaDB Concurrency / Backup Integration Suites**: Unchanged database schema, locking, and backup/restore layers since S01 (`10/10` and `1/1` passed in S01).
