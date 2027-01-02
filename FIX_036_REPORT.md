# FIX 036 — Offers unification

## Completed

- Updated the shared `pricing.offers` label to العروض / Offers / מבצעים in Arabic, English and Hebrew.
- Hid inactive retail and wholesale configuration fields in the direct-offer editor while retaining submitted values and existing server validation.
- Existing catalog code filters active direct offer allocations by audience and time and limits homepage offers to `home_and_offers`. The separate promotional offers system supports conditional cart promotions and has a distinct route and engine.

## Verification

- `npm run build`: passed, 98 modules.
- `node --check resources/js/offer-admin.js`: passed.
- `git diff --check`: passed with line-ending notices.
- PHPUnit command for `PromotionalOffersTest`, `PromotionalOffersStorefrontTest`, `CatalogTest`, and `CouponsTest` using a temporary ASCII bootstrap: started, result not yet available at report time. No success is claimed.

## Outstanding

The requested central storefront and admin experience is not complete. Conditional promotional offers are still separate from direct offers. The unified display must preserve their conditions and avoid representing conditional cart discounts as immediate product prices. Full label review, conditional conflict consent, preview table, post-create list navigation without reload, browser and accessibility checks, and the requested end-to-end pricing, placement, expiry and audience acceptance tests remain. No data migration or change to pricing logic has been performed.
