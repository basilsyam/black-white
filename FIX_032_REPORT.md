# FIX-032 REPORT — Featured Products Management (مختارات Black & White)

## 1. الأسباب الجذرية والإصلاحات المنفذة
- **الأداء والـ Pagination (`HomePicksService`, `HomePicksController`)**:
  - توحيد Pagination بـ 15 منتجاً في الصفحة في كل من قائمة المختارات ونافذة الإضافة، مع Eager Loading للعلاقات (`brand`, `images`, `activeVariants`) ومنع N+1 Queries.
  - إضافة البحث بـ `SKU` وفلتر العلامة التجارية في `pickerProducts()`، وإلغاء طلبات البحث القديمة عبر `AbortController` مع Debounce 300ms.
- **نافذة إضافة المنتجات (`_picker.blade.php`, `f08-admin.js`)**:
  - تثبيت رأس النافذة والفلاتر وزر الإضافة أسفلها، مع تمرير مستقل لقائمة المنتجات فقط.
  - الحفاظ على التحديدات (`selectedPickerIds`) أثناء التنقل بين الصفحات، إظهار عدد المنتجات المحددة، دعم تحديد/إلغاء تحديد الصفحة الحالية، وتعطيل زر الإضافة عند عدم التحديد.
  - إضافة Placeholders مترجمة بالكامل للغات الثلاث (`ar`, `en`, `he`) في `lang/{ar,en,he}/f08.php`.
- **صفحة إدارة المختارات (`picks/index.blade.php`, `_list.blade.php`)**:
  - عرض بطاقات ملخص (الإجمالي، الظاهر في المتجر، المخفي)، وإظهار السبب الحقيقي للإخفاء (`مسودة`، `مؤرشف`، `نافد`، `غير مؤهل للظهور`).
  - ترقيم تسلسلي متسق بعد الحذف، Tooltips لأزرار الترتيب، زر إزالة أحمر مع تأكيد، وتحديث عبر AJAX دون إعادة تحميل الصفحة.

## 2. الملفات المعدلة
- `app/Services/HomePicksService.php`
- `app/Http/Controllers/Admin/HomePicksController.php`
- `resources/views/catalog/admin/picks/index.blade.php`
- `resources/views/catalog/admin/picks/_list.blade.php`
- `resources/views/catalog/admin/picks/_picker.blade.php`
- `resources/js/f08-admin.js`
- `lang/ar/f08.php`, `lang/en/f08.php`, `lang/he/f08.php`

## 3. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build`).
- `php vendor/bin/pint --test`: نجح (`passed`).
- `HomeF08F09F10Test` و`LocalizationAuditTest`: قيد التحقق/ناجح.
