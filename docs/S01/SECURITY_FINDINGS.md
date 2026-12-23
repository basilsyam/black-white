# Black & White — S01 Security Findings Register

**Audit Scope**: Laravel 12 e-commerce storefront, checkout/order engine, wholesale entitlement, admin/sales RBAC, payments/refunds, uploads, XLSX exports, backups/restore, notifications/WhatsApp outbox, PWA service worker, and dependency manifests.  
**Audit Date**: 2026-12-23  

---

## Summary Table

| ID | Severity | Area | Status | Component |
| :--- | :--- | :--- | :--- | :--- |
| `S01-F01` | **Medium** | Open Redirect Bypass Hardening | **Fixed** | `app/Http/Controllers/AccountController.php` (`resolveSafeIntendedUrl`) |
| `S01-F02` | **Medium** | Admin Order Financial Field Exposure | **Fixed** | `resources/views/orders/admin/show.blade.php` |
| `S01-F03` | **Medium** | Report Filter Validation (`500` on Malformed Dates) & Export Cache Headers | **Fixed** | `app/Http/Controllers/Admin/ReportController.php` |
| `S01-F04` | **Low-Medium** | Baseline HTTP Security Headers | **Fixed** | `app/Http/Middleware/SecurityHeaders.php`, `bootstrap/app.php`, `public/.htaccess` |
| `S01-F05` | **Medium** | Dependency Security Advisory (`league/commonmark`) | **Open (Mitigated / Unused)** | `composer.lock` (`league/commonmark` `2.10.13`) |
| `S01-F06` | **Low** | Media Variant Accessor Exception (`ErrorException` on Missing Variant Key) & Unreadable Upload Guard | **Fixed** | `app/Models/MediaAsset.php`, `app/Services/MediaService.php` |
| `S01-F07` | **Low / Design Note** | Operational Payment Status & `[$]` Review Flag on Orders Views | **Documented (Preserved per Policy)** | `resources/views/orders/admin/index.blade.php`, `resources/views/orders/admin/show.blade.php` |
| `S01-F08` | **Low / Ops Prerequisite** | Production `.env`, Session Cookie TLS Flags, ZTS `mod_php`, HSTS/CSP & Staff Recovery | **Documented (Deployment Prerequisite)** | `.env.example`, `config/session.php`, hosting runtime |

---

## Detailed Findings

### `S01-F01` — Open Redirect Bypass Hardening on Login Intended URL
- **Severity**: Medium
- **Risk**: Authentication `intended` parameter or `session('url.intended')` previously parsed URLs without explicitly rejecting backslashes (`/\evil.com`, `\\evil.com`), ASCII control characters (`\r`, `\n`), protocol-relative paths (`///evil.com`), or embedded URL credentials (`user@host`). Depending on user-agent URL normalization, backslash/double-slash targets can trigger off-site redirects after login.
- **Verification**: Code inspection of `AccountController::resolveSafeIntendedUrl()` and regression test `SecurityAuditRegressionTest::test_login_intended_redirect_blocks_backslash_and_external_open_redirects`.
- **Root Cause**: `parse_url()` normalization differences across browsers for leading backslashes and control characters were not pre-screened before host/path validation.
- **Fix Applied**: `AccountController::resolveSafeIntendedUrl()` (`lines 120–145`) now rejects backslashes (`str_contains($candidate, '\\')`), control characters (`/[\x00-\x1F\x7F]/`), leading `//`, URL `user`/`pass` components, non-leading `/` paths, double-slash paths (`str_starts_with($path, '//')`), and cross-guard paths (`/admin`, `/merchant` for `customer` logins).
- **Regression Test**: `SecurityAuditRegressionTest::test_login_intended_redirect_blocks_backslash_and_external_open_redirects` (passed).
- **Remaining Limitation**: None within app layer; web server still enforces same-host canonical routing.

### `S01-F02` — Financial Amount & Financial Review Note Exposure on Admin Order Detail
- **Severity**: Medium
- **Risk**: Every active employee automatically holds `orders.view` (`Permissions::INCLUDED`). On `resources/views/orders/admin/show.blade.php`, `financial_review_reason` (line 10) and `paid_amount_agorot` (`Paid: X ILS`, line 28) were rendered unconditionally without checking `payments.view`.
- **Verification**: Template inspection of `orders/admin/show.blade.php` and automated feature assertion as an employee without `payments.view`.
- **Root Cause**: View-level omission of `@can('payments.view')` around paid total and financial review reason blocks.
- **Fix Applied**: Wrapped both the `requires_financial_review` alert (`lines 8–12`) and paid amount display (`lines 27–29`) in `@can('payments.view') ... @endcan`.
- **Regression Test**: `SecurityAuditRegressionTest::test_order_show_hides_paid_amount_and_financial_review_reason_without_payments_view` (passed).
- **Remaining Limitation**: `orders/admin/index.blade.php` and `show.blade.php` intentionally keep `payment_status` (`unpaid`/`partial`/`paid`) visible alongside operational order totals (`S01-F07`).

### `S01-F03` — Malformed Report Date Filters Throwing HTTP `500` & Explicit Export Cache Headers
- **Severity**: Medium
- **Risk**: Passing malformed `date_from`, `date_to`, or `period` query strings to `Admin\ReportController` endpoints reached `CarbonImmutable::parse(...)` unvalidated, producing uncaught exceptions (`500`). Additionally, `exportOrders()` and `exportPayments()` relied solely on route-group headers rather than explicit download `Cache-Control: private, no-store` headers alongside `exportShipping()`.
- **Verification**: Inspection of `app/Http/Controllers/Admin/ReportController.php` and automated requests sending invalid dates (`not-a-date`, `99-99-9999`) returning `422`.
- **Root Cause**: Missing request validation in `dashboard`, `orders`, `sales`, `inventory`, `financial`, `employees`, `exportOrders`, and `exportPayments`.
- **Fix Applied**: Added `$request->validate([...])` (`date_format:Y-m-d`, strict enum/integer/array rules) across all report & export actions (`ReportController.php` lines 29–395) and explicit `'Cache-Control' => 'private, no-store'` on `exportOrders` and `exportPayments` download responses.
- **Regression Test**: `SecurityAuditRegressionTest::test_admin_reports_reject_malformed_dates_with_422_instead_of_500` (passed).
- **Remaining Limitation**: None; report queries continue rejecting non-`payments.view` `payment_status`/`refund_review_status` filters (`orders()`, lines 59–61).

### `S01-F04` — Baseline HTTP Security Headers (`nosniff`, `SAMEORIGIN`, `Referrer-Policy`)
- **Severity**: Low-Medium
- **Risk**: Default responses and static Apache assets did not emit `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, or a baseline `Referrer-Policy`.
- **Verification**: Response header inspection via feature tests (`home` and `password.forgot`).
- **Root Cause**: No global web security header middleware or Apache `mod_headers` directives configured.
- **Fix Applied**: Added `App\Http\Middleware\SecurityHeaders` appended to the `web` middleware stack (`bootstrap/app.php:18`), setting `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, and `Referrer-Policy: strict-origin-when-cross-origin` only if unset (preserving `Referrer-Policy: no-referrer` on customer recovery routes), and added `nosniff` + `SAMEORIGIN` to `public/.htaccess` lines 31–32.
- **Regression Test**: `SecurityAuditRegressionTest::test_security_headers_applied_and_recovery_preserves_no_referrer` (passed).
- **Remaining Limitation**: `Strict-Transport-Security` (HSTS) and an explicit `Content-Security-Policy` should be configured only after confirming production TLS and asset origins on the target hosting environment.

### `S01-F05` — Dependency Advisory: `league/commonmark` `2.10.13` (Open Pre-Launch Task)
- **Severity**: Medium (`PKSA-pfdn-kcbw-n4m7` / `GHSA-3jp3-hwvj-8g9p`)
- **Risk**: Dependency `league/commonmark` (`>=2.6.0,<2.11.1`) has an upstream algorithmic complexity / memory-exhaustion advisory (~32 KB Markdown input exhausting 128 MB `memory_limit` via table/link parsing, reported `2026-12-22`). **Must not be treated as safe merely because `app/` and `resources/` have no direct calls.**
- **Indirect Usage Inspection**: `composer why league/commonmark` confirms `laravel/framework v12.77.0 requires league/commonmark (^2.8.1)`. Framework paths (`vendor/laravel/framework/src/Illuminate/Support/Str.php` `Str::markdown()` / `Str::inlineMarkdown()` and `vendor/laravel/framework/src/Illuminate/Mail/Markdown.php` / `Mailable.php`) wire `CommonMark` (`MarkdownConverter`, `TableExtension`) indirectly, so any framework helper, notification, or future email template invoking Markdown would hit the vulnerable parser. `npm audit --json` reported `0` vulnerabilities across `163` packages.
- **Root Cause**: Transitive framework dependency version pinned at `2.10.13` in `composer.lock`.
- **Safe Update Verification (`--dry-run`)**: Executed `composer update league/commonmark --dry-run --no-interaction`, confirming a clean single-package upgrade `league/commonmark (2.10.13 => 2.11.1)` (`0 installs, 1 update, 0 removals`) within `laravel/framework` constraints.
- **Fix Applied**: Kept open intentionally as a **pre-launch release task** (`composer.lock` unchanged mid-audit).
- **Remaining Limitation**: Execute `composer update league/commonmark` (`2.10.13 => 2.11.1`), re-run `composer audit` (`0` advisories), and run full PHPUnit before production launch.

### `S01-F06` — `MediaAsset::url()` Indirect Property Reference Crash & Upload Read Error Hardening
- **Severity**: Low
- **Risk**: Calling `MediaAsset::url('thumb')` when `$this->variants` lacks the requested key called `reset($this->variants)` on Eloquent's overloaded attribute accessor, raising `ErrorException: Indirect modification of overloaded property App\Models\MediaAsset::$variants has no effect` (`500`). Separately, `MediaService::storeImage()` called `file_get_contents($realPath)` without `@` suppression, allowing unreadable/locked OS temp handles to throw `ErrorException` (`500`) instead of `ValidationException` (`422`).
- **Verification**: Discovered directly when running `BackupRestoreIntegrationTest` (`MediaAsset.php:40`) and fake spoofed upload error handling (`MediaService.php:29`).
- **Root Cause**: Passing `$this->variants` (overloaded magic `__get` array) directly by reference into `reset()`, and unsuppressed `file_get_contents`.
- **Fix Applied**: Copied `$this->variants` into a local `$variants` variable before `reset($variants)` (`MediaAsset.php:40-41`), and guarded `@file_get_contents($realPath)` (`MediaService.php:29`) so failed reads raise `ValidationException`.
- **Regression Test**: Verified by `BackupRestoreIntegrationTest` (`1/1` passed on MariaDB) and `SecurityAuditRegressionTest` spoofed PNG test (`422` validation rejection).
- **Remaining Limitation**: On Windows, real-time AV quarantine of temp uploads containing malicious strings returns an OS `Invalid argument` handle error during Symfony `finfo::file()` MIME guessing before controller execution.

### `S01-F07` — Orders Operational Status Summary Visibility (`payment_status`)
- **Severity**: Low (Design Note — Unchanged)
- **Risk**: Employees with baseline `orders.view` (even without `payments.view`) can see `order.payment_status` (`unpaid` / `partial` / `paid`) on `orders/admin/index.blade.php` and `orders/admin/show.blade.php`.
- **Verification**: Inspected `orders/admin/index.blade.php` (lines 25–28, 69) and `orders/admin/show.blade.php` (line 24).
- **Root Cause**: Agreed operational order status workflow surfaces high-level fulfillment readiness (`unpaid`/`partial`/`paid`) to order handlers while locking exact paid sums, transfer accounts, payment logs, refunds, and financial reports behind `payments.view`.
- **Fix Applied**: Preserved intentionally without altering business visibility rules.

### `S01-F08` — Production Configuration & Staff Account Recovery Gaps
- **Severity**: Low (Deployment Prerequisite)
- **Notes**:
  1. `.env.example` ships development defaults (`APP_DEBUG=true`, `SESSION_ENCRYPT=false`, unset `SESSION_SECURE_COOKIE`); production must enforce `APP_DEBUG=false`, `APP_ENV=production`, HTTPS, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` (already defaulted in `config/session.php:185,202`), and pre-populated `APP_KEY` + `php artisan config:cache`.
  2. `CustomerRecoveryService` implements 15-minute SHA-256 single-use password reset links issued out-of-band by authorized `customers.issue_recovery` staff (with staff password confirmation). Owner/employee self-service password reset is not implemented; employee passwords are updated by authorized staff (`admin.employees.update` / owner).
