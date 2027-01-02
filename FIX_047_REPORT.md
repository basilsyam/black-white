# FIX-047 Report — تصحيح إدارة التجار وحسابات العملاء وتحسين مكونات الواجهة العامة

## Summary of Changes

### 1. Live Merchant Queue Synchronization (No Full Page Reload)
- **`app/Http/Controllers/Admin/MerchantQueueController.php`**:
  - Extracted centralized `statusCounts(): array` querying actual database counts for `all`, `pending`, `approved`, `rejected`, and `suspended`.
  - Updated `index()` so `X-BW-Partial: 1` requests with `Accept: application/json` return `{ html, counts }`.
  - Updated `decide()`, `suspendEntitlement()`, and `reactivateEntitlement()` JSON responses to return updated `counts` alongside refreshed `html` detail markup.
- **`resources/views/merchants/admin/applications.blade.php`**:
  - Wired `data-f16-pills`, `data-f16-status-pill="{{ $key }}"`, and `data-f16-pill-count` on all status tabs/counters.
- **`resources/js/f16-staff.js`**:
  - Updated `loadList()` to request JSON (`X-BW-Partial: 1`, `Accept: application/json`), parse `{ html, counts }` (with HTML fallback), and call `syncCounts(payload.counts)`.
  - Added `syncCounts()` and `syncActivePill()` to keep status tab counts and active state synchronized on filter changes and mutations.
  - Added click handling for `[data-f16-status-pill]` so switching status tabs updates the list and counts without a full page reload.
  - On mutation success (`approve` / `reject` / `suspend` / `reactivate`), updates `counts`, refreshes `detailPane`, clears `staff_password` and `reason` inputs, and reloads `listPane` matching the active filter.
  - Added `try/catch/finally` error handling and guaranteed button re-enabling.
  - Auto-dismisses non-error toast notifications after 4.5 seconds.

### 2. Unified Status Colors, Action Buttons & Activity Timeline
- **`resources/views/merchants/admin/applications-list.blade.php`** & **`resources/views/merchants/admin/application-detail.blade.php`**:
  - Unified `.f16-status-pill` classes (`is-active` green for approved, `is-pending` amber for pending, `is-rejected` red for rejected, `is-suspended` orange for suspended).
  - Updated action buttons to color-coded variants: `.f16-staff-btn-approve` (green), `.f16-staff-btn-danger` (red), `.f16-staff-btn-warning` (orange).
  - Added `autocomplete="off" data-lpignore="true"` on `reason` inputs to prevent browser username autofill.
  - Upgraded the audit history list to `.f16-timeline`.

### 3. Global Toast Overlay & Minimal Close Button
- **`resources/css/f15-f16.css`**:
  - Converted `.f16-toast` to a fixed viewport overlay (`position: fixed; inset-block-start: 1rem; inset-inline-end: 1rem; z-index: 9999`).
  - Added `.f16-status-pill` Light/Dark mode styles, `.f16-staff-btn-approve`, `.f16-staff-btn-warning`, `.f16-timeline`, and `.bw-close-clean` (`44×44` touch target).
- **`resources/css/admin.css`**:
  - Added fixed viewport overlay styling for `.bw-toast-region`.

### 4. Remember Me Label Update (AR / EN / HE)
- **`lang/ar/f15.php`**: `إبقائي مسجل الدخول`
- **`lang/en/f15.php`**: `Keep me signed in`
- **`lang/he/f15.php`**: `השאר אותי מחובר`

## Tests & Verification
- Added `tests/Feature/Fix047MerchantSyncAndUiTest.php` covering:
  - Partial JSON `{ html, counts }` response from `MerchantQueueController::index`.
  - Live `counts` and updated `html` across approve, reject (`all=2, pending=0, approved=1, rejected=1, suspended=0`), suspend, and reactivate.
  - Updated `f15.login.remember` strings in `ar`, `en`, and `he`.
- Verified with:
  - `php vendor/bin/pint` — `passed`
  - `npm run build` — succeeded (`3.14s`)
  - `php artisan test tests/Feature/Fix047MerchantSyncAndUiTest.php` — `3 passed (48 assertions)`
  - `php artisan test tests/Feature/F17F18MerchantWholesaleTest.php` — `3 passed`
  - `php artisan test tests/Feature/LocalizationAuditTest.php` — `5 passed`
