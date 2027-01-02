# تقرير تنفيذ OWNER QA FIX 04 — توحيد الفئات والتصنيفات وتحسين تجربة المنتج (FIX-010 + FIX-011)

**التاريخ:** 2026-12-31  
**المسار الفعلي للمشروع:** `D:\عطر`

---

## 1. التعديلات المنفذة

1. **توحيد الفئات والتصنيفات (`FIX-011`):**
   - إزالة رابط التصنيفات الديناميكية المكرر من القائمة الجانبية في `resources/views/components/admin-nav.blade.php`.
   - دمج إدارة مجموعات وقيم التصنيفات الديناميكية داخل صفحة الفئات المركزية في `app/Http/Controllers/Admin/CategoryController.php` و`resources/views/catalog/admin/categories/index.blade.php` مع الحفاظ على المسارات والصلاحيات الحالية وعدم حذف أي جداول أو بيانات قديمة.
   - إزالة حقل `فئة العطر` المنفصل (`perfume_gender`) وأزرار إنشاء التصنيفات من نموذج المنتج (`resources/views/catalog/admin/products/form.blade.php`) والاكتفاء باختيار الفئات والتصنيفات الموجودة.

2. **تحسين صفحة المنتج (`FIX-010`):**
   - إضافة مفاتيح `catalog.stock_display_modes.*` (`actual`, `custom`, `available_label`, `limited`, `hidden`) في `lang/{ar,en,he}/catalog.php`.
   - جعل شارة `منتج أصلي` (`is_original`) غير محددة افتراضياً عند إنشاء منتج جديد، مع بقاء الحالة الافتراضية للمنتج الجديد `draft`.
   - الحفاظ على تنسيق البطاقات وزر الحفظ الثابت ومنع التكرار.

---

## 2. نتائج الاختبارات والبناء المرصودة

- **`npm run build`:** `PASS` (`3.67s`).
- **`vendor/bin/pint --test app/Http/Controllers/Admin/CategoryController.php`:** `PASS`.
- **`node --test tests/pwa-cache.test.cjs`:** `2 passed, 0 failed` (`277.57ms`).
- **`php artisan test --compact`:** `199 passed, 0 failed, 1 skipped (LocalPerfProbeTest), 2506 assertions` (`286.10s`).

---

## 3. ما لم يُنفذ

- لم يتم تنفيذ نشر أو `git push`.
- لم يتم تشغيل لقطات متصفح آلية جديدة بعد هذا التعديل؛ الخادم على `http://127.0.0.1:9000` جاهز للاختبار اليدوي من قِبل المالك.
