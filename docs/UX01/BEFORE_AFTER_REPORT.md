# Black & White — UX01 Before & After Report

## 1. Key Functional UI / Interaction Fixes

### 1.1 Admin & Sales AJAX Form Lock (`resources/js/admin.js`)
- **Before**: Every `<form>` on admin/sales screens received `form.dataset.submitting = 'true'` on first submit without ever clearing on `fetch()` completion, and triggered `beforeunload` warnings even when typing into `GET` search/filter forms. Typing in `[data-f16-staff-q]` also queued a competing 400ms `requestSubmit()` alongside `f16-staff.js`'s 300ms debouncer.
- **After**: `GET` forms and AJAX-managed forms (`[data-f16-staff-search-form]`, `[data-f16-staff-recovery]`, `[data-f16-staff-mutation]`, `[data-offer-form]`, `[data-picks-toggle-form]`) bypass both the permanent lock and dirty-unload prompt; `[data-f16-staff-q]` is excluded from the duplicate debouncer; standard `POST` forms retain double-submit protection with `.is-pending` visual feedback.

### 1.2 Offline Banner & Mobile Toast Layering (`resources/css/f19.css`)
- **Before**: `.f01-header` styling overrode bare `[data-offline]`, hiding the high-contrast offline state cue; `.f19-toast-region` used physical `translateX` and stacked underneath/over `.f11-mobile-buy` on phones (`<= 760px`).
- **After**: `.f01-header [data-offline]` restores amber warning contrast across light/dark modes, and `.f19-toast-region` centers logically (`inset-inline: 1rem; margin-inline: auto;`) with raised bottom clearance (`calc(5.5rem + env(safe-area-inset-bottom))`) when `.f11-mobile-buy` is present.

### 1.3 Password Visibility Icon in Dark Mode (`resources/css/storefront-ui.css`, `resources/css/f15-f16.css`)
- **Before (Screenshot Evidence — `step_54_shot_1_dark_register_375.png`)**: On `/login` and `/register` in Dark mode (`375x812` & `1280x800`), `storefront-ui.css`'s `.f01-body button:not(...)` rule gave `.f15-eye` pill padding (`.65rem 1.15rem`) inside a `40px` square button, squeezing the `20x20` eye SVG down to a barely visible speck.
- **After (Screenshot Evidence — `step_74_shot_1_dark_login_375_fixed.png`, `step_74_shot_2_dark_register_375_fixed.png`)**: Added `:not(.f15-eye)` to `storefront-ui.css` and explicit hover/focus contrast + `flex: none` SVG rule in `f15-f16.css`. Verified clean `40x40px` hit target with crisp `20x20` stroke icon in dark mode.

### 1.4 Mobile PDP Sticky Bar Footer Clearance & Missing-Image Placeholder (`resources/css/f11-f14.css`)
- **Before (Screenshot Evidence — `step_44_shot_1_pdp_375_top.png`, `step_44_shot_2_pdp_375_bottom.png`)**: On `/catalog/products/8` at `375x812`, `.product-gallery-fallback` text touched the left border with no padding, and scrolling to the bottom let `.f11-mobile-buy` cover the footer copyright (`© 2026 Black & White`).
- **After (Screenshot Evidence — `step_71_shot_1_pdp_375_fixed_top.png`, `step_71_shot_2_pdp_375_fixed_bottom.png`)**: `.product-gallery-fallback` renders centered inside a `300.80 x 220px` padded stage, and `body:has(.f11-mobile-buy) .store-footer` places `"© 2026 Black & White / All rights reserved."` (`y=703.99..724.39px`) cleanly above `.f11-mobile-buy` (`y=741.60px`).

### 1.5 Mobile Drawers, Breadcrumb Contrast & Footer Links
- **Before**: `.f01-drawer` minimum width `360px` risked overflow on `320px` screens; `.f05-sidebar` filter drawer allowed body scrolling on mobile; `.f05-breadcrumb` dimmed contrast with `opacity: .7`; `.f16-mobile-nav` stayed closed after resizing back to desktop; guest footer repeated merchant registration under account help.
- **After**: Verified live at `320x640` (`htmlWidth = 300px` with menu drawer at `255px`, `body.f01-locked` applied/removed cleanly on filter drawer), `.f05-breadcrumb` uses `var(--f01-muted)`, `.f16-mobile-nav` syncs via `matchMedia`, and guest footer links show `Sign in` (`/login`) + `Create account` (`/register`) with `Join as merchant` (`/merchant/apply`) under company links.

### 1.6 Desktop/Tablet Header `.f01-nav` (`Offers` Overflow on Hero Fix) (`resources/css/f01.css`)
- **Before (User-Reported Screenshot at ~`922px`)**: Fixed `height: 48px` on `.f01-nav` combined with `gap: clamp(18px,4vw,70px)` and inherited `flex-wrap: wrap` caused `Offers` to wrap onto a second line and float outside `.f01-header` directly over the hero video.
- **After (Screenshot Evidence — `step_84_shot_1_nav_922_light_en.png`, `step_84_shot_2_nav_922_dark_en.png`, `step_89_shot_1_nav_922_light_ar.png`, `step_89_shot_2_nav_922_light_he.png`)**: Switched `.f01-nav` to `min-height: 48px; height: auto; padding-block: 2px; gap: clamp(6px, 2.2vw, 48px); row-gap: 4px;`, added `white-space: nowrap` on links, and tuned `768px–1150px` sizing. All 6 links align on one row (`y=90.80..134.80px` inside `137.60px` header) across `768px`, `922px`, `1024px`, `1280px`, and `1440px` in EN, AR, and HE.

---

## 2. Modified Files Inventory

1. `resources/css/f01.css`
2. `resources/css/f05.css`
3. `resources/css/f11-f14.css`
4. `resources/css/f15-f16.css`
5. `resources/css/f19.css`
6. `resources/css/storefront-ui.css`
7. `resources/js/admin.js`
8. `resources/js/f05.js`
9. `resources/js/f15-f16.js`
10. `resources/views/components/storefront-footer.blade.php`

*(Plus the 4 UX01 report files under `docs/UX01/` and rebuilt gitignored production assets in `public/build/`.)*

---

## 3. Observed Visual Evidence Archive (Isolated Session `6fd03920-2fb5-4f43-ad4a-40b3c9c2e084`)

- **Before Screenshots** (under `C:\Users\Awad\.gemini\antigravity\brain\6fd03920-2fb5-4f43-ad4a-40b3c9c2e084\browser_sandbox\screenshots\`):
  - `step_44_shot_1_pdp_375_top.png`, `step_44_shot_2_pdp_375_bottom.png` (unpadded PDP placeholder & footer overlap)
  - `step_54_shot_1_dark_register_375.png`, `step_54.png` (squeezed dark-mode password eye toggle)
- **After / Final Verification Screenshots**:
  - `step_71_shot_1_pdp_375_fixed_top.png`, `step_71_shot_2_pdp_375_fixed_bottom.png`
  - `step_74_shot_1_dark_login_375_fixed.png`, `step_74_shot_2_dark_register_375_fixed.png`
  - `step_10_shot_1_home_1920_light.png`, `step_18_shot_1_mobile_menu_320.png`, `step_20_shot_1_home_1440_dark.png`, `step_35_shot_1_home_1440_ar.png`, `step_35_shot_2_home_1440_he.png`, `step_39_shot_1_catalog_375.png`, `step_39_shot_2_catalog_filter_320.png`, `step_78.png`
