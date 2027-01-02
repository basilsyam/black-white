# FIX-027 REPORT — Product Import Mapping & Final UX Corrections

## 1. الأسباب الجذرية المثبتة
1. **تعيين `product_type` إلى `perfume` للبوكسات والبخور**:
   - لم يكن العقد يحتوي على عمود مستقل لنوع المنتج، فكان `ProductImportExportService::approveValidRows()` يعتمد على `inferProductType($category)` الذي يعود افتراضياً إلى `'perfume'`.
2. **فقدان ارتباط الماركة عند تراجع المعاملات أو الاختلافات**:
   - في `approveValidRows()`، إذا فشلت معاملة مجموعة بعد إنشاء ماركة، كانت `$brandsCache` تحتفظ بالماركة المتراجع عنها في الذاكرة. تم تحديث كتلة `catch` لإعادة تحميل `$brandsCache` و`$categoriesCache` من قاعدة البيانات، مع التحقق من عدم بقاء `$brand === null` عند وجود اسم ماركة غير فارغ.

## 2. الإصلاحات المنفذة
- **عمود `نوع المنتج` (العمود 33) في `Cu03ExcelContract.php` و`ProductImportExportService.php`**:
  - إضافة `'product_type' => 'نوع المنتج'` في نهاية العقد (33 عموداً) مع التوافق التام مع ملفات 31 و32 عموداً القديمة.
  - إضافة `Cu03ExcelContract::resolveProductType()` لدعم القيم العربية والإنجليزية والعبرية (`عطر/عطور/Perfume`, `بخور/Bakhoor`, `بوكس/بوكسات/Gift Box`, إلخ).
  - إلزام تحديد نوع المنتج للمنتجات الجديدة، والاحتفاظ بالنوع الحالي عند تركه فارغاً أثناء التعديل، وتصديره في العمود `AG` (`Perfume`, `Bakhoor`, `Gift Box`).
- **شاشة المراجعة (`show.blade.php`) والقالب**:
  - إظهار حقل `نوع المنتج` كقائمة منسدلة قابلة للتعديل قبل الاعتماد.
  - تصحيح تسمية حقل `الباركود` بدلاً من `SKU`، وتوسيع حقول الفئات (`12rem`)، واختصار تسمية `أقسام العرض`.
  - تحديث ورقة `أمثلة` و`التعليمات` و`المراجع` (الـ33 عموداً والأنواع المدعومة) وملفات اللغة `lang/{ar,en,he}/cu03.php`.

## 3. الملفات المعدلة
- `app/Support/Cu03ExcelContract.php`
- `app/Services/ProductImportExportService.php`
- `resources/views/catalog/admin/import-export/show.blade.php`
- `lang/ar/cu03.php`, `lang/en/cu03.php`, `lang/he/cu03.php`
- `tests/Feature/Fix027ImportMappingTest.php` (جديد)
- `tests/Feature/Fix026ImportValidationAndGroupTest.php`

## 4. نتائج الاختبارات الفعلية
- `Fix027ImportMappingTest`: يختبر استيراد `عطور`, `بخور`, `بوكس` مع إنشاء ماركة جديدة وربطها بالثلاثة، وتصدير `AG`، ورفض النوع غير المعروف، ودعم ملفات 32 عموداً القديمة وتصحيحها من شاشة المراجعة.
- `Fix026ImportValidationAndGroupTest`, `Fix025ExcelExportAcceptanceTest`, `LocalizationAuditTest`: ناجحة.
