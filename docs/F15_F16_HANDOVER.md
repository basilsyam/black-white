# F15 + F16 Implementation Handover
## Customer Authentication, Customer Account, and Staff Customer Management

### 1. Summary of Scope Delivered
- **F15 — Retail Customer Authentication & Registration**:
  - Single-identifier login (`email`, canonical E.164 `phone`, or existing staff/merchant `username`) with generic error messages, password reveal toggle, optional `Remember me` (for retail customers only, default unchecked), safe internal intended-URL redirect (rejecting open/cross-origin and cross-guard `/admin` redirects), session regeneration, and CSRF POST logout.
  - Retail customer registration (`/register`) requiring all 5 visible fields (full name, international phone via shared `x-phone-field`, email, password + confirmation with strength meter) plus an initially unchecked Terms & Privacy consent checkbox recording `terms_accepted_at`, `terms_version`, and `privacy_version`. Server enforces `account_type = 'customer'`, leaves `email_verified_at` and `phone_verified_at` truthfully `null`, and blocks duplicate normalized email/phone including concurrent writes.
  - One-time atomic guest cart & wishlist merge (`POST /account/sync-guest-state`) preserving existing retail perfume 2-unit cap and stock checks with explicit warning feedback. Historical guest orders remain guest orders and are never linked by phone/email.
  - Sales-assisted password recovery: customer `/forgot-password` directs to centralized sales WhatsApp (`wa.me/972597850193`) with a safe generic prefilled message (no PII/tokens). Authorized staff with `customers.issue_recovery` verify ownership, re-authenticate with their staff password, and generate a 256-bit one-use link valid for **15 minutes** (stored hashed with SHA-256 only; revokes prior links). `GET /password/reset/{token}` exchanges into a restricted session and redirects to clean `/password/reset` without consuming the token (link-preview safe, `private, no-store`, `no-referrer`, `noindex`). `POST /password/reset` atomically consumes the token, updates the hash, revokes all prior sessions/remember tokens/links, and redirects to login without auto-login.
- **F16 — Retail Customer Account (`/account`)**:
  - Overview with live scoped aggregates (orders, active orders, addresses, favorites), recent orders, and quick profile card.
  - My Orders (`/account/orders`) with server-side pagination (10/page), filter pills (`all`, `current` = not delivered/canceled/no_agreement, `completed` = delivered, `cancelled` = canceled/no_agreement), ownership-enforced F13 order details (`/account/orders/{order}`), and live Reorder (`POST /account/orders/{order}/reorder`) that revalidates availability, live prices, stock, and retail 2-unit perfume cap without creating an order directly.
  - My Data & Addresses (`/account/profile`): editable name, read-only email/phone with genuine verification markers and sales-contact guidance, and full Address CRUD with atomic single-default enforcement (`default_slot` virtual unique constraint) and checkout prefill selector.
  - Favorites (`/account/favorites`): reuses `x-product-card`, 2 columns on mobile and up to 6 on wide desktop, server pagination, and no-reload removal.
  - Authenticated Change Password (`/account/password`) requiring current password, revoking other sessions and outstanding recovery links.
- **F16 — Staff Customer Account Management (`/admin/customers`)**:
  - Single permission-gated admin navigation entry (`customers.view`), strictly scoped to `account_type = 'customer'`.
  - Split permissions in `App\Support\Permissions`: `customers.view`, `customers.edit`, `customers.set_activation`, `customers.issue_recovery`, `customers.view_audit` (all non-view grants depend on `customers.view`).
  - Debounced 300ms no-reload search (name, email, normalized phone) with `AbortController`, status filter (`all`/`active`/`suspended`), detail panel with canonical `tel:`, `wa.me` digits-only, and copy-phone actions, one-time recovery link issuance, permitted profile name edit, suspend/reactivate with reason + staff password reauth (immediately revoking customer sessions/tokens without modifying orders), and permission-gated audit log.

### 2. Database Migration & Rollback
- Migration: [2026_12_25_000001_add_f15_f16_customer_account_tables.php](file:///d:/عطر/database/migrations/2026_12_25_000001_add_f15_f16_customer_account_tables.php)
  - Additive nullable columns on `users`: `phone_canonical` (unique), `phone_verified_at`, `terms_accepted_at`, `terms_version`, `privacy_version`, `suspended_reason`, `suspended_at`, `suspended_by`.
  - Additive nullable FK on `orders`: `customer_user_id` + indexes `orders_customer_submitted_idx`, `orders_customer_status_idx`.
  - New tables: `customer_addresses` (with `default_slot` unique per user), `customer_wishlist_items`, `customer_cart_items`, `customer_password_recovery_tokens`.
  - Reversible `down()` drops the four tables and added columns cleanly.

### 3. Staff Operating Procedure (Password Recovery)
1. Customer contacts sales via WhatsApp requesting password recovery.
2. Staff opens **Admin → Customer Accounts** and locates the customer.
3. Staff verifies ownership via an established trusted channel (e.g., prior trusted WhatsApp thread, call on the registered phone, in-person, or approved admin review). Never issue based on guesswork or an unverified new number.
4. If ownership cannot be reliably verified, select **Unverified / Uncertain** — issuance is blocked and audited for admin escalation.
5. If verified, enter a brief non-sensitive reason and confirm your staff password to generate the 15-minute one-time link.
6. Copy the link once and deliver it only to the verified customer channel. Never store it in notes or forward it.

### 4. Security, Privacy & Caching Gates
- All auth, recovery, customer account, and staff customer routes return `Cache-Control: private, no-store`.
- Recovery routes additionally return `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex, nofollow`.
- Service worker (`public/sw.js`) never intercepts or caches any `/login`, `/register`, `/forgot-password`, `/password/reset`, `/account*`, or `/admin/customers*` path (verified in `tests/pwa-cache.test.cjs`).
- P01 caching rules preserved; no Redis/driver changes, no full-page or price caching.
- Three-language parity (`ar`, `en`, `he`) verified via `LocalizationAuditTest`.

### 5. Deferred / External Items
- Meta WhatsApp API automated delivery and transactional email/SMS verification remain deferred by scope; self-service email/phone changes remain locked with sales-contact guidance until a verified channel is configured.
- Production hosting access-log redaction for `/password/reset/{token}` (or relying on the immediate 302 session exchange) should be confirmed on the production web server before go-live.
- Merchant onboarding/dashboard (F17/F18) and production deployment were intentionally left untouched.
