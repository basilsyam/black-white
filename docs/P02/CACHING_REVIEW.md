# Black & White — P02 Cache & PWA Safety Audit

## 1. HTTP Cache-Control Matrix (Verified via Live `127.0.0.1:18088` Apache Headers & Route Middleware)

| Resource / Route Group | Policy (`Cache-Control`) | Verified Evidence | Safety Assessment |
| :--- | :--- | :--- | :--- |
| Hashed Vite assets (`/build/assets/*-<hash>.{css,js,woff2,webp}`) | `public, max-age=31536000, immutable` | Verified HTTP `200` on `app-*.css` (`ASSET_CACHE=public, max-age=31536000, immutable`) via `public/.htaccess` `BW_IMMUTABLE_ASSET` rule | Safe — filenames contain Vite content hashes; rebuilt bundles change URL automatically |
| Storefront HTML & AJAX (`/`, `/catalog*`, `/cart*`, `/checkout*`, `/search/*`, `/orders/track*`, `/coupons/validate`, `/merchant/*`) | `private, no-store` | Verified HTTP `200` on `/catalog` (`CACHE=no-store, private`); enforced via `cache.headers:private;no_store` route groups in `routes/web.php` | Safe — prevents shared/CDN caches from ever serving wholesale prices to retail/guest users |
| Authenticated Customer / Merchant / Admin / Sales (`/account*`, `/admin*`, `/profile`, `/logout`) | `private, no-store` | Enforced via `cache.headers:private;no_store` middleware in `routes/web.php` | Safe — prevents post-logout back-button/shared-proxy leakage |
| Static SEO & Legal (`/info/*`, `/robots.txt`, `/sitemap.xml`) | Default public text/HTML without private data | `routes/web.php` | Safe — contains no user, stock, or session state |

---

## 2. Service Worker (`public/sw.js`) Security & Offline Boundaries

Audited [public/sw.js](file:///d:/عطر/public/sw.js) and verified with `node tests/pwa-cache.test.cjs` (`1/1 passed`):

1. **Same-Origin & `GET`-Only**: Ignores non-`GET` methods (`POST`, `PATCH`, `DELETE`), cross-origin requests, and URLs outside service worker scope.
2. **No Dynamic HTML or API Caching**:
   - Navigation requests on `^$|catalog(?:\/.*)?|cart|wishlist$` ALWAYS go to the network (`fetch(request)`). Only on offline network failure does `sw.js` return the pre-cached static fallback `offline-{ar,en,he}.html` with `Cache-Control: no-store`.
   - Never caches `/checkout`, `/account`, `/admin`, `/login`, `/register`, `/cart/quote`, `/coupons/validate`, or any JSON payload.
3. **Hashed Asset Whitelist Only**: Caches `^build\/assets\/[\w.-]+-[\w-]{8,}\.(css|js|woff2)$` with no query string only when response is `ok`, non-redirected, matches expected MIME type, and does not carry `private`/`no-store`.
4. **No Offline Order Queueing / Auto-Replay**: Offline form submissions with `method !== 'get'` are intercepted in `resources/js/pwa.js` (`event.preventDefault()`), focusing `[data-offline]` without queueing or replaying orders upon reconnect.

---

## 3. Application Cache & Session Drivers

- **Drivers Retained**: `CACHE_STORE=database`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database` preserved untouched per policy rules.
- **No Stale Authoritative Data**: Prices, offers, inventory, coupons, and merchant entitlements are always resolved server-side from authoritative DB rows/snapshots.
- **Safe Request-Scoped Schema Memoization**: New helper [RequestSchema.php](file:///d:/عطر/app/Support/RequestSchema.php) stores `hasTable`/`hasColumn` results solely in `request()->attributes` for the duration of a single HTTP request — never persisted across requests, sessions, or cache tables.
- **Operational Caution**: Avoid running global `php artisan cache:clear` unnecessarily on shared production DB caches because `backups` / rate limiters share the `cache` table. Use `config:cache`, `route:cache`, and `view:cache` selectively during deployment.
