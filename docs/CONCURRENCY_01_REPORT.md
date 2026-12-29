# CONCURRENCY 01 — تقرير التزامن وسلامة البيانات والأداء

**المشروع:** Black & White (`d:\عطر`) — Laravel 12 + Blade + Vanilla JS + MariaDB (`10.4.32-MariaDB` / InnoDB)  
**تاريخ التنفيذ:** 2026-12-28  
**البيئة المعزولة للاختبار:** قاعدة البيانات `black_white_concurrency` على `127.0.0.1:3306` (مع إبقاء `black_white` و`.env` دون أي تعديل، وعدم إرسال أي إشعارات Telegram حقيقية).

## 1. ملخص تنفيذي

| البند | الحالة | الدليل الفعلي |
|---|---|---|
| فحص التنسيق (Laravel Pint) | **PASS** | `vendor/bin/pint --test` على المشروع وعلى `tests/Integration/ConcurrencyIntegrationTest.php` بعد التعديل |
| اختبارات PWA Cache | **PASS** | `node tests/pwa-cache.test.cjs` — `2/2` ناجح |
| حزمة PHPUnit الكاملة (Baseline) | **PASS** | `160` اختبار، `1782` Assertion، `0` فشل، `1` متخطى (`LocalPerfProbeTest::test_probe` — يتطلب `BW_PERF_PROBE=1`) في `01:47.757` |
| اختبارات التزامن الحقيقية على MariaDB متعدد العمليات | **PASS** | `13/13` ناجح بعد إصلاح Assertion قديم في `ConcurrencyIntegrationTest.php:387` |
| فحص محركات الجداول والفهارس (`SHOW INDEX` / `information_schema`) | **PASS** | جميع الجداول الحرجة الـ 15 تستخدم `InnoDB` وتملك قيود `UNIQUE` وفهارس مركّبة مناسبة |
| فحص `EXPLAIN` بحجم بيانات إنتاجي كبير | **NOT TESTED** | جداول `black_white_concurrency` تحتوي على `0–1` صف وقت الفحص؛ أظهر Optimizer فحص صف واحد وهو طبيعي للجداول الصغيرة لكنه لا يثبت أداء ملايين الصفوف |
| اختبار حمل HTTP قراءة معزول (`1, 5, 10, 20` مستخدم متزامن) | **PASS** | `0%` أخطاء على `/`, `/catalog`, `/offers` عبر `php -S 127.0.0.1:8199` (انظر القيود في `CONCURRENCY_01_LOAD_TEST_REPORT.md`) |

## 2. المشكلة الوحيدة المكتشفة والمُصلحة في هذه المرحلة

- **الموقع:** `tests/Integration/ConcurrencyIntegrationTest.php:387` داخل `test_duplicate_order_creation_creates_one_receipt_event`.
- **السبب الفعلي:** الاختبار كان يتحقق من `NotificationOutbox::where('purpose', 'initial_whatsapp_receipt')->count() === 1`، وهو سجل قديم من نظام Meta WhatsApp API الذي أُلغي في مرحلة التحويل الكامل إلى Telegram.
- **الإصلاح:** تحديث التحقق إلى `OutboundMessage::where('channel', 'telegram')->count() === 1` بما يطابق العقد الحالي للنظام دون إضعاف الاختبار.
- **التحقق:** أُعيد تشغيل `test_duplicate_order_creation_creates_one_receipt_event` فنجح (`1/1`, `5 assertions`, `00:28.352`) واجتاز الملف `pint --test`.

## 3. مراجعة محركات التخزين والقيود الفريدة (Data Integrity)

تم التحقق عبر `information_schema.TABLES` و`SHOW INDEX` على قاعدة `black_white_concurrency`:

- **محرك التخزين:** جميع الجداول الحرجة الـ 15 تستخدم `InnoDB`:
  `orders`, `order_items`, `order_idempotency`, `order_invoices`, `order_payments`, `order_refunds`, `order_workflow_operations`, `products`, `product_variants`, `outbound_messages`, `coupon_reservations`, `promotional_offers`, `promotional_offer_reservations`, `product_image_upload_commands`, `home_curated_items`.
- **القيود الفريدة الأساسية لحماية التزامن:**
  - `order_idempotency`: `UNIQUE(scope_hash, idempotency_key)` و`UNIQUE(order_id)`.
  - `order_invoices`: `UNIQUE(order_id)` و`UNIQUE(invoice_number)`.
  - `order_payments`: `UNIQUE(payment_reference)` و`UNIQUE(order_id, idempotency_key)`.
  - `order_refunds`: `UNIQUE(order_id)` (`order_refunds_single_per_order_unique`) و`UNIQUE(refund_reference)`.
  - `order_workflow_operations`: `UNIQUE(order_id, operation_type, idempotency_key)`.
  - `outbound_messages`: `UNIQUE(order_id, purpose)` و`UNIQUE(message_uuid)`.
  - `coupon_reservations`: `UNIQUE(coupon_id, order_reference)`.
  - `promotional_offer_reservations`: `UNIQUE(promotional_offer_id, order_reference)`.
  - `product_image_upload_commands`: `UNIQUE(command_key)`.
  - `products`: `UNIQUE(create_command_key)`, `UNIQUE(internal_code)`, `UNIQUE(slug_ar)`, `UNIQUE(slug_en)`, `UNIQUE(slug_he)`.
  - `product_variants`: `UNIQUE(sku)` وفهرس مركّب `pv_prod_active_del_stock_idx(product_id, is_active, deleted_at, stock_quantity)`.

### ملاحظة `EXPLAIN` موضوعية

- الاستعلام `SELECT * FROM order_idempotency WHERE idempotency_key='test-key'` (بدون `scope_hash`) يعطي `type=ALL` لأن العمود الأول في الفهرس المركّب `order_idempotency_scope_key_unique` هو `scope_hash`. ما دامت استعلامات التطبيق تمرّر `scope_hash` مع `idempotency_key` فالفهرس يُستخدم بكفاءة، ويُوصى بعدم البحث بـ `idempotency_key` منفردًا دون `scope_hash`.
- جميع الاستعلامات الأخرى (`products`, `product_variants`, `orders`, `outbound_messages`, `coupon_reservations`) أظهرت فهارس متوفرة، مع ملاحظة أن قلة الصفوف (`0–1`) في قاعدة الاختبار تجعل MariaDB يختار خطة بسيطة (`rows=1`).

## 4. قيود صريحة

1. لم تُعدّل قاعدة البيانات الفعلية `black_white` أو ملف `.env` أو إعدادات XAMPP العامة.
2. لم يُنفّذ أي `git push` أو نشر، ولم تُرسل أي رسائل Telegram حقيقية.
3. لم يُختبر أداء الاستضافة الإنتاجية (Hostinger) أو قواعد بيانات تحتوي على عشرات آلاف الصفوف.
4. لم تُختبر كتابة الطلبات المتزامنة تحت ضغط HTTP عالٍ عبر Apache/Nginx/PHP-FPM متعددة العمال (الاختبار الحقيقي متعدد العمليات نُفّذ على مستوى PHP CLI + MariaDB InnoDB).

## 5. التوصية

لا توجد أخطاء تزامن أو سلامة بيانات مفتوحة في الاختبارات المنفّذة (`13/13 PASS` على MariaDB، و`160/160` غير متخطاة في PHPUnit). جاهزية هذه المرحلة مكتملة للمراجعة من قِبل المالك قبل الانتقال إلى أي مرحلة لاحقة (S01 / SEO01 / DEP01).
