# FIX-039 REPORT — DRY Global Layout, Reusable Data Tables & Status Badges

## 1. التحسينات المنفذة بمبدأ DRY
- **مكون عرض الحالات الموحد (`resources/views/components/status-badge.blade.php`)**:
  - يترجم جميع حالات الطلبات والدفع والكتالوج والعروض والاستيراد تلقائياً عبر `order.statuses.*`, `order.payment_statuses.*`, `catalog.statuses.*`, `f07.*`, `cu03.import.statuses.*` مع ألوان دلالية موحدة (أخضر، أحمر، ذهبي، محايد) ودعم Dark/Light Mode.
- **مكون الجدول الموحد (`resources/views/components/data-table.blade.php` و`resources/css/admin.css`)**:
  - غلاف `.bw-table-wrap` بعرض `100%` و`flex: 1 1 100%` مع تمرير أفقي داخل الجدول فقط عند الضرورة.
  - تثبيت رأس الجدول (`position: sticky; top: 0`) ومنع التفاف أرقام الطلبات والـ SKU والأسعار والتواريخ (`.bw-nowrap`).
- **تطبيق على تقرير الطلبات (`resources/views/reports/admin/orders.blade.php`)**:
  - استبدال القيم الخام (`new`, `unpaid`, `delivered`) بـ `<x-status-badge>` وتنسيق التاريخ بتوقيت `Asia/Hebron` واستخدام `<x-data-table>`.

## 2. الملفات المعدلة
- `resources/views/components/status-badge.blade.php` (جديد)
- `resources/views/components/data-table.blade.php` (جديد)
- `resources/css/admin.css`
- `resources/views/reports/admin/orders.blade.php`

## 3. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build`).
- `LocalizationAuditTest`: **5 passed (139 assertions)**.
