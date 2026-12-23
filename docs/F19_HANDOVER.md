# F19 Implementation Handover
## Resilient UX, Branded Errors, Offline Handling & Continuous Hero Video

### 1. Summary of Scope Delivered
- **Branded HTTP Error Pages (`resources/views/errors/`)**:
  - `404.blade.php` preserved (localized, branded, home & catalog links).
  - `403.blade.php` — clear localized forbidden notice with safe home/catalog actions.
  - `419.blade.php` — localized session/CSRF expired notice directing to login or home without auto-replaying mutations.
  - `429.blade.php` — upgraded localized rate-limit notice.
  - `500.blade.php` — standalone **DB-independent** branded server error page with inline minimal CSS, `noindex, nofollow`, zero trace/SQL/debug leakage, and safe retry/home actions.
  - `503.blade.php` — standalone **DB-independent** branded maintenance page with real BW branding, localized message, and centralized sales WhatsApp link from `config('social.whatsapp')` (no fake phone/email/ETA).
- **Reusable UI Resilience Primitives**:
  - `resources/views/components/empty-state.blade.php` — lightweight outline icon slot, title, body, and optional CTA.
  - `resources/views/components/skeleton-grid.blade.php` — CSS-only product/card skeleton grid matching final card aspect ratios and respecting `prefers-reduced-motion`.
  - `resources/css/f19.css` (imported in `app.css` and `admin.css`) — single-region toast styling, discreet offline banner, skeletons, BW monogram broken-image fallback, and inline button pending spinner (`.is-pending`).
  - `resources/js/f19-resilience.js` (imported in `app.js` and `admin.js`):
    - Accessible single-region toast manager (`window.bwToast`) with deduplication and polite `aria-live`.
    - Single-shot broken product image fallback replacing failed images with a lightweight `BW` monogram preserving dimensions/aspect ratio (no infinite retry loop).
    - Offline/reconnect toast notifications that **never auto-replay mutations** (orders, payments, auth, applications, settings).
    - Persistent, discoverable **Reduce motion** (`تقليل الحركة`) toggle (`bw.reduce_motion.v1`) emitting `bw-motion-changed`.
- **Owner Video Correction (Continuous Hero Playback)**:
  - Removed the visible circular play/pause overlay button (`data-f01-video-toggle` / `f01-video-control`) from [f01-hero.blade.php](file:///d:/عطر/resources/views/components/f01-hero.blade.php) and [f01-hero.js](file:///d:/عطر/resources/js/f01-hero.js).
  - Configured native `<video autoplay muted loop playsinline preload="metadata">` using the existing four responsive assets (`mobile`, `tablet`, `desktop`, `ultrawide` in `public/media/hero/`).
  - Added the accessible **Reduce motion** toggle inside the mobile menu and desktop account panel in [f01-header.blade.php](file:///d:/عطر/resources/views/components/f01-header.blade.php). Respects OS `prefers-reduced-motion`, `navigator.connection.saveData`, and explicit user opt-out (keeping the approved poster visible when paused/blocked).
- **Three-Language Localization**: Added `lang/{ar,en,he}/f19.php` with full key parity verified by `LocalizationAuditTest`.

### 2. Hero Media Inventory (`public/media/hero/`)
| Variant | MP4 | WebM | WebP Poster |
| --- | --- | --- | --- |
| desktop | `bw-desktop.mp4` (~1.4 MB) | `bw-desktop.webm` (~959 KB) | `bw-desktop.webp` (~58 KB) |
| mobile | `bw-mobile.mp4` (~1.89 MB) | `bw-mobile.webm` (~1.33 MB) | `bw-mobile.webp` (~70 KB) |
| tablet | `bw-tablet.mp4` (~2.32 MB) | `bw-tablet.webm` (~1.51 MB) | `bw-tablet.webp` (~81 KB) |
| ultrawide | `bw-ultrawide.mp4` (~1.74 MB) | `bw-ultrawide.webm` (~1.14 MB) | `bw-ultrawide.webp` (~73 KB) |

Only ONE responsive source is selected per viewport; videos are never cached by the PWA service worker.

### 3. Security, Caching & Scope Notes
- No database migrations, no cache driver switches, no broad cache flush, no external CDNs or paid services added.
- Live browser playback across physical iOS/Android devices and Apache range-header timing remain for the staging/production acceptance pass.
