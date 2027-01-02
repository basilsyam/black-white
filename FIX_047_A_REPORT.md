# FIX-047-A Report — Merchant Rejection & Resubmission

## Root Cause
When rejecting a merchant application from the detail pane, the `<input type="text" name="reason">` sat immediately above `<input type="password" name="staff_password">` inside the same `<form>`. Browser password managers autofilled the admin's username (`admin`) into the `reason` field, causing the customer to see `سبب الرفض: admin`.

## Changes Implemented

### 1. Admin Rejection Confirmation Modal
- **`resources/views/merchants/admin/application-detail.blade.php`**:
  - Separated Approve and Reject actions: Approve keeps a focused form with staff password only; Reject is now a button (`data-f16-open-reject-modal`) opening the shared confirmation modal.
  - Added `autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other"` on all remaining reason inputs (suspend/reactivate).
- **`resources/views/merchants/admin/applications.blade.php`**:
  - Added `<dialog class="f16-confirm-dialog f16-reject-dialog" data-f16-reject-modal>` displaying business name, application reference, multi-line `<textarea name="reason">` with customer visibility note, hidden-by-default staff password (enhanced by the global `password-toggle.js` eye button without duplication), red Confirm Rejection button, Cancel button, and unified `.bw-close-clean` X button.
  - Hardened `pendingChanges` reason input against browser autofill.
- **`resources/js/f16-staff.js`** & **`resources/css/f15-f16.css`**:
  - Wired open/close/cancel/submit handlers for the rejection modal.
  - Validates non-empty trimmed reason client-side and server-side, displays errors inline inside the modal, prevents double submission, clears `reason` and `staff_password` on close/success, and updates `counts`, `detailPane`, `listPane`, and global toast without full page reload.
  - Added responsive Light/Dark styling for `.f16-reject-dialog`.

### 2. Customer Rejected Card & Collapsible Resubmission Form
- **`resources/views/merchants/apply.blade.php`**:
  - Displays a clean `.f16-status-card` with red `.f16-status-pill.is-rejected`, reference number, decision date (`Asia/Hebron`), actual rejection reason, **Edit details and reapply** button (`data-f17-toggle-reapply`), and **Continue shopping** button.
  - Hides the resubmission form (`#f17-reapply-section`) initially until the customer clicks **Edit details and reapply** (kept visible if server validation errors exist).
  - Pre-fills the applicant's previous business fields with `autocomplete="off"` to prevent cross-account autofill.
- **`resources/js/f15-f16.js`**:
  - Handles `[data-f17-toggle-reapply]` to reveal `#f17-reapply-section` and focus the first input smoothly.

### 3. Localization (AR / EN / HE)
- Updated `lang/ar/f17.php`, `lang/en/f17.php`, and `lang/he/f17.php` with:
  - `rejected_card.decision_date`, `rejected_card.edit_and_reapply`
  - `admin.reject_modal_title`, `admin.reject_reason_label`, `admin.reject_reason_note`, `admin.confirm_reject_btn`

## Tests & Verification
- Expanded `tests/Feature/Fix047MerchantSyncAndUiTest.php` with `test_fix047a_rejection_validation_modal_customer_card_and_resubmission_history` covering every acceptance criterion.
- Verification results:
  - `php vendor/bin/pint` — `passed`
  - `npm run build` — succeeded (`1.16s`)
  - `php artisan test tests/Feature/Fix047MerchantSyncAndUiTest.php` — `4 passed (79 assertions)`
  - `php artisan test tests/Feature/F17F18MerchantWholesaleTest.php` — `3 passed`
  - `php artisan test tests/Feature/LocalizationAuditTest.php` — `5 passed`
