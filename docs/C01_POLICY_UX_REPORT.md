# C01 policy and UX handover

## Implemented

| Decision | Result |
| --- | --- |
| C01.1–C01.2 | Tracking page offers user-initiated WhatsApp return/exchange and problem links with only the public reference. Staff records actual report time, entry time, actor, item and quantity in the order page. 24-hour and 6-hour windows are guidance, never automatic refusal. |
| C01.3–C01.4 | Staff records manual approval/rejection, mandatory reason, actor and time. Purchase-time `offer_id`/`offer_snapshot` produces an item warning; no coupon or current sale price is used as proof. |
| C01.5 | Owner deferred shipping changes. Existing delivery fee and manual return cost handling remain. There is no automated allocation of return freight by fault; staff must settle and document it outside this inquiry record. |
| C01.6 | Existing refund review, authorization, ledger and actual settlement remain authoritative. Inquiry decisions do not change payment, refund or stock. No approved business calendar or recorded product receipt plus inspection milestones exist, so only the 5–7 business-day policy reminder is shown; no due date is invented. |
| C01.7 | One initially unchecked required checkout acknowledgement links purchase terms, returns and privacy. The server stores acceptance time and three source-controlled policy version IDs atomically with a new website order. Missing/false consent is rejected; changed versions return 409. Legacy/manual orders remain null. |
| C01.8 | Owner declined marketing consent and sends. No marketing UI or campaign logic was added. |
| C01.9 | Existing quote reconfirmation, order acceptance, correction, contact and cancellation flows remain. No accepted order is automatically repriced. |

## Data, routes and rollback

`2026_12_24_000001_add_policy_acceptance_to_orders.php` adds nullable acceptance fields. `2026_12_24_000002_create_order_return_inquiries.php` adds inquiry header/lines with scoped idempotency and decision audit fields. Both are additive and have `down()` methods; rollback requires checking whether any new acceptance or inquiry records exist, as rolling back would discard those records. The two inquiry tables and F14 storefront links were added to the backup allowlist. New staff routes: `admin.orders.return_inquiries.store`, `admin.return_inquiries.decide`. Existing order tracking and checkout routes remain.

Primary changes: `app/Services/{OrderService,ReturnInquiryService}.php`, `app/Http/Requests/CheckoutRequest.php`, checkout and admin controllers, `app/Models/{Order,OrderReturnInquiry,OrderReturnInquiryItem}.php`, `app/Support/ReturnPolicyGuidance.php`, `config/{policy,backup}.php`, `resources/views/{checkout/index,orders/track,orders/admin/show}.blade.php`, `resources/js/checkout.js`, public/admin CSS, `lang/{ar,en,he}/c01.php`, routes, migrations and `tests/Feature/C01PolicyUxTest.php`. Footer/contact social names were localized.

## UX and operations

Customer tracking shows compact guidance and contact buttons after secure reference+phone lookup. Before delivery it does not start a timer; unknown actual delivery time is labeled as unknown. Staff selects purchased lines and quantities, records the WhatsApp contact time in Asia/Hebron local input, adds a short issue description, then records an inspection decision and reason. An approved inquiry does **not** execute a refund or reverse inventory; authorized finance staff use the existing refund workflow after actual settlement. Exact 24-hour/6-hour boundaries count as within policy; immediately later triggers review guidance. Offer exceptions are reviewed by staff. Photos/videos stay in WhatsApp.

Policy copy in `lang/{ar,en,he}/info.php` was not substantively changed. The owner or qualified reviewer should review the copy before publishing, especially restrictions on opened products, rights exceptions, and the 5–7-day promise. Version IDs in `config/policy.php` must be bumped when published copy changes. The privacy copy correctly says no card details are collected. No legal compliance claim is made.

## Verification

Baseline before C01: `php artisan test --compact` **96 passed / 953 assertions**. After C01, `C:\xampp\php\php.exe artisan test --compact` **115 passed / 1259 assertions**; `C:\xampp\php\php.exe vendor/bin/pint --test` passed; `npm run build` passed with Vite 7.3.8 (91 modules). `C01PolicyUxTest` covers unchecked/false/stale acceptance, stored versions and idempotency, actual report timestamp, repeated inquiry, reason, no finance mutation, and exact/over-boundary windows. Localization audit passed after footer/contact labels were fixed.

No browser screenshots or complete theme/locale/breakpoint visual matrix were produced. No isolated MariaDB C01 migration test or local MariaDB migration was performed in this handover. An attempted verified pre-migration local backup was blocked: `RuntimeException Required backup table missing: customer_addresses` because another pending stage added that table to the backup allowlist. The C01 migrations were deliberately left pending rather than migrate without a verified backup. No production deployment, WhatsApp send or financial transaction was performed.
