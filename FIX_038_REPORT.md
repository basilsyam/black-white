# FIX 038 — Offers placement review

## Implementation follow-up

The existing direct price offers have `offers_only` and `home_and_offers` placement. Conditional promotional rules have no per-rule placement field; eligible rules are currently selected for the homepage by `PromotionalOfferStorefrontService::homeOffers`. Their separate detail pages remain linked from presented offer cards and support conditional quantity, bundle and gift behavior. The old listing remains linked in the desktop navigation, mobile navigation and footer.

The offers catalog now shows eligible conditional promotional rules as distinct cards with their conditions, alongside directly discounted products. The existing eligibility service retains audience and schedule checks, with a separate pagination parameter. Removed the duplicate storefront navigation and footer links. The old listing URL redirects to the offers catalog; individual rule detail URLs remain available to show conditions. The offers response is private and varies by cookie.

Added migration `2027_01_02_000005_add_placement_to_promotional_offers.php` and an admin selector for `offers_only` or `home_and_offers`. Existing rows default to `home_and_offers` to preserve their former homepage eligibility. New and edited rules honor the choice after migration. Conditional homepage cards now appear adjacent to the main offers rail and no longer use their former independent home section. Existing direct pricing, promotions engine, coupons and cart calculations were not merged.

The user confirmed the current local store has no data and authorized activation. The targeted migration was run against local XAMPP `black_white` and confirmed as batch 15. No other migrations were run. Individual detail routes remain because conditional cards use them. The unused old listing template and its unused navigation/filter translations were removed after checking references. An isolated MariaDB instance also applied the migration successfully. Authenticated browser interaction and real performance measurements have not been completed.

## Baseline verification

`php vendor/phpunit/phpunit/phpunit --bootstrap <temporary ASCII bootstrap> --no-progress tests/Feature/Fix037OffersAndPricingTest.php tests/Feature/PromotionalOffersStorefrontTest.php`: **5 tests, 123 assertions passed**, on isolated SQLite. This is a baseline and does not verify FIX 038.

The updated storefront/FIX-037/promotional management suites passed **12 tests, 241 assertions** on isolated SQLite after the final navigation assertion. `npm run build` passed, 98 modules; scoped Pint passed; two PWA tests passed; `git diff --check` passed with line-ending notices. The initial verification did not run migrations against the local store; the later activation is documented below.

## Activation follow-up

- `php artisan migrate --path=database/migrations/2027_01_02_000005_add_placement_to_promotional_offers.php --force --no-ansi`: succeeded on local XAMPP; `migrate:status` confirms batch 15.
- Real local HTTP checks for `/catalog/offers?lang=ar`, `en`, and `he` returned 200 and did not contain the removed navigation link. `/promotional-offers` returned 301 to `/catalog/offers`.
- Isolated MariaDB migrations succeeded, including the new migration, but headless Edge disconnected during the browser run. The in-app browser also timed out attaching. Consequently, a visual or authenticated browser pass is not claimed.
- Full PHPUnit: **222 tests, 2641 assertions, one skipped, two failures and one error**. `LocalizationAuditTest` still expected the removed listing URL to return 200; updated it to check the unified catalog. `ClientUpdate03FullWorkflowTest` expected 32 Excel columns but observed 33, and `OrderWorkflowTest` encountered the reserved-stock validation when reducing inventory. These latter two failures need independent investigation; their causes or relationship to this work have not been established. Translation cleanup occurred after this full run began.
- Added the promotional placement field to the existing before/after audit snapshot.
- After updating the localization test and the final audit/translation edits, the offers, FIX-037, promotional management and localization suites passed **17 tests, 380 assertions**. Scoped Pint passed. A separate rerun of the Excel, order and localization suites still reported the Excel column-count failure and the reserved-stock error; these remain unresolved.
- The legacy homepage `promotions` configuration record is retained and no longer drives the storefront. Its entry in homepage administration still needs to be reconciled without losing its previous configuration. Authenticated and mobile browser interaction has not been verified.

## Excel, stock and homepage administration follow-up

- The owner confirmed that a new order does not reserve inventory. The inventory service no longer treats unconfirmed order quantities as reserved. Confirmed quantities are already deducted atomically from stock, and confirmation continues to lock variants and check available stock. Coupon and promotional usage reservations are unchanged.
- The Excel failure was an outdated test fixture: the current workbook has 33 columns, and new product rows must specify product type. The test now checks the two extension columns and supplies product type on new rows. The original 31 column order remains intact; omitted product type is still validated on new rows.
- The homepage manager excludes the obsolete `promotions` system section, while keeping its record, settings and media associations intact. Added a regression that checks both visibility and preservation.
- Focused SQLite: **20 tests, 192 assertions passed**. Full SQLite: **223 tests, 2737 assertions, 1 skipped, exit 0**. The full run started before the final comment and test-method naming cleanup. Scoped Pint passed. `git diff --check` passed with line-ending notices.
- MariaDB 10.4.32 isolated test `test_two_confirmations_deduct_limited_inventory_once`: **1 test, 4 assertions passed**. It exercised competing confirmations using a separate verified temporary data directory.
- Browser check on isolated MariaDB: **passed** in headless Edge. All 12 homepage combinations at widths 390 and 1440, three locales and both themes rendered with no horizontal overflow; the search opened and Escape closed it. The test logged in as a synthetic owner, verified the obsolete section was absent from the admin list, and created a section without reloading. The admin screenshot is `docs/screenshots/cu04/admin-1440-he-dark.png`. Admin mobile and all other controls were not individually tested. The real local browser redirected an unauthenticated visit to sign-in; no real account was used.
