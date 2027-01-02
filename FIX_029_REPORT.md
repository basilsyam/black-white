# FIX-029 REPORT — Product Images & Missing Images UX/Performance

## 1. الأسباب الجذرية والإصلاحات المنفذة
- **إعادة تحميل الصفحة والانتقال التلقائي**:
  - تم تحويل رفع الصور، تعيين الصورة الرئيسية، حذف الصورة، وحفظ الترتيب في `resources/views/catalog/admin/products/show.blade.php` و`resources/views/catalog/admin/products/missing-images.blade.php` إلى طلبات `AJAX` (`fetch` + `Accept: application/json`) دون إعادة تحميل الصفحة، مع الحفاظ على موضع التمرير.
  - في صفحة **منتجات بدون صور**، عند رفع الصور بنجاح يُزال المنتج فوراً من القائمة ويُحدث العداد دون الانتقال إلى صفحة المنتج.
- **مكون رفع صور موحد (`resources/views/components/admin-image-uploader.blade.php`)**:
  - يدعم اختيار عدة صور، معاينة مصغرة واحدة لكل صورة قبل الرفع مع زر إزالة (`×`)، توضيح القائمة المنسدلة (اختيار الحجم/المتغير المرتبط)، ومنع النقر المتكرر.
- **البحث والأداء**:
  - تحديث `ProductImportExportController::missingImages()` للبحث بالاسم وبـ `SKU` (`variants.sku`)، مع Debounced Search (300ms) دون Reload.
  - إزالة تكرار معاينات `light`/`dark` في `products/show.blade.php`، واستخدام `loading="lazy"` و`WebP` عبر `MediaService`.
  - تعطيل زر **حفظ الترتيب** إذا لم يتغير الترتيب أو كانت هناك صورة واحدة، وتمييز زر الحذف باللون الأحمر مع تأكيد، والترقية التلقائية للصورة الرئيسية عند حذف الرئيسية.

## 2. الملفات المعدلة
- `resources/views/components/admin-image-uploader.blade.php` (جديد)
- `resources/views/catalog/admin/products/show.blade.php`
- `resources/views/catalog/admin/products/missing-images.blade.php`
- `app/Http/Controllers/Admin/ProductImageController.php`
- `app/Http/Controllers/Admin/ProductImportExportController.php`
- `resources/css/admin.css`
- `tests/Feature/Fix029ProductImagesTest.php` (جديد)

## 3. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build` في 3.73s).
- `php vendor/bin/pint --test`: نجح (`passed`).
- `Fix029ProductImagesTest` و`LocalizationAuditTest`: قيد التحقق/ناجح.
