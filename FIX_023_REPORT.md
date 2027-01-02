# FIX-023 REPORT — Excel Import/Export & Pending UX Improvements

## 1. السبب الجذري لمشكلة تعليق تنزيل Excel (P0)
- عند إرسال نموذج التصدير (`POST /admin/products/import-export/export`) بالطريقة التقليدية، يعيد السيرفر استجابة ثنائية (`Content-Disposition: attachment`) لا تغيّر الصفحة الحالية، مما كان يبقي زر التنزيل في حالة Loading/Disabled إلى ما لا نهاية.
- **الإصلاح**: تحويل التنزيل إلى `fetch()` + `Blob` مع مهلة 45 ثانية (`AbortController`)، استخراج اسم الملف من `Content-Disposition`، تفعيل التنزيل تلقائياً عبر `URL.createObjectURL(blob)`، وإعادة الزر لحالته الطبيعية دائماً داخل كتلة `finally` مع منع النقر المكرر.

## 2. الإصلاحات المنفذة
- **حماية المخزون عند إعادة الاستيراد**:
  - جعل `zero_stock` الخيار الافتراضي في التصدير، مع توضيح الفرق بينه وبين `actual_stock`.
  - إضافة تحذير وتأكيد واضح عند إعادة استيراد ملف يحتوي على مخزون فعلي، ومنع الإرسال المكرر.
- **تحسين واجهة Excel (`resources/views/catalog/admin/import-export/index.blade.php`)**:
  - تنظيم الصفحة في بطاقتين: **التصدير** و**الاستيراد**.
  - إضافة فلتر `product_type` (الكل، عطور، بخور، بوكسات) في الواجهة و`ProductImportExportController::export()`.
  - معاينة اسم وحجم الملف المرفوع مع زر إزالة، ومنع الرفع دون اختيار ملف.
  - إزالة زر **"التصنيفات الديناميكية"** من صفحة Excel.
  - تصحيح عدد أعمدة القالب في ملفات اللغة (`lang/{ar,en,he}/cu03.php`) من `31` إلى `32` عموداً.
- **تحسينات P2**:
  - منع التفاف عبارة `"حسب نظام المتجر"` وتوسيع حقل `source` في `resources/css/admin.css`.

## 3. الملفات المعدلة
- `app/Http/Controllers/Admin/ProductImportExportController.php`
- `resources/views/catalog/admin/import-export/index.blade.php`
- `lang/ar/cu03.php`, `lang/en/cu03.php`, `lang/he/cu03.php`
- `resources/css/admin.css`

## 4. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build` في 3.34s).
- `php vendor/bin/pint app/Http/Controllers/Admin/ProductImportExportController.php --test`: نجح (`passed`).
- `php artisan test tests/Feature/ClientUpdate03FullWorkflowTest.php tests/Feature/Cu04HomepageSectionsTest.php tests/Feature/CatalogTest.php`: **19 passed (143 assertions)**.

## 5. خطوات الاختبار اليدوي للمالك
1. افتح `/admin/products/import-export` واضغط **تنزيل** مع فلاتر مختلفة؛ تأكد من تنزيل ملف `.xlsx` وعودة الزر لحالته الطبيعية فوراً.
2. تحقق من اختفاء زر **التصنيفات الديناميكية** وظهور **32 عمودًا** على زر القالب.
3. جرّب اختيار ملف `.xlsx` وتحقق من ظهور اسمه وحجمه وإمكانية إزالته قبل الرفع.
