# F07.1 Offers — implementation and verification status

Current status: core F07.1 workflows implemented and locally verified; see the final update below for superseding results and remaining release limitations. Initial progress notes follow. Owner approved percentage or fixed FINAL price; no fixed-amount subtraction was introduced.

## Compatibility inventory and decisions
PricingService remains authoritative; OfferService manages offers and OfferVariantAllocation assigns one active slot per variant/audience. New campaigns replace allocations on intersecting targets; pausing never restores replaced campaigns. Existing broad scopes are materialized at save, not automatically extended to future variants. Category scope follows existing direct category membership. ProductOfferService orchestrates atomic product/variant/optional-offer creation, using the same OfferRequest and OfferService. Existing stock starts at zero and is managed separately through InventoryService. Order item offer IDs and financial snapshots remain the reporting source. Existing promotions.manage_discounts Gate protects management, targets, preview and lifecycle; statistics additionally require reports.view; audit retains reports.view_audit. New-product active offers also require catalog.publish. No grants were added.

## Implemented
- Static approved offer assets in public/media/banners/offers (desktop 2172x724, tablet 1440x480, mobile 1080x360), natural ratios, shared rail/card, first section below hero; no home placeholder when no eligible offers.
- Discovery placement defaults to offers_only for historical offers. Home discovery uses actual audience eligibility and effective allocation; placement does not alter checkout discounts.
- Draft copy clears schedules, pause/resume checks expiry, stale updates reject with conflict. Variant-row locking serializes overlapping publication. Creation replay keys protect supplied offer command IDs; product+offer creation has actor-scoped replay receipts.
- Shared async editor for dedicated and quick product actions, bounded async target picker, bounded preview sample, lifecycle commands and management list updates. Optional product offer uses an atomic transaction. Countdown uses a single scheduler, disables expired promotional purchase display and refreshes home/offer listing data.
- On-demand offer statistics use delivered/paid immutable order-item attribution, merchandise value after coupons, excluding delivery. Net after refunds is explicitly unavailable because refunds are not allocated to offer lines. No invented allocation or historical attribution.
- Palestine/Egypt country selector includes globe and inline flags, retaining configured Egypt destination.

## Additive migrations
2026_12_21_000001_add_offer_discovery_placement.php: placement and offer creation replay fields.
2026_12_21_000002_add_product_creation_replay_keys.php: product creation replay fields.
Legacy payloads and defaults remain supported. These migrations have not been applied to the normal development database during this pass. Do not deploy before acceptance checks. Down refuses destructive removal; reversal requires an approved backup restoration plan.

## Actual verification so far
- Earlier full SQLite regression: 81 tests / 779 assertions passed before the last replay and state-query changes.
- MariaDB 10.4.32 isolated instance, port 33317, separate data directory storage/framework/testing/f07-mariadb-qa: real simultaneous offer publication, same-command replay and stale edits passed, 1 test / 7 assertions. Stock remained unchanged and only one allocation was active. Initialization emitted missing phpMyAdmin template-table warnings because only required system files were copied; application test schema operated successfully. No normal store schema was reset.
- Earlier targeted offer tests: 9 tests / 94 assertions passed. Final reruns recorded below when complete.
- Full Pint initially failed on changed formatting; scoped Pint fixed the listed files. A final check is still needed.
- Baseline build: app JS 32.18 kB gzip, CSS 18.99 kB, admin JS 1.30 kB, CSS 5.70 kB. Intermediate F07 build succeeded: app JS 32.56 kB, CSS 19.04 kB, admin JS 3.00 kB, CSS 5.90 kB. These are intermediate, not final measurements.

## Remaining acceptance work (do not claim complete)
Comprehensive browser QA/screenshots, no-document Network evidence, all locales/themes/viewport matrix, isolated 1/5/10/20/40 load stages, endpoint/query-plan benchmarks, complete MariaDB regression and final migration rehearsal remain outstanding. Complete or correct remaining form UX: selected draft-variant choices, full price preview in new-product form, explicit overlap acknowledgment and out-of-order preview protection, offline mutation feedback, scope/search selection persistence, and all lifecycle/status table presentation. Verify dynamic rail controls after expiry refresh and current prices for non-expiring cards on reconnect. F05 inherited facet-count/mobile pills/load-more/restoration gaps remain. No new F08 curation backend or demo-image dataset was completed; that follow-up request remains pending. Do not report F07.1 production-ready or fully accepted based on the partial passing tests.

## Changed paths
app/Models/Offer.php; app/Services/{OfferService,PricingService,CatalogService,ProductOfferService}.php; app/Http/Requests/{OfferRequest,ProductRequest}.php; app/Http/Controllers/{CatalogController,Admin/OfferController,Admin/ProductController}.php; routes/web.php; the two additive migrations; lang/{ar,en,he}/f07.php; resources/views/home.blade.php; components/{featured-perfumes,product-card,f01-trigger,f01-country,country-flag}.blade.php; catalog/admin/offers/{form,editor,audiences,index,rows,show}.blade.php; catalog/admin/products/{form,index,show}.blade.php; catalog/storefront/results.blade.php; resources/js/{offer-admin,offer-countdown,admin,app,f05,product-card}.js; resources/css/{admin,f01,f02}.css; tests/Feature/PricingOffersTest.php; tests/Integration/{ConcurrencyIntegrationTest,concurrency-worker}.php.

## Final update — 2026-12-21 (supersedes progress notes above)

Core F07.1 workflows have been implemented and locally verified. This is not a production capacity certification or a claim that every requested device/network combination has been tested.

### Final verification
- Full SQLite Laravel suite: **81 passed, 788 assertions**, 42.38 seconds. The earlier false-positive localization failures were corrected in the country-flag and demo-notice templates and the complete suite was rerun successfully.
- Full repository `vendor/bin/pint --test`: passed. JavaScript syntax checks for offer-admin.js, offer-countdown.js, product-card.js, f05.js and public/sw.js passed. Scoped git diff whitespace checks passed.
- Isolated MariaDB 10.4.32 full integration suite: **11 tests, 54 assertions**, 3:52.294. This includes simultaneous offer publication, same-command replay, stale edit rejection, stock/checkout/payment/refund and backup regression. Separate data directory and port 33317 were verified before running tests; normal store tables were not reset. Missing template phpMyAdmin files were restored from the XAMPP system template before this final server run.
- `npm run build`: passed. Final gzip sizes: storefront JS 32.94 kB, storefront CSS 19.15 kB; admin JS 4.41 kB, admin CSS 5.95 kB. Relative to baseline: +0.76/+0.16 kB storefront JS/CSS and +3.11/+0.25 kB admin JS/CSS. No new framework or third-party UI library.
- Browser verified: homepage section below video, real demo product imagery and discounts/countdown, mobile Offers grid, light/dark display, draft copy preserving original, authorized editor target selection, price/overlap preview, and confirmed AJAX save feedback. Browser screenshots were emitted in the work session, not saved as durable image files. Width checks at 320/360/390/430/768/1024/1280/1440/1920/2560 found no page overflow; two mobile columns, narrower desktop four, standard desktop five. Full AR/EN/HE dictionaries passed automated localization checks. The exhaustive browser locale/theme/zoom/slow-network matrix and DevTools Network exports were not completed; do not represent these as passed.

### Work completed after the initial report
- New-product offer preview calls the same PricingService formula and validates draft product fields without creating records. Explicit draft variant indices map through validated SKU to persisted variant IDs; forged/out-of-range indices fail transactionally. HTTP replay of product+offer creation returns the original product and creates no duplicate campaign. The normal product-only path remains unchanged.
- F07 editor replacement acknowledgment is rechecked against actual allocations at commit. Existing legacy payloads retain their supported replacement behavior; the explicit F07 form contract opts into acknowledgment. Read previews have independent abort/version guards. Target pickers remain bounded at 20; previews explicitly show a sample and revalidate at save.
- Quick offers are pinned to the existing product; variant search is restricted to it and server validation rejects unrelated variant IDs. Draft activation must go through the editor; direct resume accepts only a paused record and rejects expired timing. Configuration changes and draft copies are attributed in PricingAudit.
- Home section refresh reinitializes shared rail controls with observer cleanup and wishlist state. Expiry refresh is centralized; no request per tick. Catalog clear-all updates without a document request. The ordinary no-JS form fallback remains available.

### Development migration and data safety
After verifying a complete local backup (BackupRecord ID 1), both additive F07 migrations were applied successfully to the local **black_white** MariaDB database. No products, prices, orders or customer records were seeded/reset there. The normal development app can now use the new offer fields. Production deployment/migration was not performed. Normal rollback deliberately refuses to drop historical/replay columns; use a reviewed backup restoration plan.

### Demo images and presentation
Three original AI-generated unbranded demo photographs were optimized by the existing MediaService, preserving transparency:
- public/media/demo/perfume.webp — 32,738 bytes
- public/media/demo/bakhoor.webp — 56,542 bytes
- public/media/demo/gift_box.webp — 44,788 bytes

The local-only category preview cards use these images. `F07PreviewSeeder` refuses any database except the separate local SQLite **f05-preview.sqlite**; it populates 27 clearly named demo products, actual image records and three genuine test campaigns (15% retail, seven days, home+Offers placement). Existing test products retain their identities; no photos are extracted from design screenshots. A visible demo notice marks the isolated preview. Credentials/database files are ignored by Git; no real secret was committed. The demo owner's generated access details are local-only at storage/framework/testing/f07-preview-access.json, not reproduced in this report.

Preview running during handover: http://127.0.0.1:8002/ ; Offers: /catalog/offers ; admin: /admin/offers. This is a local development server, not a deployed site. To recreate: set APP_ENV=local, DB_CONNECTION=sqlite, DB_DATABASE to an absolute path ending f05-preview.sqlite, SESSION_DRIVER=file, CACHE_STORE=array, WHATSAPP_ENABLED=false and a temporary F07_DEMO_PASSWORD (16+ characters); migrate the isolated file, seed F07PreviewSeeder, ensure the public storage link exists, and serve loopback port 8002. Images are now stored inside the project, so the seed does not depend on generated-image temporary/source directories.

Palestine/Egypt selection now uses a globe and inline country flags with localized names; the existing configured Egypt destination is preserved. F08 curation is a separate stage: its ZIP was read for context, but no F08 membership/order administration is claimed in this F07 delivery.

### Actual pressure result and release limits
`node tests/load-test/f07-preview-browse.mjs` checks an isolated-preview health guard before issuing requests. Results saved in docs/load-test-evidence/f07-preview-browse.json. This run used 27 products, SQLite and PHP's single-worker development server, not MariaDB/Apache or Hostinger:

| Concurrent clients | Requests | Errors | Requests/sec | P50 ms | P95 ms | P99 ms |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 3 | 0 | 1.65 | 414.20 | 442.90 | 442.90 |
| 5 | 15 | 0 | 2.72 | 1446.59 | 1764.37 | 1764.37 |
| 10 | 30 | 0 | 2.73 | 3149.91 | 3695.00 | 3717.00 |
| 20 | 60 | 0 | 2.65 | 6601.58 | 8484.90 | 8983.19 |
| 40 | 120 | 89 | 3.27 | 12004.03 | 12015.69 | 12017.66 |

The run stopped after the failing stage; the development server queues requests and timed out at 40 clients. This does not establish a sustainable user limit, production p95, or Hostinger sizing. CPU/RAM/lock counters, fresh 1k/10k query plans, Lighthouse/field CWV and the full mixed MariaDB HTTP load matrix were not collected. Earlier MariaDB load evidence remains separate in LOAD_TEST_REPORT.md. Stage deployment acceptance must include a representative multi-worker staging load test. Refund allocation per offer remains unavailable and explicitly labeled; no financial allocation policy was invented. Inherited F05 advanced facets/mobile pills/load-more/card restoration gaps remain documented in its own report rather than silently claimed complete here.

