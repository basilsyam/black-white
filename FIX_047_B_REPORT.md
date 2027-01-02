# FIX-047-B Report — Final Merchant Management & Global UI Polish

## Summary of Fixes

### 1. Unified Merchant Action Confirmation Modal & Zero Inline Passwords
- **`resources/views/merchants/admin/application-detail.blade.php`**:
  - Removed all inline `<form>` and `<input type="password">` elements from the detail pane.
  - Pending, Approved, and Suspended states now render color-coded action buttons (`f16-staff-btn-approve`, `f16-staff-btn-danger`, `f16-staff-btn-warning`) opening the single shared modal via `data-f16-open-action-modal`.
- **`resources/views/merchants/admin/applications.blade.php`**:
  - Unified the modal into `<dialog class="f16-confirm-dialog f16-reject-dialog" data-f16-action-modal>` handling **Approve**, **Reject**, **Suspend**, and **Reactivate** through one DRY component.
  - Reason textarea is shown and required for Reject, Suspend, and Reactivate (hidden for Approve).
  - Staff password lives inside the modal only, hidden by default, enhanced by the single global `password-toggle.js` eye icon.
  - Unified `.bw-close-clean` X close button.
- **`resources/js/f16-staff.js`**:
  - Full lifecycle for `[data-f16-action-modal]`: dynamic title/labels/button class, client-side trimmed reason validation, inline modal errors, double-submit prevention, clearing sensitive fields on close/success, live `counts` / `detailPane` / `listPane` sync without reload.

### 2. Auto-Scroll to Detail Panel on «عرض»
- **`resources/js/f16-staff.js`** & **`resources/css/f15-f16.css`**:
  - Highlights the selected row (`.is-selected`, `aria-selected="true"`).
  - Displays loading state (`aria-busy="true"`).
  - Smooth-scrolls to the detail panel **only after** successful load (never on failure), skips unnecessary scroll when already visible on wide screens, respects `prefers-reduced-motion`, and offsets for the sticky admin header via `scroll-margin-block-start`.

### 3. Global Toast Improvements
- **`resources/js/ui-alerts.js`**:
  - Deduplicates identical active toast messages.
  - Adds unified `.bw-close-clean` X dismiss button.
  - Auto-dismisses non-error toasts after `4.5s` and error toasts after `8s`.
- **`resources/css/admin.css`**:
  - Positions `.bw-toast-region` cleanly below the sticky admin header (`calc(var(--admin-header-height, 4rem) + .75rem)`) with clean flex layout and shadow.

### 4. Footer & Back-to-Top Polish (Light & Dark Mode)
- **`resources/css/f01.css`**:
  - Sets `html` background to `#fff` (light) and `#000` (dark) to eliminate the white strip below the footer in Dark Mode.
  - Uses sticky-footer flex column layout (`min-block-size: 100vh`) with `> main { flex: 1 0 auto; }` so short pages keep the footer anchored at the bottom without stretching it.
- **`resources/css/storefront-ui.css`**:
  - Compacted `.store-footer` padding and nav link gaps, using `margin-block-start: auto`.
- **`resources/views/components/storefront-footer.blade.php`**:
  - Hides the "Join as merchant" link for already-approved merchants (`@unless (auth()->user()?->isApprovedMerchant())`).
- **`resources/css/app.css`**:
  - Polished `.bw-back-to-top` (`44×44`, `z-index: 45`, explicit arrow stroke, hover/focus contrast in Light & Dark mode, safe footer spacing).

### 5. Localization (AR / EN / HE)
- Added unified modal keys to `lang/ar/f17.php`, `lang/en/f17.php`, and `lang/he/f17.php`.

## Tests & Verification
- Verification results:
  - `php vendor/bin/pint` — `passed`
  - `npm run build` — succeeded (`1.51s`)
  - `php artisan test tests/Feature/Fix047MerchantSyncAndUiTest.php` — `4 passed (82 assertions)`
  - `php artisan test tests/Feature/F17F18MerchantWholesaleTest.php` — `3 passed`
  - `php artisan test tests/Feature/LocalizationAuditTest.php` — `5 passed`
  - `php artisan test tests/Feature/Fix048BrandingAndUiFoundationTest.php` — `2 passed`
