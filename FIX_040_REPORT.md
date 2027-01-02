# FIX-040 Report — Loyalty Points System

## 1. Summary
Implemented the full Loyalty Points system for **Black & White** across Database, Services, Order/Financial/Refund/Edit hooks, Storefront (`My Account -> My Points`), Admin Management (`Loyalty Points` + Customer/Merchant detail cards), Permissions, Localization (`ar`/`en`/`he`), and Excel Export.

## 2. Database & Models
- Migration: `database/migrations/2027_01_02_000005_create_loyalty_points_tables.php`
  - `loyalty_settings`: `enabled` (default `false`), `activated_at`, `show_retail` (default `true`), `show_wholesale` (default `false`), `points_per_ils` (default `1`), `updated_by`.
  - `loyalty_accounts`: per-user balance (`balance_points` unsigned), `total_earned_points`, `total_used_points`, `total_reversed_points`, `pending_settlement_points` (never negative), `audience` (`retail` / `wholesale`), `version`.
  - `loyalty_point_movements`: immutable ledger with `idempotency_key` (unique), `movement_type`, `points_delta`, `balance_before`, `balance_after`, `settlement_delta`, `eligible_amount_agorot`, `order_id`, `reason`, `reference`, `actor_id`, `actor_type`.
  - `loyalty_period_logs`: audit trail of system enable/disable and visibility changes.
- Models: `LoyaltySetting`, `LoyaltyAccount`, `LoyaltyPointMovement`, `LoyaltyPeriodLog`, plus `loyaltyAccount()` / `loyaltyMovements()` relations on `User` and `Order`.

## 3. Core Business Logic (`App\Services\LoyaltyPointsService`)
- **Calculation**: `FLOOR` of eligible merchandise total after all discounts, offers, and coupons, excluding delivery fees (`1 ILS = 1 point`, integer only, never negative).
- **Eligibility**: Registered retail customers and approved wholesale merchants only; guest orders never earn points.
- **Activation Cutoff**: Disabled by default; only orders created on or after `activated_at` qualify (no retroactive awarding for historical orders).
- **Dual-Condition & Idempotency**: Points are awarded only when **both** order confirmation (`confirmed`/`delivered`) AND full payment (`payment_status = paid`) are satisfied, regardless of order. Protected by `DB::transaction`, `lockForUpdate()`, and unique `idempotency_key`.
- **Hooks**:
  - `FinancialService::syncOrderFinancials`
  - `OrderWorkflowService::confirm`, `transitionStatus`, `cancel` (`reconfirm` via `syncOrderFinancials`)
  - `RefundService::completeRefund` (full and proportional partial refund reversals without double-deducting on subsequent cancellation)
  - `OrderEditorService::executeEdit` (delta adjustments)
- **Settlement Recoupment**: If a reversal exceeds available balance, the balance floors at `0` and the shortfall is tracked in `pending_settlement_points`, then automatically recouped from future earned points.

## 4. Storefront, Admin UI, Permissions & Localization
- **Storefront**: Added `/account/points` (`CustomerAccountController::points`), sidebar tab in `f16-account-shell.blade.php`, overview stat card, and `resources/views/accounts/customer/points.blade.php`. Visibility is enforced independently per audience (`show_retail` / `show_wholesale`); hidden audiences receive `403` and no balance exposure.
- **Admin**: Added `App\Http\Controllers\Admin\LoyaltyController` (`/admin/loyalty`, `/admin/loyalty/users/{user}/adjust`, `/admin/loyalty/settings`, `/admin/loyalty/export`), sidebar link in `admin-nav.blade.php`, shared `account-card.blade.php` in Customer & Merchant detail views, and AJAX modal/filters/pagination without full page reload.
- **Excel Export**: Uses `App\Services\XlsxExporter` with formula injection sanitization (`Balances` and `Movements` sheets) without touching product Excel templates.
- **Permissions**: Registered `loyalty.*` keys (`view_retail`, `view_wholesale`, `add_points`, `deduct_points`, `view_ledger`, `view_reports`, `export_reports`, `manage_settings`, `manage_visibility`) in `App\Support\Permissions`.
- **Localization**: Added `lang/{ar,en,he}/loyalty.php` and `loyalty` keys in `lang/{ar,en,he}/permissions.php`.

## 5. Verification Results
- `php artisan migrate --no-interaction`: `2027_01_02_000005_create_loyalty_points_tables` applied cleanly.
- `php artisan test tests/Feature/Fix040LoyaltyPointsTest.php tests/Feature/LocalizationAuditTest.php`: **12 passed (173 assertions)** (7 Loyalty acceptance tests + 5 Localization audit tests).
- `php vendor/bin/pint` on modified loyalty files & `npm run build`: executed and verified.
