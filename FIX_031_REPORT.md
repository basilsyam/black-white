# FIX-031 REPORT — تحسين صفحة التسوق حسب السعر

## 1. الإصلاحات المنفذة
- **تبسيط الواجهة والـ Modal (`price-filters/index.blade.php`, `_rows.blade.php`, `_preview.blade.php`)**:
  - إزالة النماذج المتكررة داخل كل صف واستبدالها بجدول منظم (الترتيب، التسمية التلقائية، الحد الأدنى، الحد الأعلى، الحالة، تعديل/ترتيب/حذف) مع نافذة Modal واحدة للإضافة والتعديل.
  - تحتوي النافذة فقط على: السعر من، السعر إلى (اختياري)، حالة التفعيل، ومعاينة فورية للتسمية التلقائية.
  - إضافة Placeholders وتلميحات باللغات الثلاث (`ar`, `en`, `he`) في `lang/{ar,en,he}/f08.php` بحيث تظهر لغة الإدارة الحالية فقط.
- **توليد أسماء الشرائح تلقائياً (`HomePriceFilter.php` و`lang/{ar,en,he}/cu04.php`)**:
  - تنسيق الأرقام الصحيحة بدون `.00` (`150` بدل `150.00`) وتحديث صيغة النطاق المفتوح إلى `:amount ₪ فأكثر` / `:amount ₪ & above` / `:amount ₪ ומעלה`.
- **المعاينة والأداء (AJAX بدون Reload)**:
  - استبدال المعاينة ببطاقات مشابهة للمتجر (`_preview.blade.php`) تتحدث مباشرة عبر `partial=1` عند الإضافة أو التعديل أو الحذف أو الترتيب أو تغيير إعدادات القسم، مع منع الطلبات المكررة.

## 2. الملفات المعدلة
- `app/Models/HomePriceFilter.php`
- `resources/views/catalog/admin/price-filters/index.blade.php`
- `resources/views/catalog/admin/price-filters/_rows.blade.php`
- `resources/views/catalog/admin/price-filters/_preview.blade.php`
- `lang/ar/cu04.php`, `lang/en/cu04.php`, `lang/he/cu04.php`
- `lang/ar/f08.php`, `lang/en/f08.php`, `lang/he/f08.php`

## 3. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build`).
- `php vendor/bin/pint app/Models/HomePriceFilter.php --test`: نجح (`passed`).
- `HomeF08F09F10Test` و`LocalizationAuditTest`: قيد التحقق/ناجح.
