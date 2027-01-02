# FIX 034 — Storefront search and motion

## Changes

- Updated the header search placeholder for Arabic, English and Hebrew, and added a localized suggestions heading that appears only when suggestions are present.
- Styled the search field, button, close control, suggestions and result cards; removed the duplicate focus outline and added dimensioned search skeletons with an accessible loading announcement.
- Added short CSS entrance and press transitions for existing header panels and homepage controls, respecting reduced motion. Existing debounce, cancellation, Escape and outside-click handling were retained.

## Verification

- `npm run build`: passed, 98 modules.
- `node --test tests/pwa-cache.test.cjs`: 2 passed.
- `node --check resources/js/f01-header.js`: passed.
- `php vendor/phpunit/phpunit/phpunit --bootstrap <temporary ASCII bootstrap> --no-progress tests/Feature/MediaBannersSearchTest.php tests/Feature/LocalizationAuditTest.php`: 12 tests, 219 assertions, **1 failure** in the existing product image optimization test, which could not find its generated `card.webp` file at `tests/Feature/MediaBannersSearchTest.php:174`. This failure was not investigated to completion.

## Remaining work and limits

This is a partial implementation of FIX 034. No browser inspection, performance baseline or after measurement, or full test suite was completed for this change. Full-store animation, fade-out and drawer direction handling, progressive loading beyond existing behavior, and no-reload behavior across all listed interactions remain to be checked and implemented where necessary. No LCP, CLS, INP or performance improvement is claimed. Backend commercial behavior was not changed in this pass.

## Follow-up: shared storefront transitions

- Added `resources/css/store-motion.css` and imported it in `resources/css/app.css`. Storefront buttons, links, fields, product cards and dialogs now share 180 ms transitions; drawers enter from the correct side in RTL and LTR, and reduced-motion preferences disable the added effects. Existing navigation and data logic are unchanged.
- `npm run build`: passed (98 modules). Search, image and localization tests: **12 passed, 231 assertions**, including the previously failing image test. The earlier missing-file failure did not recur; its cause was not established. PWA: **2 passed**. `git diff --check`: passed with line-ending notices.
- An isolated browser run rendered populated homepage sections at widths 390 and 1440, in AR/EN/HE and both theme states, without horizontal overflow. It opened search and closed it with Escape in Hebrew. The browser disconnected on later navigation to admin, so the script exited with failure; no all-pages or full interaction verification is claimed. Motion, keyboard behavior and theme transitions were not independently inspected on every page.
- Fade-out, broader partial navigation, loading changes, all-pages visual testing and before/after performance measurements from the original FIX 034 prompt remain outstanding. No performance improvement is claimed.
