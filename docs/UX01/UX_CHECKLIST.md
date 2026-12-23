# Black & White — UX01 Verification Checklist

**Legend**: `[x]` Verified Passed · `[!]` Fixed & Re-verified · `[ ]` Not Run / Blocked in Live Browser (covered or noted below)

## 1. Design System & Branding
- [x] Primary light (`#ffffff`) and dark (`#000000`) theme surfaces with `--f01-gold` accent preserved
- [x] Approved BW logo rendered cleanly in header and footer (`bw-logo-CBNKm5Ke.webp`)
- [x] Locally hosted WOFF2 fonts bundled in Vite (`Cairo`, `IBM Plex Sans Arabic`, `Manrope`, `Noto Sans Hebrew`)
- [!] Dark-mode semantic badge/alert contrast & `<select><option>` readability fixed (`f15-f16.css`, `f19.css`)
- [!] Password-visibility button (`.f15-eye`) icon sizing & contrast fixed in light/dark (`storefront-ui.css`, `f15-f16.css`)

## 2. Responsive Layout (`scrollWidth <= innerWidth`)
- [x] `320px` (Home, Catalog, Mobile Menu Drawer, Mobile Filter Drawer — zero overflow)
- [ ] `360px` (covered logically via `320px–375px` fluid rules; not individually snapshotted)
- [x] `375px` (Home, Catalog 2-col, PDP top/bottom, Cart, Login, Register, Merchant Register)
- [ ] `390px` / `414px` (covered logically via `375px–760px` rules; not individually snapshotted)
- [x] `768px` (Home `768x1024`)
- [x] `1024px` (Home `1024x768`)
- [x] `1280px` (Catalog, PDP, Cart, Login, Register, Merchant Register `1280x800`)
- [x] `1440px` (Home Light, Dark, AR, HE)
- [x] `1920px` (Home `1920x1080`)
- [x] `2560px` (Home `2560x1440`)
- [ ] `3840px` (Untested in live browser)
- [ ] Smartphone landscape orientation (Untested in live browser)

## 3. Languages & Direction
- [x] English (`lang="en"`, `dir="ltr"`) verified on Home (`1440x900`, `1280x800`)
- [x] Arabic (`lang="ar"`, `dir="rtl"`) header cluster mirroring & RTL hero copy verified live
- [x] Hebrew (`lang="he"`, `dir="rtl"`) header cluster mirroring & RTL hero copy verified live
- [!] Logical properties (`inset-inline`, `margin-inline`, `padding-block-end`) applied to `.f19-toast-region` & `.store-footer` mobile PDP clearance

## 4. Header, Hero Video & Homepage Section Order
- [x] Approved section order verified on DOM (Hero -> Offers -> Selected Products -> Perfumes by Gender -> Gift Boxes -> Shop by Price -> Incense -> Footer)
- [x] Hero `<video>` has `autoplay`, `muted`, `loop`, `playsinline` and no play/pause UI overlay
- [x] Poster fallback `<picture><img class="f01-poster">` verified visible when video layer is inactive
- [!] Footer guest link deduplicated (`Sign in` + `Create account` under account help; `Join as merchant` under company)

## 5. Product Cards, Catalog & Product Details (`F05`, `F11`)
- [x] 2-column mobile product card layout verified (`320px`, `375px`)
- [x] Card controls (`Wishlist` `44x44`, variant pill, `Add to Cart` `44x44`) aligned without clipping
- [!] Mobile filter drawer `.f05-sidebar` locks/unlocks `body.f01-locked` on open/close (`f05.js`)
- [!] PDP missing-image placeholder `.product-gallery-fallback` centered with inner padding (`f11-f14.css`)
- [!] PDP sticky `.f11-mobile-buy` bar no longer overlaps footer copyright at scroll bottom (`f11-f14.css`)

## 6. Forms, Accounts (`F15–F18`) & Admin/Sales (`admin.js`)
- [!] Repeated AJAX submissions & filter navigation unlocked in `admin.js` (fixed permanent `dataset.submitting` freeze and noisy `beforeunload` prompt)
- [!] Account mobile nav `<details class="f16-mobile-nav">` restores `open` when resizing from mobile to desktop (`f15-f16.js`)
- [x] Customer/Merchant/Admin/Sales route authorization & merchant price protection verified via PHPUnit (`110 tests, 1213 assertions`)
- [ ] Live browser interaction inside authenticated Admin/Sales/Account portals (blocked from isolated non-mutating guest preview; verified at view/JS/CSS & PHPUnit level)

## 7. Resilience (`F19`), Performance (`P01`) & Accessibility
- [!] `.f01-header [data-offline]` banner contrast restored over header CSS (`f19.css`)
- [!] `.f19-toast-region` lifted above `.f11-mobile-buy` on mobile (`f19.css`)
- [!] `.f05-breadcrumb` low-opacity rule replaced with theme `--f01-muted` (`f05.css`)
- [x] Zero JS console errors in live browser checks
- [x] Vite bundle built (`91` modules) & PWA private-request cache test passed (`1/1`)
- [x] PHP Pint code style check passed
