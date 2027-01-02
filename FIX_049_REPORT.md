# FIX-049 Report — Global UI Layout & Space Optimization

## Root Causes Addressed
1. **Bloated Notifications Page**: Each notification card previously stacked state label, message, actions toolbar, and timestamp vertically with `24px` padding (~200px tall for a short line) and stretched filter inputs across the full viewport width. It also used page-specific inline `<style>`.
2. **Missing Global Spacing Tokens**: Random margins/paddings across admin panels created inconsistent vertical rhythm and dead whitespace.
3. **Wide Filter Bars & Unaligned Headers**: Action buttons, counters, and filters previously stacked onto separate rows instead of utilizing horizontal desktop space.

## Changes Implemented

### 1. Global Design System Tokens & Shared Utilities (`resources/css/admin.css`)
- Added unified spacing scale tokens:
  - `--space-1: 4px`, `--space-2: 8px`, `--space-3: 12px`, `--space-4: 16px`, `--space-6: 24px`, `--space-8: 32px`, `--space-12: 48px`
  - `--admin-header-height: 4rem`
- Added reusable DRY components:
  - **Shared Page Header** (`.bw-page-head`, `.bw-page-head__meta`, `.bw-page-head__actions`)
  - **Shared Filter Bar** (`.bw-filter-bar`) with logical field widths and responsive mobile wrapping
  - **Shared Button Variants** (`.bw-btn--outline`, `.bw-btn--success`, `.bw-btn--danger`, `.bw-btn--warning`, `.bw-btn--sm`, `.bw-btn--icon`)
  - **Compact Notification List** (`.bw-notif-list`, `.bw-notif-item`, `.bw-notif-item--unread`, `.bw-notif-icon`, `.bw-notif-dot`, `.bw-notif-body`, `.bw-notif-meta`, `.bw-notif-actions`, `.bw-notif-empty`)
- Tightened `.admin-main` padding using `--space-*` tokens so more real content fits comfortably above the fold without shrinking fonts or touch targets.

### 2. Compact Notifications Page (`resources/views/notifications/admin/index.blade.php`)
- Removed the inline `<style>` block completely.
- Rebuilt with `.bw-page-head` (title + unread badge + actions in one row), `.bw-filter-bar` (compact horizontal filters), and `.bw-notif-list` (~68–84px height per short notification on desktop, expanding cleanly for long text, responsive stacked actions on mobile).
- Preserved all existing routes, CSRF tokens, permissions (`notifications.manage_settings`), and localization keys.

### 3. Compact Merchant Queue & Customer Detail Layout (`resources/css/f15-f16.css`)
- Unified `.f16-staff-page`, `.f16-staff-header`, `.f16-staff-filters`, `.f16-staff-box`, and `.f16-detail-card` onto the `--space-*` tokens.
- Kept filters on one clean row on desktop with logical max-widths.

## Verification
- `npm run build` — succeeded (`8.44s`)
- `LocalizationAuditTest` — `5 passed`
- `Fix047MerchantSyncAndUiTest` — `4 passed`
- `Fix048BrandingAndUiFoundationTest` — `2 passed`
- `F17F18MerchantWholesaleTest` — `3 passed`
- Total: `14 passed (314 assertions)`
