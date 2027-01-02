# FIX-046 Report — Wholesale Settings No-Reload Fix

## 1. Root Cause
`WholesaleSettingsController::update` already supported JSON responses when `$request->expectsJson()` was true, but `resources/views/merchants/admin/wholesale-settings.blade.php` submitted as a standard HTML form without `data-no-pending` or an AJAX handler, causing a full page reload on every save.

## 2. Solution Implemented (DRY)
- Reused the shared `bwAsync` lifecycle helper (`resources/js/bw-async.js`) in [admin.js](file:///d:/عطر/resources/js/admin.js) for `[data-wholesale-settings-form]`:
  - Shows loading state inside the submit button and prevents duplicate requests.
  - Sends the PATCH request asynchronously and updates `version`, `is_enabled`, `min_order_ils`, and `retail_perfume_limit` in place without reloading.
  - Clears `staff_password` on success and displays the localized success alert (`[data-ws-feedback]`).
  - Preserves all inputs on error, displays field-level validation messages (`[data-ws-error]`), focuses the first invalid field, and always restores button state in `finally`.
- Updated [wholesale-settings.blade.php](file:///d:/عطر/resources/views/merchants/admin/wholesale-settings.blade.php) with `data-wholesale-settings-form`, `data-no-pending`, feedback alert container, and inline error slots without changing the approved design.

## 3. Verification
- `php vendor/bin/pint`: **passed**.
- `npm run build`: **passed**.
- `php artisan test`: `Fix046WholesaleSettingsAjaxTest`, `LocalizationAuditTest`.
