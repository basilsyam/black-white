# التقرير النهائي لنظام العروض الترويجية (OFFERS 01 – OFFERS 04)

**التاريخ:** 2026-12-25  
**المشروع:** متجر Black & White (Laravel 12 / Blade / Vanilla JS / MariaDB-MySQL)

---

## 1. ملخص ما نُفّذ عبر المراحل الأربع

1. **OFFERS 01 — إدارة العروض وقواعدها**:
   - إنشاء وإدارة العروض الترويجية ثلاثية اللغة (`ar`, `en`, `he`) عبر لوحة الإدارة مع فصل كامل بين فئتي التجزئة (`retail`) والتجار المعتمدين (`wholesale`)، ودعم الأنواع الثلاثة (`quantity_fixed_price`, `buy_x_get_y_gift`, `fixed_price_bundle`)، وحدود الاستخدام الإجمالية ولكل زبون، وخيار التوافق مع الكوبون، وإعدادات الهدية، وسجل التدقيق.
2. **OFFERS 02 — عرض العروض للزبائن والتجار**:
   - قسم العروض في الصفحة الرئيسية وصفحة جميع العروض وصفحة تفاصيل العرض مع عزل الفئة من الخادم (`404` عند محاولة الوصول لفئة أخرى أو عرض غير نشط)، وترويسات `Cache-Control: private, no-store` و`Vary: Cookie` و`noindex, nofollow`، وعزل PWA Service Worker.
3. **OFFERS 03 — حساب العروض في السلة والطلبات**:
   - محرك `PromotionalOfferEngine` للحساب من الخادم بالـ`agorot` فقط، وتطبيق قاعدة عرض واحد لكل وحدة مشتراة، وحل التنافس بين العروض، وإضافة الهدايا المجانية (`0.00 ₪`, `line_type = 'gift'`) وإعفائها من سقف قطعتين لكل حجم عطر للتجزئة، وفرض كوبون واحد للطلب مع استبعاد وحدات العروض المانعة للكوبون، والحجز الذري (`promotional_offer_reservations`)، والاستهلاك عند `paid` + `delivered`، والتحرير عند الإلغاء أو تعديل السطور، وحفظ اللقطة التاريخية في الطلب.
4. **OFFERS 04 — الإرجاع والاستبدال والفحص النهائي**:
   - توسيع `order_return_inquiries` و`order_return_inquiry_items` وإنشاء `order_return_audits` عبر الترحيل `2026_12_30_000001_extend_return_inquiries_for_offers_04.php`.
   - منع إرجاع/استبدال منتجات العروض بسبب `change_of_mind` مع السماح به عند `defect` أو `store_error` وتحمل المتجر للشحن.
   - تقييم استحقاق الهدية عند الإرجاع الجزئي/الكامل بالاعتماد حصرًا على `promotional_offers_snapshot` الأصلية في الطلب، ودعم استبدال الهدية المعيبة وحدها أو تسجيل `awaiting_customer_agreement` عند نفاد المخزون.
   - فصل الاستلام والفحص الفعلي (`stock.review_returns`) لإرجاع الكمية الصالحة فقط إلى المخزون مع منع التكرار، وصرف البديل بحركة مستقلة (`order_replacement_deduction`)، ورفع مبلغ الاسترداد المتفق عليه للمدير (`refunds.request` -> `refunds.decide` -> `refunds.execute`).

---

## 2. نتائج الاختبارات والفحوصات الفعلية

- **مجموعة PHPUnit الكاملة** (`C:\xampp\php\php.exe vendor/bin/phpunit` على SQLite `:memory:`): **نجح 142 اختبارًا / 1629 تأكيدًا** (`OK (142 tests, 1629 assertions)`) بما فيها `PromotionalOffersReturnsTest` و`PromotionalOffersExecutionTest` و`PromotionalOffersStorefrontTest` و`PromotionalOffersTest` و`C01PolicyUxTest` و`LocalizationAuditTest`.
- **اختبارات التزامن الحقيقية على MariaDB** (`127.0.0.1:3306`, قاعدة `black_white_concurrency`):
  - `test_concurrent_orders_cannot_exceed_last_remaining_promotional_offer_use`: **نجح**.
  - `test_concurrent_order_confirmations_cannot_exceed_last_remaining_gift_stock`: **نجح**.
  - `test_concurrent_return_inspections_cannot_double_restore_stock`: **نجح** (`1 test, 3 assertions`).
- **Pint**: `C:\xampp\php\php.exe vendor/bin/pint --test` -> **passed**.
- **Vite Build**: `npm run build` -> **نجح** (`93 modules`, `2.10s`).
- **PWA Cache Test**: `node --test tests/pwa-cache.test.cjs` -> **نجح (`1/1`)**.

---

## 3. القيود المفتوحة والقرارات المطلوبة قبل الإطلاق

1. **قاعدة استرداد واحد لكل طلب (`order_refunds.order_id` unique)**:
   - تم الحفاظ على القاعدة القائمة كما طُلب. إذا احتاج المتجر مستقبلًا تنفيذ أكثر من استرداد مالي منفصل على الطلب نفسه (مثل إرجاعين جزئيين متباعدين زمنيًا بعد إغلاق الاسترداد الأول)، يلزم قرار تجاري صريح لتعديل هذا القيد في مرحلة لاحقة.
2. **ترحيل قاعدة البيانات الحية (`black_white`)**:
   - الترحيلات `2026_12_28_000001` و`2026_12_29_000001` و`2026_12_30_000001` اختُبرت على MariaDB (`black_white_concurrency`) ولم تُطبَّق بعد على قاعدة البيانات الحية `black_white`؛ يجب أخذ نسخة احتياطية موثقة قبل تشغيل `php artisan migrate`.
3. **حد الاستخدام برقم الهاتف للضيوف**:
   - يعتمد على الرقم المدخل دون تحقق OTP، لذا لا يمنع التحايل بالكامل عند تغيير الرقم.
4. **اختبارات المتصفح البصرية الحية (E2E/Playwright)**:
   - لم تُشغّل اختبارات متصفح تفاعلية حية في هذه الجلسة؛ اعتمد التحقق على اختبارات HTTP/Feature في Laravel وبناء Vite وفحص PWA.
