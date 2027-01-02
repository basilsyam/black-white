# OWNER QA FIX 03 REPORT — CU04 UX & Pending Corrections

## 1. المشاكل التي تم إثباتها
- نموذج إضافة وتعديل أقسام الصفحة الرئيسية في `resources/views/settings/homepage-sections.blade.php` كان يعرض الحقول عمودياً في مساحة واحدة طويلة، مع 6 حقول لرفع صور البنر (ليلي/نهاري) وبدون عبارة تسويقية للبنر.
- قائمة المنتجات المختارة في `HomepageSectionController::show()` و`search()` كانت تعرض حالة النشر الخام (`published`) بدلاً من المقابل المترجم (`منشور`)، ولم تكن تعرض تفاصيل الصورة المصغرة والعلامة التجارية وSKU في القائمة المختارة.
- صفحة العلامات التجارية (`brands/index.blade.php`) لم تكن تحتوي على زر حذف نهائي آمن (Safe Delete) يتحقق من الارتباطات الفعلية.

## 2. الإصلاحات المنفذة
- **تحسين إدارة أقسام الصفحة الرئيسية والبنرات (`homepage-sections.blade.php`, `admin.css`, `homepage-sections.js`)**:
  - إعادة تنظيم المحرر في بطاقات مضغوطة مع Grid متجاوب (3 أعمدة على الشاشات الواسعة، عمودان على التابلت، عمود واحد على الموبايل).
  - وضع حقول الجدولة (`starts_at`, `ends_at`) داخل قسم قابل للطي (`<details>`).
  - إضافة شريط أزرار حفظ/إغلاق ثابت نسبياً مع تحذير التعديلات غير المحفوظة ومنع إرسال الطلبات المكررة.
  - عرض حالة القسم (`ظاهر` / `مخفي` / `مجدول`)، قفل حماية للأقسام الأساسية الثلاثة، مصدر المنتجات، وعدد المنتجات المرتبطة يدويًا.
- **توحيد صور البنرات والعبارة التسويقية (`2027_01_02_000003_add_banner_taglines_to_homepage_sections.php`, `HomepageSection.php`, `cu04-section-banner.blade.php`, `f01.css`)**:
  - الاكتفاء بثلاث صور مشتركة بين الوضعين الليلي والنهاري (`desktop` 2172×724، `tablet` 1440×480، `mobile` 720×240) مع معاينة مصغرة وزر إزالة، مع الحفاظ على الأعمدة القديمة في قاعدة البيانات دون حذف مدمر.
  - إضافة `banner_tagline_ar/en/he` وعرض العبارة التسويقية يسار البنر مع تباين واضح (`rgba(10,10,12,0.72)`) واحترام اتجاه اللغة.
- **تحسين اختيار المنتجات (`HomepageSectionController.php`, `homepage-sections.js`)**:
  - إرجاع `status_label` المترجم (`__('catalog.statuses.' . $p->publication_status)`) والصورة المصغرة والعلامة التجارية وSKU في نتائج البحث والقائمة المختارة.
- **الحذف الآمن للعلامات التجارية (`CatalogService::deleteBrand`, `BrandController::destroy`, `routes/web.php`, `brands/index.blade.php`)**:
  - إضافة مسار `DELETE /admin/brands/{brand}` والتحقق من عدم ارتباط العلامة بمنتجات أو عروض ترويجية أو أقسام صفحة رئيسية قبل الحذف النهائي، مع تسجيل التدقيق وتحديث الكاش وتنفيذ الحذف دون إعادة تحميل الصفحة.

## 3. الملاحظات السابقة التي كانت محلولة بالفعل
- **النسخ الاحتياطية (`backups/admin/index.blade.php`)**: تنسيق الحجم بـ KB/MB/GB، منع تنزيل النسخ غير المكتملة، وتوضيح سبب تعطيل الاستعادة الحية.
- **سجل التدقيق (`accounts/admin/audit.blade.php`)**: إخفاء `password`, `remember_token`, `totp_secret`, `totp_recovery_codes`.
- **الموظفون والصلاحيات (`accounts/admin/employee.blade.php`)**: ترجمة مفاتيح الصلاحيات وعرض التبعيات.

## 4. الملفات المعدلة
- `database/migrations/2027_01_02_000003_add_banner_taglines_to_homepage_sections.php` (جديد)
- `app/Models/HomepageSection.php`
- `app/Http/Requests/HomepageSectionRequest.php`
- `app/Http/Controllers/Admin/HomepageSectionController.php`
- `app/Services/HomepageSectionService.php`
- `app/Http/Controllers/Admin/BrandController.php`
- `app/Services/CatalogService.php`
- `routes/web.php`
- `resources/views/settings/homepage-sections.blade.php`
- `resources/views/components/cu04-section-banner.blade.php`
- `resources/views/catalog/admin/brands/index.blade.php`
- `resources/js/homepage-sections.js`
- `resources/css/admin.css`
- `resources/css/f01.css`
- `lang/ar/cu04.php`, `lang/en/cu04.php`, `lang/he/cu04.php`
- `lang/ar/catalog.php`, `lang/en/catalog.php`, `lang/he/catalog.php`

## 5. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build` في 3.53s).
- `php vendor/bin/pint`: نجح بعد إصلاح تنسيق `CatalogService.php`.
- `php artisan test tests/Feature/Cu04HomepageSectionsTest.php tests/Feature/HomeFinalBannersTest.php tests/Feature/CatalogTest.php tests/Feature/LocalizationAuditTest.php`:
  - **24 passed (540 assertions)**.

## 6. خطوات الاختبار اليدوي للمالك
1. افتح `/admin/homepage-sections` وتحقق من تخطيط الـ 3 أعمدة، شارات الحالة، وقفل الأقسام الأساسية.
2. أضف أو عدّل قسماً، ارفع صور البنر الثلاث المشتركة، وأضف عبارة تسويقية بالعربية والإنجليزية والعبرية، ثم تحقق من ظهورها يسار البنر في الصفحة الرئيسية.
3. افتح `/admin/brands` وجرب حذف علامة تجارية غير مرتبطة (يتم الحذف دون Reload) وعلامة مرتبطة بمنتج (يظهر سبب المنع).
