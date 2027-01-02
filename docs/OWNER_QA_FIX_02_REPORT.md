# تقرير تنفيذ OWNER QA FIX 02 — إصلاح جذري لنموذج المنتج الموحد (BLACK & WHITE)

**التاريخ:** 2026-12-31  
**المسار الفعلي للمشروع:** `D:\عطر`  
**القرار النهائي:** `GO FOR OWNER PRODUCT RETEST (ISOLATED)`  
*(ملاحظة أمان: لم يتم تعديل `.env` أو قاعدة البيانات الفعلية `black_white` أو مشروع `OSSIY`.)*

---

## 1. الأسباب الجذرية المثبتة بالأدلة

1. **اختفاء حقول CU03 على `127.0.0.1:9000`:**
   - فحص `.env` وأمر `mysql.exe` أثبت أن خادم `127.0.0.1:9000` كان يقرأ `.env` المتصل بقاعدة `black_white` (التي لم تُطبّق عليها هجرات CU03)، وبالتالي كانت `RequestSchema::hasColumn('product_variants', 'barcode')` و`RequestSchema::hasTable('classification_groups')` ترجع `false`.
   - تم الإبقاء على حواجز التوافق الآمنة وإضافة تنبيه واضح (`cu03.form.legacy_schema_notice`) عند الاتصال بمخطط قديم، مع ترقية القاعدة المعزولة `black_white_cu03_isolated_20261231` بتطبيق الهجرة الثانية `2027_01_01_000002_add_cu03_classifications_notes_related_and_imports`.

2. **تكرار النوتات العطرية وظهور مفاتيح `catalog.spec_labels.top_notes_*` كنص خام:**
   - كانت الحقول التسعة (`top_notes_{ar,en,he}`, `heart_notes_{ar,en,he}`, `base_notes_{ar,en,he}`) مدرجة داخل `Product::SPECIFICATION_FIELDS['perfume']`، مما جعل حلقة المواصفات العامة في `form.blade.php` تطبعها مرة ثانية بعد قسم الهرم العطري، مع غياب مفاتيحها في `lang/{ar,en,he}/catalog.php`.
   - **الإصلاح:** فصلها إلى `Product::FRAGRANCE_NOTE_FIELDS` مع الحفاظ على حفظها في `CatalogService::filterSpecifications('perfume', ...)`، وإضافة مفاتيح الترجمة في اللغات الثلاث.

3. **ظهور مواصفات العطر والبخور والبوكس معاً:**
   - كانت عناصر `[data-spec-group]` في `form.blade.php` تفتقر إلى سمة `hidden` والتبديل البرمجي عند تغيير `product_type`.
   - **الإصلاح:** إخفاء المجموعات غير المطابقة للنوع المختار بالـ HTML والـ JS (`syncProductType()`).

4. **غياب تعديل الأحجام وإضافة المخزون (`added_quantity`) في صفحة التعديل (`edit`):**
   - كان `[data-variant-builder]` محصوراً داخل `@if (! $product)`، ولم يكن `ProductRequest` و`CatalogService::updateProduct()` يقبلان مصفوفة `variants` أثناء التعديل.
   - **الإصلاح:** توحيد القسم للإنشاء والتعديل مع دعم `added_quantity` عبر `InventoryService::adjust` بمفتاح `stock_idempotency_key`، ودعم مسح الباركود بـ `N`، وإضافة حجم جديد، والحفظ عبر AJAX مع تحديث `version` دون إعادة تحميل الصفحة.

5. **تنسيق النموذج وقيمة `stock_display_mode` الافتراضية:**
   - إضافة الفئة `admin-catalog-form` للنموذج لترتيبه في أقسام واضحة متجاوبة (3 أعمدة سطح المكتب، عمود واحد للجوال).
   - تصحيح القيمة الافتراضية لـ `stock_display_mode` من `'default'` غير الصالحة إلى `'actual'` (أولى قيم `Product::STOCK_DISPLAY_MODES`).

---

## 2. جدول مطابقة الأعمدة الـ 31 (`Cu03ExcelContract`)

| # | عمود Excel | الحقل اليدوي (إنشاء / تعديل) | التحقق (`ProductRequest`) | مكان الحفظ | الاستيراد / التصدير | العرض العام |
|---|---|---|---|---|---|---|
| 1 | رمز المجموعة | `group_code` | `nullable\|string\|max:80\|unique:products` | `products.group_code` | مدعوم | مخفي (داخلي) |
| 2 | رقم المنتج SKU | `variants[i][sku]` | `required\|max:80\|distinct\|unique` | `product_variants.sku` | مدعوم | مخفي |
| 3 | الباركود | `variants[i][barcode]` (يدعم `N` للمسح) | `nullable\|max:100\|distinct\|unique` | `product_variants.barcode` | مدعوم | مخفي |
| 4 | الاسم العربي | `name_ar` | `required\|string\|max:200` | `products.name_ar` | مدعوم | ظاهر |
| 5 | English name | `name_en` | `required\|string\|max:200` | `products.name_en` | مدعوم | ظاهر |
| 6 | שם המוצר בעברית | `name_he` | `required\|string\|max:200` | `products.name_he` | مدعوم | ظاهر |
| 7 | العلامة التجارية | `brand_id` (+ إضافة سريعة AJAX) | `nullable\|exists:brands,id` | `products.brand_id` | مدعوم | ظاهر |
| 8 | القسم الرئيسي | `category_ids[]` | `nullable\|array` | `category_product` | مدعوم | ظاهر |
| 9 | الحجم | `variants[i][label_{en,ar,he}]` | `required\|string\|max:120` | `product_variants.label_*` | مدعوم | ظاهر |
| 10 | سعر التجزئة (₪) | `variants[i][retail_price]` (يدعم `N`) | `required\|regex:(N\|decimal)` | `retail_price_agorot` | مدعوم | ظاهر للتجزئة |
| 11 | سعر الجملة (₪) | `variants[i][wholesale_price]` (يدعم `N`) | `required\|regex:(N\|decimal)` | `wholesale_price_agorot` | مدعوم | ظاهر للتاجر فقط |
| 12 | الكمية المضافة | `stock_quantity` (إنشاء) / `added_quantity` (تعديل) | `nullable\|integer\|min:0` | `stock_quantity` + `InventoryMovement` | مدعوم | حالة التوفر |
| 13 | خصم التجزئة (%) | `variants[i][retail_discount]` | `nullable\|regex:(N\|decimal)` | `retail_discount_bps` | مدعوم | ظاهر للتجزئة |
| 14 | خصم الجملة (%) | `variants[i][wholesale_discount]` | `nullable\|regex:(N\|decimal)` | `wholesale_discount_bps` | مدعوم | ظاهر للتاجر فقط |
| 15-18 | تصنيف 1..4 | `classification_value_ids[]` (+ إضافة سريعة AJAX) | `nullable\|exists:classification_values,id` | `product_classification_value` | مدعوم | فلاتر وعرض |
| 19-27 | الافتتاحية / القلب / القاعدة (AR/EN/HE) | `specifications[{top,heart,base}_notes_{ar,en,he}]` (للعطر فقط) | `nullable\|string\|max:500` | `products.specifications` | مدعوم | ظاهر للعطر |
| 28-30 | وصف المنتج (AR/EN/HE) | `description_{ar,en,he}` | `nullable\|string\|max:10000` | `products.description_*` | مدعوم | ظاهر حسب اللغة |
| 31 | المنتجات المرتبطة (SKU) | `related_product_ids[]` (بحث AJAX + ترتيب) | `nullable\|exists:products,id` | `product_related_products` | مدعوم | ظاهر بأولوية يدوية |

---

## 3. نتائج الاختبارات والبناء والتحقق

- **بناء الأصول (`npm run build`):** `PASS` (`771ms`، Vite v7.3.8).
- **فحص تنسيق الكود (`vendor/bin/pint --test` على الملفات المعدلة):** `PASS`.
- **اختبار Service Worker / PWA (`node --test tests/pwa-cache.test.cjs`):** `2 passed, 0 failed` (`91.4ms`).
- **اختبار `OwnerQaFix02Test` (الإنشاء، التعديل، `20+60=80` مع idempotency، مسح الباركود بـ `N`، التصدير، العرض العام، الصلاحيات، الإضافة السريعة AJAX):** `3 passed, 0 failed` (45 assertions).
- **اختبار التدقيق اللغوي (`LocalizationAuditTest`):** `5 passed, 0 failed` (137 assertions).
- **الحزمة الكاملة (`php artisan test --compact` على SQLite `:memory:`):** `199 passed, 0 failed, 1 skipped (LocalPerfProbeTest), 2506 assertions` (`34.92s`).
- **قاعدة MariaDB المعزولة (`black_white_cu03_isolated_20261231`):** تم تطبيق الهجرة `2027_01_01_000002_add_cu03_classifications_notes_related_and_imports` بنجاح (`1s DONE`).
- **ما لم يُنفذ آلياً:** لقطات متصفح حية على منفذ `9000` متصل بـ `black_white_cu03_isolated_20261231` (لأن `.env` بقي على `black_white` دون تعديل).

---

## 4. تشغيل خادم معزول لاختبار المالك اليدوي

لاختبار النظام يدوياً على القاعدة المعزولة `black_white_cu03_isolated_20261231` دون لمس `black_white`:

```powershell
$env:DB_DATABASE="black_white_cu03_isolated_20261231"
C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=9000
```
