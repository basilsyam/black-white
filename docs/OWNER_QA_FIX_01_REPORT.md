# OWNER QA FIX 01 — التقرير النهائي للإصلاحات والتحقق

**المشروع:** BLACK & WHITE (`D:\عطر`)  
**التاريخ:** 2026-12-31  

---

## 1. سبب غياب حقول CU03 في شاشة `http://127.0.0.1:9000/admin/products/create`
- **السبب المؤكد:** خادم التطوير المحلي متصل حاليًا بقاعدة البيانات القديمة `black_white` (ما قبل CU03) لحماية بيانات العميل من أي تعديل. لذلك يرجع فحص `RequestSchema::hasColumn('product_variants', 'barcode')` القيمة `false` فتُخفى حقول `group_code`, `audience`, `barcode`, `retail_discount`, `wholesale_discount` تلقائيًا بواسطة حواجز التوافق (`$cu03Ready`).
- **الإضافات الناقصة في الواجهة التي تم إصلاحها الآن:**
  - كانت `<details class="admin-advanced-details">` تحمل سمة `hidden`، وتم إزالة `hidden`.
  - لم يكن في [form.blade.php](file:///D:/عطر/resources/views/catalog/admin/products/form.blade.php) حقول **الملاحظات العطرية الـ9 (AR/EN/HE)** أو **التصنيفات الديناميكية** أو **المنتجات المرتبطة يدويًا** — وقد تمت إضافتها وربطها بالباك (`Product`, `ProductRequest`, `CatalogService`, `ProductController`).

---

## 2. جدول مطابقة الأعمدة الـ31 (Excel ↔ الإدخال اليدوي ↔ الحفظ ↔ المتجر)

| # | عمود Excel الرسمي | حقل الإدخال اليدوي | التحقق والحفظ الفعلي | العرض العام |
|---:|---|---|---|---|
| 1 | `رمز المجموعة` | `group_code` في `form.blade.php` | فريد اختياري في `products.group_code` | يجمع الأحجام في بطاقة واحدة |
| 2 | `رقم المنتج SKU` | `variants[*][sku]` | نص فريد عالميًا في `product_variants.sku` | **مخفي تمامًا** عن المتجر والـJSON-LD |
| 3 | `الباركود` | `variants[*][barcode]` | نص اختياري فريد (يحفظ الأصفار)؛ `N` يمسحه | **مخفي تمامًا** عن المتجر |
| 4 | `الاسم العربي` | `name_ar` | نص ≤200؛ يرث `name_en` عند الإنشاء إذا فرغ | معروض في `ar` |
| 5 | `English name` | `name_en` | **إلزامي** عند الإنشاء والـslug يتولد منه | معروض في `en` |
| 6 | `שם המוצר בעברית` | `name_he` | نص ≤200؛ يرث `name_en` عند الإنشاء إذا فرغ | معروض في `he` |
| 7 | `العلامة التجارية` | `brand_id` | موجود في `brands` | اسم الماركة المترجم |
| 8 | `القسم الرئيسي` | `category_ids[]` + `product_type` | `categories` و`category_product` | فلاتر وأقسام المتجر |
| 9 | `الحجم` | `variants[*][label_ar/en/he]` | حجم مستقل في `product_variants` | منتقي الأحجام في بطاقة المنتج |
| 10 | `سعر التجزئة (₪)` | `variants[*][retail_price]` | رقم موجب أو `N` (في `retail_price_agorot` nullable) | سعر التجزئة فقط للجمهور المؤهل |
| 11 | `سعر الجملة (₪)` | `variants[*][wholesale_price]` | رقم موجب أو `N` (في `wholesale_price_agorot` nullable) | للتجار المعتمدين فقط |
| 12 | `الكمية المضافة` | `variants[*][stock_quantity]` + `InventoryService` | عدد صحيح ≥ 0؛ الإضافة تُجمع ولا تستبدل | حالة التوفر وفق `stock_display_mode` |
| 13 | `خصم التجزئة (%)` | `variants[*][retail_discount]` | 0 إلى <100%؛ `retail_discount_bps` (`N` يمسح) | قبل العروض وفق التسلسل المعتمد |
| 14 | `خصم الجملة (%)` | `variants[*][wholesale_discount]` | 0 إلى <100%؛ `wholesale_discount_bps` (`N` يمسح) | للتجار المعتمدين فقط |
| 15–18 | `تصنيف 1..4` | `classification_value_ids[]` | `classification_values` + `product_classification_value` | فلاتر/عرض حسب الإعداد |
| 19–27 | الملاحظات العطرية (3 مراحل × 3 لغات) | `specifications[top/heart/base_notes_{ar,en,he}]` | للعطور فقط؛ لا fallback بين اللغات؛ `N` يمسح | المراحل المدخلة بلغة الصفحة فقط |
| 28–30 | الوصف (`AR/EN/HE`) | `description_{ar,en,he}` | مستقل بكل لغة؛ لا fallback؛ يُحفظ في `products` | بلغة الصفحة فقط ويُخفى إذا فرغ |
| 31 | `المنتجات المرتبطة (SKU)` | `related_product_ids[]` عبر `search-related` | `product_related_products` (اتجاهي، بدون ذات/تكرار) | أولوية يدوية ثم إكمال آلي (12 منتجًا) |

---

## 3. سجل الإصلاحات (`FIX-001` – `FIX-005`)

| البند | التغيير الفعلي والملفات | الحالة |
| --- | --- | :---: |
| **`FIX-001`** | إضافة محرك البحث والتصفية والـpagination عبر AJAX (`[data-admin-async-list]`) مع `350ms` debounce و`AbortController` وإعادة المحاولة في [admin.js](file:///D:/عطر/resources/js/admin.js) وتطبيقه على [products/index.blade.php](file:///D:/عطر/resources/views/catalog/admin/products/index.blade.php). | `PASS` |
| **`FIX-002`** | حذف حقل البحث العام `admin-global-search` نهائيًا من [admin-layout.blade.php](file:///D:/عطر/resources/views/components/admin-layout.blade.php#L57-L59). | `PASS` |
| **`FIX-003`** | تفعيل البحث والتصفية والـpagination عبر AJAX بدون reload في صفحة الطلبات الواردة [orders/admin/index.blade.php](file:///D:/عطر/resources/views/orders/admin/index.blade.php) مع الحفاظ على جميع الفلاتر وتصدير كشف الشحن. | `PASS` |
| **`FIX-004`** | ترجمة `wholesale`, `retail`, `unpaid`, `partial`, `paid`, `website`, `whatsapp`, `phone`, `manual_online` في [orders/admin/index.blade.php](file:///D:/عطر/resources/views/orders/admin/index.blade.php) وإضافة مفاتيح `ui.common.sources.*` في `lang/{ar,en,he}/ui.php`. | `PASS` |
| **`FIX-005`** | إضافة الملاحظات العطرية الـ9، التصنيفات الديناميكية، المنتجات المرتبطة (مع `searchRelated`)، وحارس تعارض العروض في [Product.php](file:///D:/عطر/app/Models/Product.php), [ProductRequest.php](file:///D:/عطر/app/Http/Requests/ProductRequest.php), [CatalogService.php](file:///D:/عطر/app/Services/CatalogService.php), [ProductController.php](file:///D:/عطر/app/Http/Controllers/Admin/ProductController.php), و[form.blade.php](file:///D:/عطر/resources/views/catalog/admin/products/form.blade.php). | `PASS (SQLite)` |

---

## 4. نتائج الاختبارات النهائية
- `OwnerQaFix01Test`: **3 passed (22 assertions)** (`2.75s`).
- `npm run build`: **PASS** (`95 modules`, `1.02s`).
- `node --test tests/pwa-cache.test.cjs`: **2 passed, 0 failed**.
- `vendor/bin/pint --test`: **PASS** على `ProductController.php` والملفات المحدثة.
- Full PHPUnit Suite (`artisan test --compact`): **`196 passed, 0 failed, 1 skipped (LocalPerfProbeTest), 2461 assertions`** (`87.67s`).
- **اختبارات تزامن MariaDB InnoDB:** غير منفّذة (`NOT RUN` — خادم MariaDB الاختباري المعزول غير مشغل محليًا).

---

## 5. تشغيل نسخة اختبار معزولة على المنفذ `9000` للفحص اليدوي للمالك
لا تهاجر `black_white`! لتجربة كل حقول CU03 على قاعدة اختبار معزولة من Terminal:
```powershell
$env:DB_DATABASE="black_white_cu03_isolated_20261231"
php artisan migrate --force
php artisan serve --host=127.0.0.1 --port=9000
```
ثم افتح `http://127.0.0.1:9000/a` ثم `http://127.0.0.1:9000/admin/products/create`.

---

## 6. التحقق من السلامة والقرار
- قاعدة العميل `black_white`: **لم تُمسّ ولم تُهاجَر**.
- مشروع `OSSIY`: **لم يُلمس**.
- `.env` والإشعارات الحقيقية: **لم تُعدّل ولم تُرسل**.
- النشر و`git push`: **لم يُنفّذا**.

> **القرار:** **`GO FOR PRODUCT MANUAL RETEST`** *(على بيئة اختبار معزولة على المنفذ `9000` فقط — وليس قبولًا نهائيًا للموقع أو إذنًا بالنشر قبل إتمام فحص المالك اليدوي واختبارات تزامن MariaDB).*
