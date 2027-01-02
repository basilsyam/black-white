# FIX-042 Report — Global AJAX Lifecycle, UI State Synchronization & Offers Corrections

## 1. Root Causes Identified
1. **Stuck Loading Buttons (`admin.js` & `offer-admin.js`)**:
   - `resources/js/admin.js` attached a global `submit` listener that added `disabled`, `.is-pending`, and `aria-busy="true"` to submit buttons on any POST form not explicitly exempted, without clearing them on `preventDefault()`, `invalid`, `pageshow` (bfcache), or AJAX completion.
   - `resources/js/offer-admin.js` `[data-offer-command]` did not restore button loading state in a `finally` block and had no confirmation dialog before stopping an offer.
2. **Stale Offer Show Page After Stop/Resume (`show.blade.php`, `OfferController::show`)**:
   - `offer:changed` was dispatched after `stop`/`resume`, but `show.blade.php` had no listener or partial refresh endpoint (`X-Offer-Show: 1`), so the status badge stayed "Active", the Stop button remained visible & spinning, and allocations did not refresh.
3. **Storefront Pluralization (`results.blade.php`)**:
   - Rendered `$products->total() . ' ' . __('catalog.all_products')` (producing `1 المنتجات` in Arabic) instead of proper `trans_choice` pluralization.

## 2. Shared AJAX Lifecycle Layer (`resources/js/bw-async.js`)
- Created `resources/js/bw-async.js` (imported in both `admin.js` and `app.js` and exposed as `window.bwAsync`) providing:
  - `request(url, options)` with `AbortController`, configurable `timeoutMs`, duplicate-request lock (`WeakSet`), safe JSON/HTML parsing, and guaranteed `try/catch/finally` cleanup via `setButtonLoading(button, false)`.
  - `extractErrorMessage(error, fallback)` for `403`, `419`, `422`, `500`, network errors, and timeouts.
- Updated `admin.js` to exempt AJAX-managed forms and clear `.is-pending` on `invalid` and `pageshow`.

## 3. Offers & Storefront Fixes
- **Stop/Resume & Live Sync**:
  - Added `X-Offer-Show: 1` partial refresh in [OfferController.php](file:///d:/عطر/app/Http/Controllers/Admin/OfferController.php) and [show-content.blade.php](file:///d:/عطر/resources/views/catalog/admin/offers/partials/show-content.blade.php), plus server-side pagination (`historical_page`) for historical allocations (closed by default).
  - Added confirmation before stopping an offer (`data-confirm`), returned `stopped_success`/`resumed_success` JSON messages, and wired `offer:changed` to refresh `show` and `index` without Full Page Reload.
- **Edit Target Restoration & Preview**:
  - Preserved initial selected targets snapshot in [offer-admin.js](file:///d:/عطر/resources/js/offer-admin.js) so `Reset Changes` restores saved selections accurately, and marked excluded direct discounts clearly in the preview table.
  - Added dynamic method-specific labels (`Discount percentage` vs `Fixed promotional price`) in [audiences.blade.php](file:///d:/عطر/resources/views/catalog/admin/offers/audiences.blade.php).
- **Storefront Pluralization**:
  - Replaced raw concatenation in [results.blade.php](file:///d:/عطر/resources/views/catalog/storefront/results.blade.php) with `trans_choice('f07.products_count', ...)` across `ar`, `en`, and `he`.

## 4. Verification
- `php vendor/bin/pint` on modified PHP files
- `npm run build`
- `php artisan test`: `Fix042AjaxAndOffersTest`, `Fix041OffersRegressionTest`, `Fix037OffersAndPricingTest`, `ClientUpdate01OffersTest`, `PricingOffersTest`, `PromotionalOffersStorefrontTest`, `Fix040LoyaltyPointsTest`, `LocalizationAuditTest`.
