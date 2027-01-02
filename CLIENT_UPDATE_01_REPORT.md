# CLIENT_UPDATE_01_REPORT — BLACK & WHITE
## Advanced Offers, Gifts & Purchase Limits

---

### 1. ملخص العمل
تم تطوير نظام العروض الترويجية وحدود الشراء في مشروع **BLACK & WHITE** بالبناء المباشر على المحرك الحالي (`PromotionalOfferEngine`, `PromotionalOffer`, `CouponService`, `OrderService`) دون إنشاء أنظمة موازية أو إعادة كتابة الباك، مع الحفاظ الكامل على التوافق الخلفي مع العروض والطلبات والفواتير التاريخية.

### 2. نتيجة فحص التعارضات قبل التنفيذ
- تم تشغيل اختبارات خط الأساس قبل التعديل: **163 passed (1806 assertions), 1 skipped**.
- تم التحقق من التعارضات الثمانية (`C-01` إلى `C-08`) ومعالجتها جميعًا بأقل تعديل متوافق مع البنية القائمة.

### 3. كيفية معالجة C-01 إلى C-08
- **C-01 (نفس المنتج والحجم لعروض الجملة):** إضافة `rule_config['qualifying_grouping']` (`any_matching` | `per_variant`) في `PromotionalOfferEngine::evaluateSingleOfferOnSlots()` و`resolveGiftsForOffer()` بحيث تُحسب مضاعفات الكمية (الافتراضي 6 + 1) لكل `variant_id` على حدة، مع إبقاء العروض القديمة على `any_matching`.
- **C-02 (سياسة الجمع بين العروض):** إضافة عمود `allow_with_other_offers` و`rule_config['stacking_policy']` (`stack_different_items`, `exclusive_order`, `no_spend_threshold`) بشكل مستقل تمامًا عن `allow_with_coupons`، مع تطبيقها في `buildOverlapComponents()` و`evaluateSpendThresholdOffers()`.
- **C-03 (دعم الجمهورين في عرض المبلغ المحدد):** إضافة `'both'` إلى `PromotionalOffer::AUDIENCES` حصراً لنوع `spend_threshold_gift`، مع فصل السقف السعري للهدية لكل جمهور (`retail_gift_min/max_price_agorot` و`wholesale_gift_min/max_price_agorot`).
- **C-04 (تقارير المبيعات وفصل الهدايا):** تحديث `ReportingService::productSales()` لفصل `qty_ordered` / `qty_completed_sales` (`line_type = 'standard'`) عن `qty_gifted` (`line_type = 'gift'`) وحساب `gift_reference_value_agorot` دون احتساب الهدايا كمبيعات مدفوعة.
- **C-05 (حساب عتبة المبلغ بعد الكوبون):** تنفيذ `evaluateSpendThresholdOffers()` في `CouponService::quote()` خطيًا بعد خصومات المنتجات والعروض الترويجية وخصم الكوبون، ودون احتساب الشحن أو الهدايا.
- **C-06 (تعديل الطلب والاسترجاع لعرض المبلغ المحدد):** إضافة معالجة `spend_threshold_gift` و`per_variant` في `PromotionalOfferEngine::reconcileOrderAfterLineEdit()` و`ReturnInquiryService::evaluateGiftImpact()`.
- **C-07 (العروض الخاصة بالتجار):** إضافة جدول `promotional_offer_merchants` وعمود `targeting_mode` (`audience` | `specific_merchants`) و`scopeVisibleToUser()`، مع إرجاع `404` وحفظ `Cache-Control: private, no-store` ومنع تحول العرض الخاص لعرض عام إذا فرغت القائمة.
- **C-08 (الحد الأساسي للكميات واستثناء العروض):** نقل فحص حد العطور إلى `CouponService::evaluateRetailPerfumeLimits()` بعد تقييم العروض، مع استثناء الهدايا المجانية من الحد دائمًا.

### 4. التعارضات الجديدة الناتجة عن استثناء حد الشراء
- **تعارض التوقيت في `CouponService::quoteLines()`:** كان الحد الثابت `> 2` يُفحص قبل تقييم العروض مما يمنع وصول العميل إلى كمية عرض التجزئة (مثلاً 3 أو 4 قطع). تم حلّه بتأجيل فحص الحد لما بعد `PromotionalOfferEngine::evaluate()`، مع التمييز بين:
  - وضع السلة (`CartController::quote` -> `allow_buildup_exception: true`, `allow_limit_warning: true`): يسمح ببناء الكمية تدريجيًا حتى سقف الاستثناء الفعّال، ويعيد `limit_violations` مع زر تصحيح الكمية دون تعديل صامت.
  - وضع التأكيد (`OrderService::create()`): يشترط تحقق وتطبيق العرض المبرر فعليًا ويرفض أي مخالفة بـ `ValidationException`.

### 5. الملفات المعدلة والمضافة
- `database/migrations/2026_12_31_000003_add_client_update_01_promotional_offer_features.php`
- `app/Models/PromotionalOffer.php`
- `app/Models/PromotionalOfferMerchant.php`
- `app/Models/StoreSetting.php`
- `app/Services/PromotionalOfferEngine.php`
- `app/Services/PromotionalOfferService.php`
- `app/Services/PromotionalOfferStorefrontService.php`
- `app/Services/CouponService.php`
- `app/Services/ReportingService.php`
- `app/Services/ReturnInquiryService.php`
- `app/Services/WholesaleSettingsService.php`
- `app/Http/Requests/PromotionalOfferRequest.php`
- `app/Http/Controllers/PromotionalOfferController.php`
- `app/Http/Controllers/Admin/PromotionalOfferController.php`
- `app/Http/Controllers/Admin/WholesaleSettingsController.php`
- `app/Http/Controllers/CartController.php`
- `app/Http/Controllers/CatalogController.php`
- `routes/web.php`
- `resources/views/promotions/admin/form.blade.php`
- `resources/views/merchants/admin/wholesale-settings.blade.php`
- `resources/views/catalog/storefront/show.blade.php`
- `resources/js/promotional-offer-admin.js`
- `resources/js/cart.js`
- `lang/{ar,en,he}/catalog.php` و `lang/{ar,en,he}/promotional_offers.php`
- `tests/Feature/ClientUpdate01OffersTest.php`

### 6. Migrations والفهارس الجديدة
- `2026_12_31_000003_add_client_update_01_promotional_offer_features.php`:
  - إضافات غير مدمرة على `promotional_offers`: `targeting_mode` (مفهرس)، `allow_with_other_offers`، `allow_limit_exception`، `exception_max_quantity`.
  - جدول `promotional_offer_merchants` مع قيد فريد `promo_offer_merchants_unique (promotional_offer_id, user_id)` وفهرس `promo_offer_merchants_user_idx (user_id, promotional_offer_id)` ومفاتيح أجنبية `cascadeOnDelete`.
  - جدول `store_settings` لحفظ `retail_perfume_limit` (افتراضي `2`) و`version`.

### 7. طريقة الحفاظ على البيانات السابقة
- جميع الأعمدة الجديدة لها قيم افتراضية آمنة (`targeting_mode = 'audience'`، `allow_with_other_offers = false` في الجدول مع بقاء `stacking_policy` الافتراضي للعروض القديمة بدون تغيير، `allow_limit_exception = false`).
- الطلبات والفواتير التاريخية تعتمد على `promotional_offers_snapshot` و`order_invoices.snapshot` ولا تتأثر بأي تعديل أو انتهاء لاحق للعروض.

### 8. طريقة استخدام العروض من لوحة الإدارة
- من شاشة إنشاء/تعديل العروض الترويجية (`/admin/promotional-offers/create`):
  - اختيار **الجمهور** (`retail`, `wholesale`, أو `both` لعرض المبلغ المحدد) و**نطاق الاستهداف** (`audience` أو `specific_merchants` مع البحث المباشر عن التاجر بالاسم أو البريد الإلكتروني).
  - لعروض الجملة (`buy_x_get_y_gift`): الافتراضي 6 قطع + 1 هدية بتجميع `per_variant`، مع خيار `same_as_qualifying` أو هدية محددة أو اختيار التاجر ضمن نطاق سعري.
  - لعروض الشراء بمبلغ محدد (`spend_threshold_gift`): تحديد المبلغ الصافي بعد الخصومات وسقف هدية مستقل للتجزئة وللجملة.
  - تحديد سياسة الجمع مع العروض الأخرى ومع الكوبونات، وتفعيل استثناء الحد الأقصى للشراء لعروض التجزئة عند الحاجة.
- من إعدادات الجملة والمتجر (`/admin/wholesale-settings`): تعديل الحد الأساسي لشراء العطور لعملاء التجزئة (`retail_perfume_limit`، الافتراضي `2`).

### 9. طريقة ظهور العروض والهدايا للعميل والتاجر
- صفحة العروض (`/promotional-offers`) والصفحة الرئيسية تعرضان فقط العروض المؤهلة لهوية المستخدم الفعلية (وتحجبان العروض الخاصة بـ `404` عن غير المصرح لهم).
- في السلة وCheckout: تظهر رسالة التقدم نحو عتبة المبلغ (`spend_threshold_progress`)، وقائمة اختيار الهدية قبل التأكيد عند وضع `customer_choice`، وأسطر الهدايا بسعر `0.00 ₪` مرتبطة باسم العرض، وتنبيهات `limit_violations` مع زر تعديل الكمية دون إعادة تحميل الصفحة.

### 10. طريقة احتساب حدود الشراء الديناميكية
- الأساس من `StoreSetting::current()->effectiveRetailPerfumeLimit()` (الافتراضي `2`)، ولا ينطبق على تجار الجملة المعتمدين ولا على الهدايا المجانية.
- عند وجود عرض تجزئة فعّال ومفعل به `allow_limit_exception = true`، يُرفع الحد للأصناف المشمولة إلى `max($baseLimit, $exception_max_quantity)` دون جمع حدود العروض حسابيًا، مع إلزام تحقق شروط العرض فعليًا عند إرسال Checkout.

### 11. تأثير التعديل على المخزون
- يتحقق `PromotionalOfferEngine` من المخزون الكلي المجمّع (`$allocatedStock` = القطع المدفوعة + الهدايا) قبل السماح بالتأكيد.
- يتم خصم واستعادة مخزون الهدايا ضمن نفس معاملات وأقفال `OrderWorkflowService` و`PromotionalOfferEngine::reconcileOrderAfterLineEdit()` دون خصم مزدوج أو مخزون سالب.

### 12. تأثير التعديل على الفواتير وTelegram
- تسجل الهدايا في `order_items` و`order_invoices` وإشعار `TelegramOrderNotificationService` بسعر نهائي `0.00 ₪` مع حفظ القيمة الأصلية للهدية وبيانات العرض في `promotional_offer_snapshot`.

### 13. تأثير التعديل على التقارير
- `ReportingService::productSales()` يفصل `qty_ordered` / `qty_completed_sales` (`standard`) عن `qty_gifted` (`gift`) ويعرض `gift_reference_value_agorot` كقيمة مرجعية منفصلة دون تضخيم أرقام المبيعات المدفوعة.

### 14. نتائج اختبارات الأمان والصلاحيات
- تم التحقق من عزل التجار المعتمدين عن غير المعتمدين والزوار، وحجب العروض الخاصة بـ `404`، وقصر بحث التجار على صلاحية `promotions.manage_discounts` (المعتمدة للأدمن فقط)، وعدم تسرب أسعار الجملة في عروض `both`.

### 15. نتائج الاختبارات والتزامن (محدثة بعد المراجعة الختامية)
- **مجموعة الاختبارات الكاملة (`php artisan test --compact`):** **167 passed, 1 skipped (1849 assertions)**.
  - **سبب الاختبار المتخطى الوحيد:** [LocalPerfProbeTest.php](file:///d:/عطر/tests/Feature/LocalPerfProbeTest.php#L20-L23) يتخطى نفسه عمدًا عندما يكون `BW_PERF_PROBE !== '1'` (`Set BW_PERF_PROBE=1 for manual timing.`)، ولا يوجد أي اختبار وظيفي أو أمني متخطى.
  - **مراجعة التعديل على [PromotionalOffersTest.php](file:///d:/عطر/tests/Feature/PromotionalOffersTest.php):** اقتصر التعديل على تمرير `allow_limit_exception = '1'` و`exception_max_quantity` في طلبات إنشاء عروض التجزئة التي تتطلب 10 أو 3 قطع، دون حذف أو إضعاف أي تأكيد (`assert`) أو شرط أصلي.
- **اختبارات الميزة الجديدة (`ClientUpdate01OffersTest`):** **4 passed (47 assertions)**.
- **فحص التنسيق (`php vendor/bin/pint --test`):** **passed**.
- **بناء الواجهة الأمامية (`npm run build`):** **نجح**.
- **اختبارات التزامن الحقيقية على MariaDB:** المنفذ `127.0.0.1:33317` الخاص بقاعدة `black_white_concurrency` غير متاح في البيئة المحلية الحالية؛ وبناءً على ذلك **لا تُعد اختبارات التزامن الحقيقية على InnoDB مكتملة ولا تُغلق المرحلة بالكامل** حتى يتم تشغيل MariaDB المعزولة وتنفيذ `php artisan test -c phpunit.mysql.xml`.

### 16. قياسات الأداء
- لم تتم إضافة استعلامات N+1 (تم استخدام Eager Loading للعلاقات المطلوبة وفهرسة `promotional_offer_merchants` وتقييد بحث التجار بـ `paginate(15)` وDebounce + `AbortController`).

### 17. أي مشاكل أو اختبارات متبقية
- تشغيل خادم MariaDB على `127.0.0.1:33317` وتنفيذ `php artisan test -c phpunit.mysql.xml` للتحقق الميداني من أقفال InnoDB تحت التزامن الحي.
- تشغيل `php artisan migrate` على بيئة الإنتاج/الاختبار المعزولة لتطبيق Migration `2026_12_31_000003_add_client_update_01_promotional_offer_features.php`.

### 18. خطوات التراجع الآمن
1. إرجاع التعديلات البرمجية عبر Git للالتزام السابق قبل `CLIENT UPDATE 01`.
2. في حال تطبيق الـ Migration، تنفيذ `php artisan migrate:rollback --step=1` (عملية التراجع `down()` تحذف الجداول والأعمدة الإضافية فقط دون المساس بأي بيانات طلبات أو عروض أو منتجات سابقة).
