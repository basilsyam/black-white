# Black & White — S01 Final Security, Authorization & Sensitive Data Audit Report

**Stage**: S01  
**Date**: 2026-12-23  
**Framework / Runtime**: Laravel 12, PHP `8.2.12`, MariaDB `10.4.32` (isolated test daemon `33317`) & SQLite `:memory:` (Feature/Unit tests), Vite `7.3.8`  
**Audit Posture**: Evidence-based defensive security audit and targeted remediation within the existing architecture. No certification or "100% secure" claim is made; live production infrastructure, TLS configuration, and external integrations remain deployment prerequisites.

---

## 1. Executive Summary

A full defensive review of authentication, session hardening, employee/owner/merchant RBAC, retail vs. wholesale confidentiality, input/output sanitization, server-authoritative pricing/coupons/inventory/payments/refunds, file uploads, Excel exports, backup/restore safety, notifications/outbox boundaries, PWA caching, and dependency manifests was performed.

**Key Outcomes**:
- **6 security/hardening defects identified and resolved** (including 4 primary S01 code/header/view/validation fixes, 1 defensive upload read guard, and 1 PHP 8.2 `MediaAsset::$variants` crash uncovered during MariaDB backup/restore verification).
- **5 focused regression test scenarios** added in `tests/Feature/SecurityAuditRegressionTest.php` and verified green.
- **Full automated verification passed after final edits**: Pint (`passed`), Vite build (`3.36s`), PWA SW test (`1/1`), full PHPUnit (`115 tests, 1259 assertions`), isolated MariaDB `BackupRestoreIntegrationTest` (`1/1`, `17` assertions), and isolated MariaDB `ConcurrencyIntegrationTest` (`10/10`, `37` assertions).
- **1 upstream Medium dependency advisory** kept open as a pre-launch task (`league/commonmark` `2.10.13`, `PKSA-pfdn-kcbw-n4m7`; framework-level indirect paths in `Illuminate\Mail\Markdown` and `Str::markdown`; `--dry-run` confirms safe upgrade to `2.11.1`); `npm audit` returned `0` vulnerabilities.

---

## 2. Modified & Created Files in S01

### Application Fixes
- `app/Http/Middleware/SecurityHeaders.php` *(created)* — Adds default `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, and `Referrer-Policy: strict-origin-when-cross-origin` without overriding tighter route headers (`Referrer-Policy: no-referrer` on recovery views).
- `bootstrap/app.php` *(modified)* — Registers `SecurityHeaders` on the `web` middleware stack (`line 18`).
- `public/.htaccess` *(modified)* — Sets `X-Content-Type-Options "nosniff"` and `X-Frame-Options "SAMEORIGIN"` on Apache static & front-controller responses (`lines 31–32`).
- `app/Http/Controllers/AccountController.php` *(modified)* — Hardens `resolveSafeIntendedUrl()` against backslash redirects, control characters, double slashes, embedded credentials, and cross-guard paths (`lines 120–160`).
- `resources/views/orders/admin/show.blade.php` *(modified)* — Gates `financial_review_reason` alert and `paid_amount_agorot` display behind `@can('payments.view')` (`lines 8–12, 27–29`).
- `app/Http/Controllers/Admin/ReportController.php` *(modified)* — Adds strict date/enum/integer request validation on `dashboard`, `orders`, `sales`, `inventory`, `financial`, `employees`, `exportOrders`, and `exportPayments` (preventing `500` on malformed dates) and explicit `Cache-Control: private, no-store` on financial/order export responses.
- `app/Models/MediaAsset.php` *(modified)* — Fixes PHP 8.2 `ErrorException: Indirect modification of overloaded property App\Models\MediaAsset::$variants` by reading `$this->variants` into a local array before `reset()` (`lines 40–41`).
- `app/Services/MediaService.php` *(modified)* — Guards `file_get_contents($realPath)` (`line 29`) so unreadable temp handles fail cleanly as `ValidationException` (`422`) rather than `500`.

### Regression Tests & Deliverables
- `tests/Feature/SecurityAuditRegressionTest.php` *(created)* — 5 regression tests (`46` assertions).
- `docs/S01/FINAL_SECURITY_REPORT.md` *(created)*
- `docs/S01/SECURITY_FINDINGS.md` *(created)*
- `docs/S01/AUTHORIZATION_MATRIX.md` *(created)*
- `docs/S01/TEST_EVIDENCE.md` *(created)*
- `docs/IMPLEMENTATION_LOG.md` *(updated)*

---

## 3. Domain Audit Summary

1. **Authentication & Sessions**: Password hashing via Laravel casts/Bcrypt, session regeneration on login, complete invalidation on logout, and per-request enforcement in `VerifyAccountSession` (deactivated users invalidated immediately, remember-me restricted strictly to active `customer` accounts, `session_version` mismatches terminate old sessions). Customer password recovery uses 15-minute SHA-256 single-use tokens swapped out of URLs into session with `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow`, and `Cache-Control: private, no-store` (`CustomerRecoveryService`).
2. **RBAC & Account Protection**: `Permissions::allows()` enforces group `.view` dependencies (`AUTHORIZATION_MATRIX.md`). `AccountPolicy` blocks self-modification, owner tampering, privilege escalation above actor permissions, and non-owner merchant approval/suspension.
3. **Wholesale Price Confidentiality**: Wholesale prices are gated by `PricingAudience` (requires `account_type` / active `merchant_status === 'approved'`), protected from retail exposure in storefront views/JSON/search/SEO markup, and verified across `StorefrontSeoTest`, `F17F18MerchantWholesaleTest`, and `public/sw.js` (`pwa-cache.test.cjs`).
4. **Input Validation, Raw SQL & XSS**: `whereRaw`/`orderByRaw`/`selectRaw` calls across `CatalogService`, `FinancialService`, `ReportingService`, `ReturnInquiryService`, `SearchService`, and `BackupService` rely on parameterized `?` bindings or strict allowlists (`$locale`, `$sort`, `$audience`). JavaScript uses `escapeHtml()` (`cart.js`) or `textContent`/`createElement` (`checkout.js`, `search.js`, `offer-admin.js`), and Blade embeds JSON via `JSON_HEX_*` flags.
5. **Pricing, Coupons, Inventory, Payments & Refunds**: Verified server-authoritative totals and transactional InnoDB row-level locks (`ConcurrencyIntegrationTest`: `10/10` passed on MariaDB `33317`). Order confirmation URLs require valid Laravel `signed` signatures (`/orders/{order}/success`).
6. **Uploads, XLSX Exports & Backups**: `MediaService` inspects magic bytes (`finfo`), dimensions, file size, and re-encodes via GD into UUID paths. `XlsxExporter` escapes spreadsheet formulas (`=`, `+`, `-`, `@`). Backups exclude `.env`/`APP_KEY` under private `storage/app/private/backups`, `RestoreService` guards archive paths against traversal (`..`, `\`, leading `/`), and live `/admin/backups/{backup}/restore` enforces `HTTP 503` outside `testing`.
7. **PWA & Outbox**: `public/sw.js` only intercepts explicit GET storefront navigation fallback paths and content-hashed `/build/assets/*` files without `private`/`no-store` cache headers; mutating POST/PATCH/DELETE and `/admin` routes never enter SW caches. `WHATSAPP_ENABLED=false` remains default and historical outbox records require explicit approval.

---

## 4. Open Risks, Advisories & Deployment Prerequisites

Before exposing the application to live internet traffic, operators must complete the following items outside application code:
1. **Production `.env` Hardening (`S01-F08`)**: Set `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, unique `APP_KEY`, `SESSION_SECURE_COOKIE=true`, and verify `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` (already defaults in `config/session.php`). Do **not** deploy dev `.env.example` settings.
2. **Runtime Process Model (`P02` + `S01`)**: Use PHP-FPM (`php artisan config:cache` + OPcache) rather than multi-threaded ZTS `mod_php` without pre-cached config.
3. **Edge TLS & Headers (`S01-F04`)**: Enable HTTPS redirects, `Strict-Transport-Security` (HSTS), and an environment-tested `Content-Security-Policy` at the web server / proxy layer once hosting capabilities are verified.
4. **Dependency Maintenance — Open Pre-Launch Task (`S01-F05`)**: Do **not** consider `league/commonmark` (`2.10.13`) harmless solely from absence of direct `app/`/`resources/` calls—`laravel/framework v12.77.0` binds it via `Illuminate\Support\Str::markdown()` and `Illuminate\Mail\Markdown` / `Mailable`. Before launch, run `composer update league/commonmark` (`--dry-run` confirmed clean `2.10.13 => 2.11.1` upgrade), verify `composer audit`, and re-run tests.
5. **Admin/Staff Account Recovery (`S01-F08`)**: Documented operational gap — owner/employee self-service forgot-password is not implemented; staff credentials are managed by owner/authorized employee admins.
6. **External WhatsApp Activation**: Keep `WHATSAPP_ENABLED=false` until the Meta WhatsApp Cloud adapter, webhook signature verification (`X-Hub-Signature-256`), and queue/scheduler workers are explicitly provisioned and approved.

---

## 5. Stop Condition & Git State

Per S01 instructions:
- All S01 fixes, regression tests, and audit reports are committed locally on `main` (without pushing to any remote).
- **No `git push`, remote upload, or deployment was performed.**
