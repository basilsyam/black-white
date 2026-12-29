# CONCURRENCY 01 — نتائج الاختبارات التفصيلية

**قاعدة الاختبار المعزولة:** `black_white_concurrency` (`127.0.0.1:3306`, `10.4.32-MariaDB`, `InnoDB`)  
**التاريخ:** 2026-12-28

## 1. خط الأساس (Baseline)

| الاختبار / الأداة | الأمر | النتيجة | التفاصيل |
|---|---|---|---|
| Laravel Pint (المشروع) | `vendor/bin/pint --test` | **PASS** | لا توجد مخالفات تنسيق |
| Laravel Pint (ملف التزامن بعد التعديل) | `vendor/bin/pint --test tests/Integration/ConcurrencyIntegrationTest.php` | **PASS** | `{"tool":"pint","result":"passed"}` |
| PWA Cache Tests | `node tests/pwa-cache.test.cjs` | **PASS** | `2/2` ناجح |
| PHPUnit الكامل | `vendor/bin/phpunit --display-skipped` | **PASS** | `160` اختبار، `1782` Assertion، `0` فشل، `1` متخطى (`01:47.757`) |

### سبب الاختبار المتخطى الوحيد

- `Tests\Feature\LocalPerfProbeTest::test_probe` — رسالة التخطي: `"Set BW_PERF_PROBE=1 for manual timing."` (اختبار قياس يدوي غير مخصص للتشغيل التلقائي).

## 2. اختبارات التزامن الحقيقية متعددة العمليات (MariaDB InnoDB)

الملف: `tests/Integration/ConcurrencyIntegrationTest.php` عبر عمليات فرعية متوازية فعلية (`concurrency-worker.php`).  
التشغيل الأول: `12/13 PASS`, `1 FAIL` (`ConcurrencyIntegrationTest.php:387` كان يبحث عن `NotificationOutbox::where('purpose', 'initial_whatsapp_receipt')` الملغى).  
بعد تحديث السطر إلى `OutboundMessage::where('channel', 'telegram')`: **13/13 PASS**.

| # | اسم الاختبار | النتيجة | الملاحظة |
|---|---|---|---|
| 1 | `test_simultaneous_offer_publication_replay_and_stale_edits` | **PASS** | نشر/تعديل عرض متزامن وإعادة تشغيل الطلب |
| 2 | `test_final_coupon_usage_is_reserved_once` | **PASS** | آخر استخدام متبقٍ للكوبون يُحجز مرة واحدة فقط |
| 3 | `test_two_confirmations_deduct_limited_inventory_once` | **PASS** | تأكيدان متزامنان لا يخصمان المخزون المحدود مرتين |
| 4 | `test_confirm_and_cancel_are_serialized` | **PASS** | تسلسل آمن بين التأكيد والإلغاء المتزامنين |
| 5 | `test_duplicate_inventory_restoration_is_prevented` | **PASS** | منع إعادة المخزون مرتين |
| 6 | `test_duplicate_payment_submission_creates_one_payment` | **PASS** | تسجيل دفعة مكرر ينشئ سجل دفع واحدًا فقط |
| 7 | `test_concurrent_refund_completion_creates_one_refund` | **PASS** | إتمام الاسترداد المتزامن ينشئ استردادًا واحدًا فقط |
| 8 | `test_stale_employee_line_modification_is_rejected` | **PASS** | رفض تعديل قديم من موظف على بنود الطلب |
| 9 | `test_duplicate_order_creation_creates_one_receipt_event` | **PASS** | بعد الإصلاح: ينشئ طلبًا واحدًا وسجل `OutboundMessage` واحدًا لقناة `telegram` (`5 assertions`, `00:28.352`) |
| 10 | `test_region_fee_change_during_persist_rolls_back_order` | **PASS** | تراجع المعاملة إذا تغيّرت رسوم المنطقة أثناء الحفظ |
| 11 | `test_concurrent_orders_cannot_exceed_last_remaining_promotional_offer_use` | **PASS** | طلبات متزامنة لا تتجاوز آخر استخدام متبقٍ لعرض ترويجي |
| 12 | `test_concurrent_order_confirmations_cannot_exceed_last_remaining_gift_stock` | **PASS** | تأكيدات متزامنة لا تتجاوز مخزون الهدية الأخير |
| 13 | `test_concurrent_return_inspections_cannot_double_restore_stock` | **PASS** | فحوصات إرجاع متزامنة لا تعيد المخزون مرتين |

## 3. فحص `EXPLAIN` الفعلي على `black_white_concurrency`

| الاستعلام | `type` | `key` المستخدم | `rows` | ملاحظة |
|---|---|---|---|---|
| `products` (`publication_status='published' AND deleted_at IS NULL ORDER BY sort_order ASC LIMIT 24`) | `index` | `products_sort_order_index` | `1` | الفهرس موجود؛ `rows=1` بسبب صغر بيانات الاختبار |
| `product_variants` (`product_id=1 AND is_active=1 AND deleted_at IS NULL AND stock_quantity > 0`) | `ref` | `product_variants_is_active_index` | `1` | الفهرس المركّب `pv_prod_active_del_stock_idx` متاح للحجم الكبير |
| `order_idempotency` (`idempotency_key='test-key'` بدون `scope_hash`) | `ALL` | `NULL` | `1` | العمود الأول في `UNIQUE` هو `scope_hash`؛ يجب الاستعلام بـ `(scope_hash, idempotency_key)` معًا |
| `orders` (`customer_user_id=1 ORDER BY submitted_at DESC LIMIT 20`) | `ref` | `orders_customer_submitted_idx` | `1` | استخدام سليم للفهرس المركّب |
| `outbound_messages` (`status='pending' AND (next_retry_at IS NULL OR next_retry_at <= NOW()) LIMIT 50`) | `ref` | `outbound_messages_status_index` | `1` | `Using index condition; Using where` |
| `coupon_reservations` (`coupon_id=1 AND phone_normalized='+972599000000' AND state IN ('reserved','consumed')`) | `ref` | `coupon_reservation_order_unique` | `1` | الفهرس `coupon_phone_state_idx` متاح للحجم الكبير |

## 4. سيناريوهات لم تُختبر تحت تزامن متعدد العمليات (صراحةً)

| السيناريو | الحالة | السبب |
|---|---|---|
| ضغط HTTP عالي على `POST /checkout` عبر PHP-FPM/Apache متعدد العمال | **NOT TESTED** | بيئة الاختبار المحلية تستخدم `php -S` أحادي الخيط؛ تم التحقق من التزامن عبر عمليات PHP CLI متوازية ضد MariaDB InnoDB بدلًا من ذلك |
| أداء `EXPLAIN` والزمن مع عشرات آلاف المنتجات/الطلبات | **NOT TESTED** | قاعدة الاختبار المعزولة تحتوي على `0–1` صف فقط للحفاظ على نظافتها وعدم المساس ببيانات العميل |
| اختبار إرسال Telegram فعلي تحت ضغط | **NOT TESTED** | ممنوع إرسال إشعارات حقيقية أثناء الاختبار |
