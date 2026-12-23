# F11–F14 implementation handover

## Scope implemented

- F11 product page: localized detail and gallery, staff-controlled original badge and additional information, variant price/availability, cart/wishlist/share/inquiry controls, mobile purchase bar, and related products with a 12-item initial page and incremental load. Retail perfume orders are limited to two units per distinct size/variant by the server quote and order path; approved wholesale accounts are exempt. Gift boxes keep their independent quantity rules.
- F12 checkout: one-page contact, delivery and payment form with a server-generated itemized summary. Cash on delivery and Bank of Palestine transfer upon delivery are selectable. A submitted order starts `unpaid`; payment remains under staff control. Existing quote fingerprint, coupon, stock and idempotency rules continue to apply.
- F13 order lookup: random public reference, reference plus normalized phone verification, 15-minute session, throttled lookup, private/no-store responses, scoped wholesale access, status polling, print view and WhatsApp cancellation guidance. Tracking does not reveal customer phone/address or financial payment records.
- F14 localized About, Returns, Privacy, Terms and Contact pages, footer links, and permission-gated storefront social/contact settings. Social URLs are limited to their expected HTTPS hosts. Policy copy is a draft requiring owner/legal approval before public release.
- International phone input: local 245-region dial-code list with Palestine/Israel first, browser search, server normalization/validation to E.164, and shared entry in checkout, account registration/profile, merchant registration, tracking and manual staff orders. International phone acceptance does not alter delivery regions.

## Data and integration points

Composer adds `giggsey/libphonenumber-for-php-lite` 9.0. Four additive migrations: `2026_12_23_000001` adds `orders.public_reference` and `payment_method` with backfill; `000002` adds `storefront_links`; `000003` adds `products.is_original`; `000004` adds localized product additional information. Existing customer phone values remain in place; new normalized submissions use E.164. The configured WhatsApp provider remains unchanged. Admin social settings use the existing `settings.manage_links` gate.

The primary changed areas are `app/Support/PhoneNumber.php`, `app/Rules/InternationalPhone.php`, order/checkout/catalog services and controllers, the four migrations, `resources/views/catalog/storefront/show.blade.php`, `resources/views/checkout/*`, `resources/views/orders/{track,print}.blade.php`, `resources/views/info/*`, the shared phone field, F11–F14 JavaScript/CSS, `lang/{ar,en,he}/*`, `routes/web.php`, and the three new feature/unit tests. See `git status --short` for the complete working-tree list.

## Verification and remaining release work

`C:\xampp\php\php.exe artisan test` passed **96 tests / 953 assertions** on isolated SQLite. `C:\xampp\php\php.exe vendor/bin/pint --test` passed. `npm run build` passed (Vite 7.3.8, 88 modules). The first full test run had **95 passed, 1 failed** (949 assertions): the failing test incorrectly expected a `?lang=` query to change locale on a non-catalog page. The test was corrected to set the locale in the session, matching the existing locale contract.

A local manual backup completed with verified archive UUID `3f3982c9-cf42-4adc-858a-7d8cdad7248a`. `C:\xampp\php\php.exe artisan migrate --force --no-interaction` then applied all four migrations successfully to configured local MariaDB; `migrate:status` shows each in batch 7. `artisan about --only=environment` booted Laravel 12.77.0 on PHP 8.2.12. Before production use, take a separate production backup, run the production migration, and perform a three-locale browser acceptance pass at desktop and mobile widths. The policy text, return windows and contact details need owner approval. No live browser screenshots, network performance certification, WhatsApp provider delivery or hosting deployment are claimed here.
