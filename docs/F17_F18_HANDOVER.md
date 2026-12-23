# F17 + F18 Implementation Handover
## Merchant Applications & Approved Wholesale Experience

### 1. Owner-Approved Architecture & Scope
- **Single Account**: Retail customers apply to become approved merchants using their **same account (`users.id`)** without creating duplicate accounts or a separate store. Existing legacy `merchant` accounts remain supported.
- **Entry Points**: `"Join as merchant"` (`انضم كتاجر`) added to the account menu, F16 account sidebar/overview, and storefront footer (`route('merchant.apply')`). No new homepage section added.
- **Admin-Only Decisions**: Only the Admin (`account_type === 'owner'`) may approve, reject, suspend merchant entitlement, reactivate merchant entitlement, review business profile changes, or edit wholesale settings. Sales staff with `merchants.view` can view, search, and contact applicants via canonical `tel:` / `wa.me` / copy-phone actions only.
- **Uniform Wholesale Pricing & Missing-Price Guard**: Reuses `PricingService` and `product_variants.wholesale_price_agorot` (now nullable). When a variant has no wholesale price (`null` or `<= 0`), it remains visible when allowed with `"غير متاح للبيع بالجملة"`, purchase is disabled (`purchasable = false`), and direct cart/checkout API attempts are rejected (`availability_reason = 'wholesale_unavailable'`) with **zero retail fallback**.
- **Wholesale Minimum Monetary Order**: Admin-configurable monetary threshold in `wholesale_settings` (defaults to `disabled / 0 ILS` — no hardcoded 1000 ₪). Basis: **eligible net merchandise subtotal after wholesale offers and merchandise coupons, excluding delivery fees** (`merchandise_subtotal_agorot - merchandise_discount_agorot`). Enforced in `OrderService::quote()` (with progress bar metadata & fingerprint binding) and re-verified inside `OrderService::create()` / `persistOrder()`.
- **Quantity Cap Exemption**: Approved merchants are exempt from the retail 2-unit-per-perfume-variant cap (subject to real stock). Pending, rejected, and suspended accounts remain strictly retail with the 2-unit cap.
- **Merchant Entitlement Suspension**: Withdraws ONLY `merchant_status = 'suspended'`, keeping `users.active = true` so the customer's retail account, past orders, and financial snapshots remain intact while immediately returning to retail pricing and caps. Whole-account security suspension (`active = false`) remains independent.

### 2. Database Migration & Rollback
- Migration: [2026_12_26_000001_add_f17_f18_merchant_and_wholesale_tables.php](file:///d:/عطر/database/migrations/2026_12_26_000001_add_f17_f18_merchant_and_wholesale_tables.php)
  - Alters `product_variants.wholesale_price_agorot` to nullable.
  - Creates `merchant_applications` (with virtual `active_pending_slot` unique per user enforcing at most one pending application concurrently).
  - Creates `merchant_profile_changes` (with virtual `pending_slot` unique per user for admin-reviewed business profile updates).
  - Creates `wholesale_settings` (seeded with `is_enabled = false`, `min_order_agorot = 0`, `currency = 'ILS'`, `version = 1`).
  - `down()` cleanly drops the three new tables.

### 3. Routes & Access Matrix
- Storefront / Account:
  - `GET /merchant/apply` (`merchant.apply`) — guests redirect to login with `intended=/merchant/apply`; authenticated customers/merchants see form, pending state, rejected+reason+reapply, approved profile+change request, or suspended notice.
  - `POST /merchant/apply` (`merchant.apply.store`, `auth`, `throttle:merchant-application`).
  - `POST /merchant/profile-change` (`merchant.profile_change.store`, `auth`, `throttle:merchant-application`).
- Admin / Sales:
  - `GET /admin/merchant-applications` (`admin.merchant-applications.index`, `merchants.view`).
  - `GET /admin/merchant-applications/{application}` (`admin.merchant-applications.show`, `merchants.view`).
  - `POST /admin/merchant-applications/{application}/decision` (`admin.merchant-applications.decide`, **owner-only** + password reauth + optimistic version).
  - `POST /admin/merchants/{merchant}/suspend-entitlement` & `reactivate-entitlement` (**owner-only** + reason + password reauth).
  - `POST /admin/merchant-profile-changes/{change}/review` (**owner-only** + password reauth).
  - `GET /admin/wholesale-settings` & `PATCH /admin/wholesale-settings` (**owner-only** + password reauth + optimistic version).

### 4. Privacy, Caching & Localization
- All merchant application, account, cart/quote, checkout, and admin routes return `Cache-Control: private, no-store` and are excluded from `public/sw.js` (verified in `tests/pwa-cache.test.cjs`).
- Retail guests/customers never receive `wholesale_price_agorot` or merchant-only offers in HTML, JSON, or SEO payloads.
- Full 3-locale parity (`ar`, `en`, `he`) in `lang/{ar,en,he}/f17.php` and `lang/{ar,en,he}/f18.php`, verified by `LocalizationAuditTest`.

### 5. Deferred / External Items
- No Meta WhatsApp API automated notifications, external email/SMS, payment gateways, or deployment were added in this phase.
- Apply `php artisan migrate` on local/production MariaDB after taking a verified backup.
