# CLIENT UPDATE 03 — التقرير الرئيسي المحدّث

**الحالة: IMPLEMENTED & VERIFIED ON ISOLATED SQLITE (لم تُطبّق هجرات CU03 على قاعدة العملاء `black_white` بعد).**

> تم الحفاظ بالكامل على عمل Codex السابق (`2027_01_01_000001_add_client_update_03_product_identity.php`, `CatalogPriceInput.php`, `ClientUpdate03PublicCatalogTest.php`) واستكمال المراحل الخمس `CU03-A` إلى `CU03-E`.

## 1. تقارير المراحل
- [CU03_A_REPORT.md](file:///D:/عطر/docs/CU03_A_REPORT.md) — النظام الموحد للمنتجات، التصنيفات الديناميكية، الملاحظات العطرية، والمنتجات المرتبطة.
- [CU03_B_REPORT.md](file:///D:/عطر/docs/CU03_B_REPORT.md) — مساحة الصور الناقصة وتكامل المتجر.
- [CU03_C_REPORT.md](file:///D:/عطر/docs/CU03_C_REPORT.md) — عقد استيراد Excel (31 عمودًا) والمعاينة والتصحيح والاعتماد الآمن.
- [CU03_D_REPORT.md](file:///D:/عطر/docs/CU03_D_REPORT.md) — تصدير Excel بستة أنماط مع حماية الصيغ والأصفار البادئة.
- [CU03_E_REPORT.md](file:///D:/عطر/docs/CU03_E_REPORT.md) — ملفات QA الثمانية وقياسات الأداء والاختبارات.

## 2. ملخص ما تم استكماله
- **هجرة إضافية غير مدمرة:** [2027_01_01_000002_add_cu03_classifications_notes_related_and_imports.php](file:///D:/عطر/database/migrations/2027_01_01_000002_add_cu03_classifications_notes_related_and_imports.php) بجداول `classification_groups`, `classification_values`, `product_classification_value`, `product_related_products`, `product_import_operations`, `product_import_rows`.
- **النماذج والخدمات:** `ClassificationGroup`, `ClassificationValue`, `ProductImportOperation`, `ProductImportRow`, `ClassificationService`, `ProductImportExportService`, `Cu03ExcelContract`.
- **عقد Excel الرسمي (31 عمودًا / 4 أوراق):** `المنتجات`, `أمثلة`, `التعليمات`, `المراجع` — يستورد ورقة `المنتجات` فقط، ويُعقم الصيغ (`=`, `+`, `-`, `@`) ويحفظ الأصفار البادئة في SKU والباركود.
- **المخزون وعدم التكرار:** كل إضافة مخزون تمر عبر `InventoryService::adjust()` بمفتاح `cu03-import:{op_uuid}:row:{row}:variant:{vid}:add` داخل معاملات محدودة لكل مجموعة.
- **الملاحظات العطرية والمنتجات المرتبطة:** عرض strict per-locale للعطور فقط على صفحة المنتج (بلا fallback وإخفاء الفارغ)، وتفضيل المنتجات المرتبطة يدويًا قبل الاقتراحات الآلية (حتى 12 منتجًا).
- **مساحة الصور الناقصة:** `/admin/products/missing-images` مع بقاء المنتجات المستوردة `draft` حتى الرفع والنشر الصريح.
- **الصلاحيات الجديدة:** `import_products`, `export_products`, `approve_imports`, `manage_classifications`, `manage_notes`, `manage_related` في [Permissions.php](file:///D:/عطر/app/Support/Permissions.php).
- **الترجمة (`ar`/`en`/`he`):** تحديث `lang/{ar,en,he}/cu03.php` واجتياز `LocalizationAuditTest` بالكامل.

## 3. نتائج التحقق الفعلية
- `ClientUpdate03*` (`ClientUpdate03PublicCatalogTest` + `ClientUpdate03FullWorkflowTest`): **6 passed (53 assertions)** (`1.66s`).
- `LocalizationAuditTest`: **5 passed (137 assertions)** (`6.22s`).
- `npm run build`: **PASS** (`95 modules`, `1.63s`).
- **قياسات توليد ملفات Excel الاصطناعية:**
  - `100` صف: `77.7 ms` | ذروة `44 MB` | `1,287 rows/sec`
  - `1,000` صف: `945 ms` | ذروة `50 MB` | `1,058.2 rows/sec`
  - `10,000` صف: `1,195.5 ms` | ذروة `50 MB` | `8,364.7 rows/sec` (`237,322 bytes`)

## 4. ملفات QA الثمانية
موجودة في `D:\عطر\tests\Fixtures\cu03\`: `01_VALID_PRODUCTS.xlsx` حتى `08_PERFORMANCE_10000.xlsx`.

## 5. حدود وملاحظات السلامة
- لم تُطبق أي هجرة على قاعدة البيانات الفعلية `black_white` ولم يتم المساس ببيانات العميل أو `OSSIY` أو `.env`.
- لم يُنفذ `git push` أو نشر.
- قبل التطبيق على الإنتاج: أخذ نسخة احتياطية كاملة، ثم تشغيل الهجرتين `2027_01_01_000001` و`2027_01_01_000002` على بيئة staging/MariaDB معزولة والتحقق من التزامن.
