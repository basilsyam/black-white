# HOME FINAL — final banners and verification

## Scope and preserved work
Reviewed the complete `CODEX-PROMPT-HOME-FINAL-BANNERS.md` and all five README files inside `BW_Final_Banners_Complete (1).zip`; visually inspected all five approved compositions. Installed the 35 supplied WebP files without recompression. Existing working-tree edits, later changes to product-card includes, whole-banner links and the promotional-offers component were preserved. No dependency upgrade, deployment or Git push.

Owner confirmed **perfumes immediately after Picks**. Existing special promotions remain in their previous position. Final relative order: hero → unit discounts → existing special promotions → Picks → perfumes → gift boxes → price brackets → bakhoor → footer. Existing eligibility/visibility rules still determine whether each section renders. No new perfume section, change to header/footer/video or product-card design was made.

## Files and delivery
- `public/media/banners/final-v1/{offers,selected-products,perfumes,gift-boxes,bakhoor}/`: 35 original files; 1,316,520 bytes combined. Widths 480/720/960/1200/1440/1920/2172, each 3:1.
- `resources/views/components/home-section-banner.blade.php`: shared static artwork presentation, original image orientation, live translated text, full-banner existing link where supplied, accessible link name, one img with width-based srcset/sizes and lazy loading. Picks retains its existing show-more behavior without inventing a destination.
- `resources/views/components/featured-perfumes.blade.php`, `home-picks.blade.php`: integrate static artwork while retaining existing product data and rails.
- `resources/css/home-section-banner.css`, import in `app.css`, obsolete banner-only rules removed from `f02.css`: desktop text in empty left area, RTL/LTR text direction inherited; mobile text below the complete image. Light images always use dark text; dark images always use light text, independent of page theme.
- `lang/{ar,en,he}/{f02,f03,f07,f08}.php`: supplied marketing phrases and relevant link labels, with no hardcoded prices/percentages.
- `tests/Feature/HomeFinalBannersTest.php`: 290 assertions covering three-language rendering, actual asset dimensions, one image element and empty-section omission.
- `docs/screenshots/home-final/`: 12 real headless Chrome screenshots and `browser-results.json` containing viewport/network/layout evidence.

Static assets use the new `final-v1` URL namespace. Future asset replacement must increment that namespace. No public data cache or service-worker behavior was added; old images were not deleted. All seven versions appear only as srcset candidates, not seven image elements. Container max-width remains the existing 1500px with its padding; images are not enlarged into new generated 4K assets.

## Actual admin → storefront mapping
| Area / existing fields | Validation and authorization | Persistence / frontend source | Verification |
|---|---|---|---|
| Discounts: status, placement, scope_type, product/category/brand targets, retail/wholesale enabled/method/value/start/end | OfferRequest; promotions.manage_discounts | OfferService transactions and variant allocations → CatalogService.homeOfferProductModels / PricingService → offers component | PASS existing PricingOffersTest: placement, draft/stop, expiration, independent audiences, price changes, unauthorized employees |
| Picks membership, order, version | HomePicksController + settings.manage_home_picks; version validation | HomePicksService / home_curated_items / home_section_configs → storefrontProductModels → home-picks | PASS HomeF08F09F10Test: all three types, removal without product deletion, stale reorder, permission checks |
| Product type, publication, featured flag, variants and stock | Existing ProductRequest / catalog permissions | CatalogService storefrontQuery, is_featured_home, active variants and presentation → featured-perfumes | PASS catalog/inventory/product regression tests; no backend logic added |
| Price bracket threshold, translated labels, active state, order, section settings/version | HomePriceFilterController + settings.manage_price_filters | HomePriceFilterService → activeFilters; CatalogService.priceBracketQuery → home-price/grid | PASS strict thresholds, all product types, variants, settings and browser AJAX filter change |
| Prices and customer/merchant audience | Existing PricingAudience and server pricing services | Existing model/service source remains authoritative | PASS pricing, merchant, cart/order/coupon regressions; no shared wholesale cache introduced |

These flows were exercised through the existing automated integration tests on isolated SQLite. Full manual administration UI manipulation for every role was NOT TESTED; this report does not equate browser banner checks with that workflow.

## Verification results
| Check | Status | Evidence / limits |
|---|---|---|
| Asset originals and dimensions | PASS | 35 supplied WebP files, dimensions checked by new PHP test |
| Three locales and two themes | PASS | Real isolated app on port 8087; synthetic products/discount/Picks and SQLite file, no customer data or real notifications |
| Layout matrix | PASS | 320, 360, 390, 430, 768, 1024, 1366, 1920, 2560, 3840 CSS px × ar/en/he × light/dark = 60; plus 390px at DPR 2 and 3 = 72 cases |
| Image ratio / containment / text bounds | PASS | Five banners, ratio 3:1, object-fit contain, no page horizontal overflow or copy outside banner in all 60 DPR-1 cases; additional DPR checks recorded |
| Initial image requests | PASS | Five banner asset URLs per initial page load (one per displayed banner), not 35; resizing can legitimately request a higher-resolution candidate |
| Hidden sections | PASS | Component regression verifies no banner markup for empty collections/Picks; existing discounts visibility tested server-side |
| Price-filter navigation | PASS | Browser clicked another bracket; selected state updated, zero Document requests |
| JavaScript / focus | PASS | No uncaught JS exceptions in matrix; linked banner receives focus and has a real URL; not a complete assistive-technology audit |
| Full PHPUnit after changes | PASS | 188 tests, 2384 assertions, no failures; one intentionally skipped LocalPerfProbeTest; 3:18.546, reported peak 120MB |
| New banner tests | PASS | 2 tests / 290 assertions |
| Staff-auth tests | PASS | 6 tests / 108 assertions on isolated SQLite |
| Vite production build | PASS | 95 modules; 5.83 seconds; no package changes |
| PWA cache tests | PASS | 2/2 |
| Banner-scoped Pint | PASS | New test and all 12 banner translation files |
| Full Pint | FAIL | Existing edits in AdminAccountsController.php and ClientUpdate02OrderEditorTest.php have import/formatting findings; left untouched to preserve unrelated work. No PHP syntax or behavioral test failure. |
| Comparable before/after LCP, CLS, timings, bytes | NOT TESTED | No stable matching pre-change browser baseline was retained; no performance improvement claimed. Earlier suite counts predate intervening owner changes and are not a comparable baseline. |
| MariaDB business-flow/concurrency suite | NOT TESTED | Customer DB was not used for synthetic orders or fixture data |

Representative screenshots: [Arabic desktop light](screenshots/home-final/ar-light-1366.png), [Arabic mobile dark](screenshots/home-final/ar-dark-390.png), [English desktop dark](screenshots/home-final/en-dark-1366.png), [Hebrew mobile light](screenshots/home-final/he-light-390.png). All twelve are in the evidence directory. Fixtures intentionally use neutral no-product-image placeholders; marketing artwork is not reused as product imagery.

## Incoming staff-login error, handled separately
During this work the owner reported `Unknown column last_login_at` on POST `/a`. Newly added StaffAuthController required migration `2026_12_31_000005_add_staff_auth_recovery_and_totp_fields.php`, which was pending on the real local database. This was not a banner/CSS or PHP compatibility problem.

After reviewing that additive migration and passing 6 auth tests, created `D:\backups\pre-staff-login-fix-20261230-204405.sql` (204538 bytes, dump completion verified; SHA-256 `f93dbd60b60d877cc5c1c8ef2e2269f4afc5019a96cddb53d06ae858cacc10a6`). Applied **only** the existing 000005 migration with a command-scoped local administrative DB account; did not alter `.env`, account passwords, permissions or application authentication logic. Migration completed as batch 10. A subsequent read verified all six required columns are present; GET /a returned HTTP 200.

The existing 000003 promotional-offer update and 000004 invoice-edit migration remain pending on the owner's MariaDB. They were not bundled into this login repair and may affect their corresponding newly added workflows. Full-suite success on migrated SQLite does not prove these unapplied live features are ready. A real owner login was not attempted using/resetting their password.

## Rollback and remaining limits
Pre-edit copies are in ignored `.f01-testing/home-final-before/`; do not overwrite intervening owner edits with that snapshot. To revert visuals, selectively restore only banner template/style/translation changes and rebuild Vite. Old artwork remains available; do not delete media or roll back business migrations for a visual rollback. Isolated browser SQLite/profile/scripts are under ignored `.f01-testing/`, never public.

Keep the staff-auth migration in place while its controller is deployed. Rolling it back would recreate the login error and delete recovery fields. The SQL backup is a private recovery artifact, not a public download. No proof of hosting performance, every manual workflow, all roles in a real browser, or production concurrency is claimed.
