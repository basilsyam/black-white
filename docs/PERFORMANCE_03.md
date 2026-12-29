# PERFORMANCE 03 — تحسين تفاعل الإدارة ومعالجة المهام الخلفية

## 1. سبب فشل اختبار إشعار الطلب (`OrdersTest.php:121`) وكيف أُصلح
- **السبب الفعلي:** الاختبار كان يتحقق من جدول `NotificationOutbox` القديم الخاص بتكامل واتساب (Meta API) الملغى. بعد اعتماد مسار **Telegram فقط** (عند حدث `OrderSubmitted` بعد نجاح المعاملة `DB::afterCommit`)، ينشئ النظام سجلًا في جدول `outbound_messages` بقناة `channel = 'telegram'` والغرض `purpose = 'telegram_sales_order'`.
- **الإصلاح:** تحديث `tests/Feature/OrdersTest.php:121` للتحقق من وجود سجل واحد في `OutboundMessage::where('order_id', $order->id)->where('channel', 'telegram')`. لم يُضعَف الاختبار ولم تُمسّ قواعد الطلبات أو المخزون أو الكوبونات.

## 2. منع تكرار الصور عند إعادة المحاولة
- **المهاجرة الجديدة:** `database/migrations/2026_12_31_000002_create_product_image_upload_commands_table.php` (تم تطبيقها محليًا).
- **الآلية:**
  - `ProductImageRequest` يقبل `upload_command` (`nullable|uuid`).
  - `ProductImageService::attachImages()` يربط المفتاح بـ `hash('sha256', "{$actor->id}|{$product->id}|{$uploadCommand}")` مع `payload_hash` يشمل `variant_id` و`alt_*` وبصمة SHA-256 لمحتوى كل ملف مرفوع.
  - إعادة الطلب بنفس المفتاح ونفس المحتوى تعيد نفس سجلات الصور دون تخزين ملفات جديدة أو تكرار صفوف.
  - إعادة استخدام نفس المفتاح بمحتوى مختلف تُرفض بـ `409 Conflict` دون لمس الملفات القائمة.
  - إذا فشل الرفع داخل المعاملة، تُحذف الملفات الجديدة غير المرتبطة.
  - في الواجهة (`resources/views/catalog/admin/products/form.blade.php` و`resources/js/f08-admin.js`): يبقى نفس الـ `upload_command` عند انقطاع الشبكة لإعادة المحاولة بأمان، ويتولد مفتاح جديد تلقائيًا بعد نجاح الرفع للسماح برفع نفس الصورة عمدًا في عملية مستقلة.
- **الحدود:** منع التكرار محصور في نفس `(actor_id, product_id, upload_command)`.

## 3. العمليات التي أصبحت تُحدَّث موضعيًا عبر AJAX (بدون SPA أو `pushState`)
- **تفعيل / تعطيل / أرشفة الكوبونات** في `resources/views/catalog/admin/coupons/show.blade.php` و`app/Http/Controllers/Admin/CouponController.php` و`resources/js/admin.js` (مع إبقاء النماذج التقليدية كـ fallback عند تعطيل JS).
- **شرائح الأسعار في الرئيسية (`/admin/price-filters`)**: إضافة، تعديل، وحذف شرائح الأسعار عبر `fetch` وتحديث `_rows.blade.php` و`_preview.blade.php` مباشرة من الخادم (`?partial=1`) دون `location.reload()`، مع مزامنة `version` وتعطيل الزر أثناء التنفيذ.
- **إبقاء العمليات الأخرى كما هي:** عمليات تسجيل الدخول، إدارة الطلبات المعقدة (المدفوعات والمرتجعات)، والنماذج الإدارية الكبيرة بقيت تقليدية حفاظًا على الاستقرار وتجنب تعقيد SPA يدوي.

## 4. استخدام Queue وتوصيل Telegram
- **ما يعمل في الخلفية:** إشعار طلبات Telegram (`App\Jobs\SendTelegramOrderNotification` بمحاولة 3 مرات و`backoff = [30, 120, 300]`) ويُرسل بعد نجاح معاملة حفظ الطلب فقط.
- **ما بقي متزامنًا:** التحقق من الطلب، التسعير، خصم المخزون، حجز الكوبون والعرض، وإصدار الفاتورة.
- **في الاستضافة المشتركة (مثل Hostinger hPanel):** لا يتوفر Supervisor دائم أو Redis افتراضيًا؛ يعمل أمر `notifications:process-outbox` في `routes/console.php` كل دقيقة عبر `schedule:run` (Cron Job واحد كل دقيقة) لمعالجة رسائل Telegram المعلّقة أو القابلة لإعادة المحاولة، مع حفظ حالة الفشل مرئية في `/admin/notifications/outbound` وإخفاء التوكن بالكامل.
- **احتمال التكرار المحدود:** قد تتكرر رسالة واحدة إذا قبل Telegram الطلب ثم انقطع الاتصال قبل وصول الرد؛ رقم الطلب بارز في رأس الرسالة لتمييز ذلك.

## 5. نتائج الاختبارات والبناء
- `php artisan migrate --force`: نجحت مهاجرة `2026_12_31_000002_create_product_image_upload_commands_table` (`687.91ms`).
- `npm run build`: نجح (`vite build` — `97` وحدة، `5.97s`).
- `vendor/bin/pint --test`: نجح (`passed`).
- `node tests/pwa-cache.test.cjs`: نجح (`2/2`).
- `vendor/bin/phpunit` (مجموعة: `OrdersTest`, `OrderWorkflowTest`, `MediaBannersSearchTest`, `CatalogTest`, `CouponsTest`, `HomeF08F09F10Test`, `NotificationsAndWhatsAppTest`, `TelegramInvoiceAlertsTest`, `LocalizationAuditTest`, `InventoryTest`): **62/62 اختبارًا، 542 تأكيدًا** (الزمن: `01:48.968` على SQLite في الذاكرة).

## 6. قياسات وحدود متبقية قبل النشر
- لم يُعَد قياس HTTP/Chrome على مثيل MariaDB معزول جديد في هذه المرحلة؛ الأرقام المرجعية للـ HTTP وOPcache والـ GD موثّقة في `docs/PERFORMANCE_02.md`.
- **قبل النشر على الإنتاج:**
  1. تشغيل `php artisan migrate --force` على قاعدة بيانات الإنتاج.
  2. ضبط `TELEGRAM_BOT_TOKEN` جديد (بعد تجديد التوكن التجريبي) في `.env` الإنتاج وتشغيل `php artisan config:cache`.
  3. إعداد Cron Job كل دقيقة (`php artisan schedule:run`) على Hostinger أو Supervisor على VPS.
  4. التحقق من أداء الاستضافة الفعلية مع OPcache وGD على عينة صور حقيقية.
