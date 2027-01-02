# CU03 — سجل الملاحظات والعيوب الموحد (Findings Register)

> مرتب حسب الخطورة والأولوية ليكون أساس البرومت التصحيحي الواحد القادم. لم يتم إصلاح أي بند في هذه المرحلة (QA فقط).

---

### `CU03-QA-001` — عدم تطابق رؤوس أعمدة XLSX الـ31 مع العقد الرسمي المختلط
- **الخطورة:** `Critical` | **الحالة:** `Confirmed`
- **النطاق:** Excel Import / Export / All 8 QA Fixtures
- **الدليل:** [Cu03ExcelContract.php](file:///D:/عطر/app/Support/Cu03ExcelContract.php#L61-L93) يعرّف رؤوسًا إنجليزية فقط (`Group Code`, `SKU`, `Barcode`, `Arabic Name`...) بدل الرؤوس الرسمية (`رمز المجموعة`, `رقم المنتج SKU`, `الباركود`, `الاسم العربي`, `English name`, `שם המוצר בעברית`...).
- **الأثر:** أي ملف من قالب المالك الرسمي `BW_Product_Import_Demo.xlsx` سيُرفض بخطأ `invalid_headers`.
- **أصغر إصلاح آمن:** تحديث `Cu03ExcelContract::HEADERS` لتطابق الرؤوس الرسمية حرفيًا (مع إمكانية قبول alias إنجليزي مؤقت إن أقرّ المالك) وإعادة توليد ملفات QA الثمانية.
- **هل يحتاج قرار مالك؟** لا (العقد الرسمي محدد مسبقًا).

### `CU03-QA-002` — نقص 6 جداول CU03 دائمة في `config/backup.php`
- **الخطورة:** `High` | **الحالة:** `Confirmed`
- **النطاق:** Backup & Restore
- **الدليل:** [config/backup.php](file:///D:/عطر/config/backup.php) لا يحتوي `classification_groups`, `classification_values`, `product_classification_value`, `product_related_products`, `product_import_operations`, `product_import_rows`.
- **الأثر:** أي نسخة احتياطية قبل/بعد الاستعادة ستفقد التصنيفات الديناميكية والمنتجات المرتبطة وسجلات الاستيراد ومفاتيح عدم التكرار.
- **أصغر إصلاح آمن:** إضافة الجداول الستة إلى `included_tables` بعد التحقق من وجودها (أو حراسة `Schema::hasTable`).

### `CU03-QA-003` — غياب روابط CU03 في القائمة الجانبية للإدارة
- **الخطورة:** `High` | **الحالة:** `Confirmed`
- **النطاق:** Admin/Sales UX
- **الدليل:** `resources/views/components/admin-nav.blade.php` لا يضم روابط `/admin/products/import-export` أو `/admin/products/missing-images`.
- **الأثر:** الموظف لا يستطيع الوصول إلى الشاشات الجديدة من لوحة التحكم.
- **أصغر إصلاح آمن:** إضافة الرابطين داخل `admin-nav.blade.php` محكومين بـ`@can(...)`.

### `CU03-QA-004` — بحث المنتجات في الإدارة لا يبحث في SKU أو الباركود أو الماركة
- **الخطورة:** `High` | **الحالة:** `Confirmed`
- **النطاق:** Admin Product Management
- **الدليل:** [ProductController.php](file:///D:/عطر/app/Http/Controllers/Admin/ProductController.php#L48-L55) يبحث فقط في `name_ar`, `name_en`, `name_he`, `internal_code`.
- **الأثر:** فشل شرط البحث الداخلي السريع بالباركود أو SKU أو اسم الماركة.
- **أصغر إصلاح آمن:** توسيع `where()` ليشمل `whereHas('variants', fn ($v) => ...)` (`sku`/`barcode`) و`whereHas('brand', ...)`.

### `CU03-QA-005` — شاشة معاينة الاستيراد تفتقر إلى التصحيح التفاعلي الفردي (Inline Edit + AJAX)
- **الخطورة:** `High` | **الحالة:** `Confirmed`
- **النطاق:** Excel Import Preview UI
- **الدليل:** [show.blade.php](file:///D:/عطر/resources/views/catalog/admin/import-export/show.blade.php) يعرض الجدول للقراءة فقط رغم وجود endpoint `PATCH rows/{row}` في الباك.
- **الأثر:** لا يستطيع الموظف تصحيح الصفوف الخاطئة داخل الموقع بدون Reload أو مقارنة `original` مقابل `database` مقابل `proposed`.
- **أصغر إصلاح آمن:** إضافة واجهة تحرير حقول موضعية + `fetch` AJAX يستدعي `admin.products.import-export.rows.update` ويحدّث العدادات دون إعادة تحميل.

### `CU03-QA-006` — غياب حقول الملاحظات العطرية والتصنيفات والمنتجات المرتبطة في نموذج المنتج اليدوي
- **الخطورة:** `High` | **الحالة:** `Confirmed`
- **النطاق:** Manual Product Form (`form.blade.php`)
- **الدليل:** لا توجد حقول `top/heart/base_notes_{ar,en,he}` أو اختيار `classification_values` أو منتقي `related_products` في `resources/views/catalog/admin/products/form.blade.php`.
- **الأثر:** الإدخال اليدوي وإدخال Excel لا يملكان نفس القدرات بالكامل.
- **أصغر إصلاح آمن:** إضافة أقسام اختيارية في `form.blade.php` وربط حفظها في `CatalogService`.

### `CU03-QA-007` — غياب منع تعارض العروض عند تغيير الجمهور وغياب تحذير `actual_stock` عند إعادة الاستيراد
- **الخطورة:** `High` | **الحالة:** `Confirmed`
- **النطاق:** Pricing / Offers / Stock Safety
- **الدليل:** لا يوجد فحص يمنع تغيير `audience`/السعر مع عرض نشط متعارض وإظهار رابط تعديله؛ ولا يضع `buildWorkbook('actual_stock')` تنبيهًا صريحًا يطلب تأكيد الموظف عند إعادة استيراد كمية فعلية.
- **الأثر:** خطر تضارب العروض أو مضاعفة المخزون بالخطأ عند إعادة استيراد تصدير المخزون الفعلي.
- **أصغر إصلاح آمن:** إضافة فحص تعارض العروض في `CatalogService`/`ProductImportExportService` + metadata/تحذير إلزامي مع تأكيد صريح لإعادة استيراد الكميات غير الصفرية.

### `CU03-QA-008` — غياب واجهة CRUD للتصنيفات الديناميكية وفلاترها في المتجر
- **الخطورة:** `Medium` | **الحالة:** `Confirmed`
- **النطاق:** Dynamic Classifications Admin + Storefront Filters
- **الدليل:** الخدمة `ClassificationService` موجودة، لكن لا توجد مسارات أو شاشات إدارة أو فلاتر كتالوج عامة مرتبطة بـ`classification_values`.
- **أصغر إصلاح آمن:** إضافة `ClassificationController` بسيط + ربط الفلاتر العامة بـ`storefrontQuery`.

### `CU03-QA-009` — نقص فلاتر التصدير في الواجهة والرفع المباشر داخل صفحة الصور الناقصة
- **الخطورة:** `Medium` | **الحالة:** `Confirmed`
- **النطاق:** Export UI & Bulk Missing Images UI
- **الدليل:** `import-export/index.blade.php` يصدّر الكل فقط دون حقول تصفية بالماركة/القسم/الجمهور/الحالة؛ `missing-images.blade.php` يحيل لصفحة المنتج بدل رفع الصورة من نفس الصفحة.
- **أصغر إصلاح آمن:** إضافة نموذج الفلاتر في `index.blade.php` وإضافة نموذج رفع AJAX خفيف في كل بطاقة بـ`missing-images.blade.php`.

### `CU03-QA-010` — اقتطاع التصنيفات لأكثر من 4 قيم عند التصدير
- **الخطورة:** `Medium` | **الحالة:** `Confirmed`
- **النطاق:** Excel Export Round-Trip
- **الدليل:** [ProductImportExportService.php](file:///D:/عطر/app/Services/ProductImportExportService.php#L585) يستخدم `->take(4)`.
- **الأثر:** أي منتج مرتبط بأكثر من 4 تصنيفات ديناميكية سيفقد القيم الإضافية في جولة التصدير.
- **أصغر إصلاح آمن:** إظهار تحذير صريح في التقرير أو دعم تخزين إضافي دون كسر عقد الـ31 عمودًا.

### `CU03-QA-011` — عدم تنفيذ اختبارات التزامن الحقيقية على MariaDB InnoDB
- **الخطورة:** `Critical (Gate)` | **الحالة:** `Blocked`
- **الدليل:** `phpunit.xml` يستخدم `SQLite :memory:` فقط ولم يُشغّل خادم MariaDB معزول للتزامن.
- **المطلوب:** تشغيل اختبارات تزامن بعمليات مستقلة على `black_white_cu03_isolated_20261231` قبل أي ترحيل أو نشر.

### `CU03-QA-012` — N+1 واستهلاك ذاكرة مرتفع في استيراد Excel الفعلي (`1,000 / 10,000` صف)
- **الخطورة:** `Medium` | **الحالة:** `Confirmed`
- **الدليل:** قياس E2E الفعلي أظهر `14,003` استعلام SQL عند اعتماد `1,000` صف (`24.9s`) بسبب استدعاء `Brand::withTrashed()->get()` و`Category::withTrashed()->get()` داخل الحلقة في [ProductImportExportService.php](file:///D:/عطر/app/Services/ProductImportExportService.php#L312-L313)، وذروة `254 MB` في `stageUpload()` لـ`10,000` صف.
- **أصغر إصلاح آمن:** تحميل الماركات والأقسام مرة واحدة قبل الحلقة + تحويل `approveValidRows` لدفعات HTTP/Queue قابلة للاستئناف (`chunk` 100–200 صف).
