# CODE CLEANUP 01 — تقرير التنظيف والتبسيط

## 1. المشاكل التي كانت موجودة فعليًا والأدلة
1. **ملفات نظام واتساب Meta API الملغى ما زالت موجودة بدون أي مستدعٍ:**
   - أثبت فحص المراجع (`Select-String`) عبر `app/` و`routes/` و`resources/` و`tests/` أن الملفات التالية لم تعد تُستدعى من أي مكان بعد اعتماد Telegram فقط:
     - `app/Services/WhatsAppReceiptService.php`
     - `app/Services/WhatsApp/UnconfiguredWhatsAppProvider.php`
     - `app/Contracts/WhatsApp/WhatsAppProviderInterface.php`
     - `app/Contracts/WhatsApp/OutboundWhatsAppMessage.php`
     - `app/Contracts/WhatsApp/WhatsAppSendResult.php`
   - ودالة `receiptPayload()` الخاصة في `app/Services/OrderService.php` (السطر 511) كانت ميتة بدون أي استدعاء.
2. **استيراد سلايدر البنرات الملغى في المتجر:**
   - بقي `import './banner-slider';` في `resources/js/app.js` رغم إزالة `/admin/banners` و`<x-banner-slider>` من `home.blade.php` و`routes/web.php`.
   - `app/Services/BannerService.php` و`resources/views/components/banner-slider.blade.php` و`resources/js/banner-slider.js` بدون أي مستدعٍ خارجي.
3. **تكرار منطق الحفظ بـ AJAX بين الماركات والفئات:**
   - `resources/js/brand-save.js` و`resources/js/category-save.js` كانا نسختين شبه متطابقتين من نفس مستمع `submit`.

## 2. حالة المشاكل السابقة التي طُلب فحصها
1. **فشل `OrdersTest` على `NotificationOutbox`:** كان قد أُصلح في `PERFORMANCE 03` (التحقق من `OutboundMessage` لقناة `telegram`)، واجتاز خط الأساس بالكامل (`160/160`).
2. **تكرار رفع الصورة عند انقطاع الرد:** تم تنفيذه واختباره في `PERFORMANCE 03` (`product_image_upload_commands` + `upload_command` + `409 Conflict` عند اختلاف المحتوى).
3. **حفظ المنتج ورفع الصور كعمليتين منفصلتين:** يعمل بتسلسل واضح في نفس الصفحة (حفظ المنتج ثم فتح قسم رفع حتى 3 صور ثم أزرار المعاينة والإضافة الجديدة).
4. **إعادة تحميل صفحات الإدارة:** أُزيل تنبيه `beforeunload` وحُوّلت عمليات الكوبونات وشرائح الأسعار إلى AJAX موضعي بدون تحويل المشروع إلى SPA.
5. **المهام الخلفية وTelegram:** `SendTelegramOrderNotification` يعمل عبر `Queue` بعد `DB::afterCommit` مع `tries = 3` و`backoff = [30, 120, 300]`.

## 3. ما تم حذفه وتعديله
- **ملفات محذوفة (بعد التحقق من عدم وجود أي مراجع خارجية):**
  - `app/Services/WhatsAppReceiptService.php`
  - `app/Services/WhatsApp/UnconfiguredWhatsAppProvider.php`
  - `app/Contracts/WhatsApp/WhatsAppProviderInterface.php`
  - `app/Contracts/WhatsApp/OutboundWhatsAppMessage.php`
  - `app/Contracts/WhatsApp/WhatsAppSendResult.php`
  - `app/Services/BannerService.php`
  - `resources/views/components/banner-slider.blade.php`
  - `resources/js/banner-slider.js`
  - `resources/js/brand-save.js`
  - `resources/js/category-save.js`
- **ملفات معدّلة:**
  - `app/Services/OrderService.php`: إزالة الدالة الميتة `receiptPayload()`.
  - `resources/js/app.js`: إزالة `import './banner-slider';`.
  - `resources/js/admin.js`: دمج `brand-save.js` و`category-save.js` في معالج موحّد واحد `[data-brand-ajax], [data-category-ajax]`.
- **لم يُحذف:** نماذج أو مهاجرات `Banner` و`banners` أو جداول `notification_outbox` حفاظًا على بيانات وسجل قاعدة البيانات.

## 4. نتائج الفحوصات قبل وبعد
- **قبل التنظيف (خط الأساس):**
  - `vendor/bin/phpunit`: **160 اختبارًا، 1782 تأكيدًا، 0 فشل، 1 متخطى** (`04:09.779`).
- **بعد التنظيف:**
  - `npm run build`: نجح (`94` وحدة مقابل `97` قبل التنظيف؛ `admin.js`: `38.90 kB` مقابل `39.92 kB`؛ `app.js`: `112.67 kB` مقابل `114.02 kB`، الزمن `3.84s`).
  - `vendor/bin/pint --test`: نجح (`passed`).
  - `node tests/pwa-cache.test.cjs`: نجح (`2/2`).
  - `vendor/bin/phpunit`: **160 اختبارًا، 1782 تأكيدًا، 0 فشل، 1 متخطى** (`03:15.786`).

## 5. ما لم يُتحقق منه وبقي مفتوحًا
- لم يُشغّل اختبار التزامن على مثيل MariaDB معزول جديد في هذه الجولة (الاختبارات الآلية جرت على SQLite في الذاكرة).
- توجد ملفات/مجلدات قديمة (`BannerController` غير مستخدم في `routes/web.php` إن بقي، أو اختبار `LocalPerfProbeTest` و`SlugUniquenessTest`) تُركت دون حذف في هذه الجولة لعدم تعريض أي أداة فحص محلية لضرر.
- لم يتم تنفيذ نشر أو `git push`.
