# Black & White — S01 Authorization Matrix

This matrix documents verified server-side authorization enforcement, policy boundaries, guard isolation, and rate limiting across customer, merchant, employee, and owner roles.

## 1. Account Types & Guard / Session Rules

| Account Type | Guard / Auth | Self-Registration | Remember-Me Allowed | Wholesale Prices | Admin Access |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Guest | None | Yes (`/register`, `/merchant/register`) | No | No | Denied (redirects to `/login`) |
| `customer` | `web` session (`auth`) | Yes (`/register`, active by default) | Yes (`VerifyAccountSession` refreshes `account_session_version`) | Only if `merchant_status === 'approved'` and `active === true` | Denied (`403` / redirects on intended) |
| `merchant` (legacy/pending/rejected) | `web` session (`auth`) | Yes (`/merchant/register`, starts pending) | Denied by `VerifyAccountSession` (`$guard->viaRemember() && account_type !== 'customer'`) | Only if `merchant_status === 'approved'` and `active === true` | Denied |
| `employee` | `web` session (`auth`) | No (created by authorized `employees.create` staff/owner) | Denied by `VerifyAccountSession` | Determined by `PricingAudience` (never retail checkout manipulation) | Gated per `Permissions::allows()` + `AccountPolicy` |
| `owner` | `web` session (`auth`) | Protected seeded/singleton owner slot (`owner_slot = 1`) | Denied by `VerifyAccountSession` | N/A (staff role) | Full access across all `Permissions::keys()` when `active === true` |

**Session & Deactivation Enforcement** (`app/Http/Middleware/VerifyAccountSession.php`):
- Every authenticated web request checks `!$user->active`, disallowed remember-me (`$guard->viaRemember() && $user->account_type !== 'customer'`), and `account_session_version !== $user->session_version`.
- Mismatch invalidates the session, rotates the CSRF token, logs out the current device, and preserves only the UI `locale`.

---

## 2. Permission Registry & Dependencies (`app/Support/Permissions.php`)

- **Default Included Grant (`Permissions::INCLUDED`)**: Every active `employee` automatically receives `orders.view` without needing an explicit grant (`$key === self::INCLUDED`).
- **Protected Group (`Permissions::protected()`)**: All `backups.*` permissions are marked protected.
- **Explicit Dependency Rules (`Permissions::dependency()`)**:
  - `employees.*` (except `employees.view`) require `employees.view`
  - `merchants.*` (except `merchants.view`) require `merchants.view`
  - `customers.*` (except `customers.view`) require `customers.view`
  - `payments.*` (except `payments.view`) require `payments.view`
  - `stock.*` (except `stock.view`) require `stock.view`
  - `backups.*` (except `backups.view`) require `backups.view`
  - `reports.export_excel` requires `reports.view`

---

## 3. Policy & Controller Enforcement Boundaries

| Domain | Action / Route Surface | Required Gate / Policy | Verified Additional Constraints |
| :--- | :--- | :--- | :--- |
| Storefront Public & Checkout | `/`, `/catalog/*`, `/search/*`, `/cart/*`, `/checkout`, `/coupons/validate`, `/orders/track` | Public (`guest` + `auth`), throttled per route | Signed URL required on `/orders/{order}/success` (`signed`); `/account/orders/{order}` checks customer ownership |
| Customer Account (`/account/*`) | `overview`, `orders`, `profile`, `addresses`, `favorites`, `wishlist`, `sync-guest-state`, `password` | `auth` + `VerifyAccountSession` + `customer` ownership checks | Password recovery token is 15-min single-use SHA-256 hash (`CustomerRecoveryService`); password update throttled `6/min` |
| Merchant Onboarding | `POST /merchant/apply`, `POST /merchant/profile-change` | `auth` (`throttle:merchant-application` `5/min`) | Applicant cannot self-approve wholesale status (`merchant_status` unchanged by submission) |
| Staff / Owner Accounts (`admin.employees.*`, `admin.audit.*`) | List, view, create, edit, activate/deactivate, update permission grants | `employees.view`, `employees.create`, `employees.edit`, `employees.set_activation`, `employees.manage_permissions` + `AccountPolicy::manageEmployee` | `AccountPolicy::manageEmployee` denies targeting non-employees (including `owner`), denies self-editing (`!$actor->is($target)`), and blocks privilege escalation beyond actor grants (`array_diff($target->permissions ?? [], $actor->permissions ?? []) === []`) |
| Merchants (`admin.merchants.*`, `admin.merchant-applications.*`, `admin.wholesale-settings.*`) | Queue review, approve/reject, suspend/reactivate entitlement, profile changes | `merchants.view`, `merchants.decide`, `merchants.set_activation` + `AccountPolicy::manageMerchant` | `AccountPolicy::manageMerchant` restricts `merchants.decide` and `merchants.set_activation` strictly to active `owner` accounts (`$actor->active && $actor->account_type === 'owner'`) |
| Customers & Staff Recovery (`admin.customers.*`) | View, edit, activate/deactivate, issue recovery token | `customers.view`, `customers.edit`, `customers.set_activation`, `customers.issue_recovery` + `AccountPolicy::manageCustomer` | `admin.customers.recovery` enforces `throttle:staff-recovery-issue` (`10/min`) and requires staff current-password re-authentication (`confirm_password`) |
| Catalog, Media & Promotions (`admin.products.*`, `images.*`, `brands.*`, `categories.*`, `offers.*`, `coupons.*`, `banners.*`, `home-picks.*`, `price-filters.*`, `suggestions.*`, `storefront-links.*`) | CRUD, publish, archive/restore, image uploads, banners, coupons, offers | `catalog.*`, `promotions.*`, `settings.*` | File uploads validated by `FormRequest` `mimetypes` + `MediaService` `finfo` magic-byte inspection, pixel dimensions, size limits, and GD re-encoding |
| Orders & Workflow (`admin.orders.*`, `admin.order-statuses.*`, `admin.return_inquiries.*`) | List, create manual, edit customer/lines, confirm, transition, cancel, reconfirm, financial review | `orders.view` (baseline), `orders.create_manual`, `orders.edit_customer`, `orders.edit_lines`, `orders.confirm`, `orders.change_tracking`, `orders.cancel`, `orders.reverse_status`, `orders.override_price`, `orders.manage_tracking_labels`, `orders.export_shipping`, `stock.review_returns` | `orders/admin/show.blade.php` gates `paid_amount_agorot` and `financial_review_reason` behind `@can('payments.view')`. `shipping.export` requires `orders.export_shipping` and emits customer shipping fields without payment/financial totals |
| Payments & Refunds (`admin.orders.payments.*`, `admin.payments.*`, `admin.orders.refund_reviews.*`, `admin.refund_reviews.*`, `admin.refunds.*`, `admin.transfer-accounts.*`) | Record/edit/void payments; request/decide/complete/correct refunds; manage transfer accounts | `payments.view`, `payments.record`, `payments.edit`, `payments.void`, `payments.manage_accounts`, `refunds.request`, `refunds.decide`, `refunds.execute` | Database transactions + `SELECT ... FOR UPDATE` row locking prevent concurrent duplicate refunds, over-refunding above valid net payments, and negative balances |
| Reports & Exports (`admin.dashboard`, `admin.reports.*`) | Operational, sales, inventory, financial, promotions, employee reports; XLSX exports | `reports.view`, `reports.export_excel`, plus `payments.view` strictly enforced on `reports.financial`, `reports.orders.export`, and `reports.financial.export` | `XlsxExporter` neutralizes spreadsheet formula prefixes (`=`, `+`, `-`, `@`); export downloads send `Cache-Control: private, no-store` |
| Notifications & Outbound Messages (`admin.notifications.*`, `admin.outbound-messages.*`) | Inbox poll, mark read, preferences, WhatsApp outbox review/retry/historical approval | `notifications.read_own`, `notifications.manage_settings`, order/outbound permissions | Cross-employee notification `markRead` forbidden (`403`) unless `$notification->recipient_id === $user->id`. Historical messages (`requires_review = true`) require explicit approval and never auto-send when provider is disabled |
| Backups & Restore (`admin.backups.*`) | Index, create, verify, download, delete, restore | `backups.view`, `backups.create`, `backups.download`, `backups.restore` | ZIP files stored outside `public/` (`storage/app/private/backups`) excluding `.env`; `BackupController::restore()` fails closed (`503`) outside `testing` environment; `RestoreService::parseMediaEntry()` blocks `..`, `\`, leading `/`, and unknown disks |

---

## 4. Configured Rate Limiters (`app/Providers/AppServiceProvider.php`)

| Limiter Name | Route(s) | Limit |
| :--- | :--- | :--- |
| `account-login` | `POST /login` | `20/min` per IP AND `5/min` per `sha256(username) + IP` |
| `customer-registration` | `POST /register` | `5/min` per IP |
| `merchant-registration` | `POST /merchant/register` | `5/min` per IP |
| `customer-recovery-reset` | `GET /password/reset/{token}`, `POST /password/reset` | `10/min` per IP |
| `staff-recovery-issue` | `POST /admin/customers/{customer}/recovery` | `10/min` per authenticated user (fallback IP) |
| `customer-password-change` | `PATCH /account/password` | `6/min` per authenticated user (fallback IP) |
| `merchant-application` | `POST /merchant/apply`, `POST /merchant/profile-change` | `5/min` per authenticated user (fallback IP) |
| `order-tracking` | `POST /orders/track` | `6/min` per IP AND `3/min` per `sha256(reference|phone)` |
| `public-search` | `GET /search/suggestions`, `GET /search/autocomplete` | `60/min` per IP |
| `public-coupon` | `POST /coupons/validate` | `30/min` per IP |
| `public-cart` | `POST /cart/quote` | `60/min` per IP |
| `checkout-submit` | `POST /checkout` | `10/min` per IP |
