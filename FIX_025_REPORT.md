# FIX-025 REPORT — Final Excel Export Corrections

## 1. الأسباب الجذرية
1. **تعليق مؤشر التنزيل (`admin.js` vs `index.blade.php`)**:
   - في `resources/js/admin.js`، كان مستمع `submit` العام يضيف تلقائياً `is-pending`, `aria-busy="true"`, `disabled = true`, و`dataset.submitting = "true"` على كل نموذج `POST`. وبما أن نموذج التصدير يستخدم `fetch()` + `Blob`، فإن `finally` لم يكن يزيل `is-pending` أو `aria-busy` أو `dataset.submitting`، فكان الزر يبقى في حالة تحميل رغم نزول الملف.
2. **ورقة المراجع (`ProductImportExportService::buildWorkbook`)**:
   - كانت لا تزال تحتوي على عمود `Classifications (Group: Value)` القديم بدلاً من عرض الفئات الأب/الابن وأقسام العرض اليدوية.
3. **ترتيب الفئات وعلاقات الأقسام (`ProductImportExportController::export` & `ProductImportExportService::buildWorkbook`)**:
   - تم ترتيب `categories` حتمياً بـ `sortBy('id')` وتحميل `categories.parent` مسبقاً لمنع N+1.
   - تصفية `homeSections` على `whereNull('system_key')` و`in_array($s->source, ['manual', 'mixed'], true)` مع `unique()` لمنع التكرار أو تصدير الأقسام التلقائية/الأساسية.

## 2. الملفات المعدلة
- `resources/js/admin.js` (دعم `data-no-pending`)
- `resources/views/catalog/admin/import-export/index.blade.php` (إضافة `data-no-pending` وتنظيف `is-pending`, `aria-busy`, `dataset.submitting` في `finally`)
- `app/Http/Controllers/Admin/ProductImportExportController.php` (تحميل `categories.parent`)
- `app/Services/ProductImportExportService.php` (إصلاح تصدير الفئات، أقسام العرض، تعريب ورقة التعليمات، وتحديث ورقة المراجع بالعلامات التجارية والفئات وأقسام العرض اليدوية بدون `Classifications`)
- `tests/Feature/Fix025ExcelExportAcceptanceTest.php` (اختبار قبول شامل)

## 3. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build` في 2.93s).
- `php vendor/bin/pint`: نجح (`passed`).
- `php artisan test tests/Feature/Fix025ExcelExportAcceptanceTest.php tests/Feature/ClientUpdate03FullWorkflowTest.php tests/Feature/Cu04HomepageSectionsTest.php tests/Feature/LocalizationAuditTest.php`: ناجح.
