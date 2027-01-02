# التقرير النهائي — CLIENT UPDATE 02 (إدارة وتعديل الطلبات والفواتير المتقدمة)

**التاريخ:** 2026-12-30  
**المشروع:** متجر Black & White (Laravel 12 / Blade / Vanilla JS / MariaDB-MySQL)

---

## 1. نتيجة فحص التعارضات قبل التنفيذ (Pre-Implementation Audit)
- تم فحص جميع الخدمات ذات الصلة (`OrderService`, `OrderWorkflowService`, `OrderInvoiceService`, `OrderManagementService`, `PricingService`, `CouponService`, `PromotionalOfferEngine`, `ReturnInquiryService`, `ReportingService`, `TelegramOrderNotificationService`, `InventoryService`, `FinancialService`, `Permissions`) وتشغيل اختبارات الـ Baseline قبل أي تعديل (**168 اختبارًا ناجحًا / 1857 تأكيدًا**).
- **أبرز الفجوات التي تم رصدها ومعالجتها:**
  1. `OrderManagementService::updateLines` كانت تعامل حالة `delivered` مثل `confirmed` وتعيد المخزون تلقائياً عند تقليل الكمية؛ تم فصل مسار ما بعد التنفيذ في `OrderEditorService` بحيث لا يُعاد أي مخزون سُلم إلا بعد الاستلام والفحص الفعلي.
  2. عدم وجود صلاحيات مستقلة للخصومات على مستوى الطلب، والهدايا الاستثنائية، وتجاوز رسوم التوصيل، والتعديل بعد التنفيذ، وعرض سجل إصدارات الفواتير.
  3. عدم وجود جدول لحفظ إصدارات الفاتورة (`order_invoice_versions`) مع الحفاظ على `order_invoices` الأصلية غير قابلة للكتابة فوقها.
  4. حاجة إشعارات Telegram إلى `purpose` مستقل لكل إصدار (`telegram_order_edit_v{N}`) لمنع التعارض مع إشعار الطلب الجديد وضمان عدم التكرار.

---

## 2. الوظائف الموجودة التي تم إعادة استخدامها
- **`PricingService`**: تسعير التجزئة والجملة المعزول حسب جمهور الطلب.
- **`InventoryService`**: خصم واستعادة المخزون بالـ `lockForUpdate()` و`idempotency_key` وسجل `inventory_movements`.
- **`CouponService::recalculateReserved`**: إعادة احتساب كوبونات البضائع والتوصيل دون خصم مكرر للأسعار اليدوية.
- **`PromotionalOfferEngine::reconcileOrderAfterLineEdit`**: إعادة تقييم العروض الترويجية التاريخية من لقطة الطلب الأصلية.
- **`FinancialService::syncOrderFinancials`**: مزامنة حالة الدفع (`paid`, `partial`, `unpaid`, `overpayment_detected`, `requires_financial_review`) دون تعديل الدفعات التاريخية.
- **`OrderWorkflowService::assertVersion` & `recordHistory`**: القفل التفاؤلي (`version`) وسجل `order_histories`.
- **`OrderInvoiceService`**: الإبقاء على الفاتورة الأصلية في `order_invoices` دون تعديل.

---

## 3. الوظائف الجديدة
- **[OrderEditorService.php](file:///D:/عطر/app/Services/OrderEditorService.php)**:
  - `searchProducts`: بحث حي بالاسم أو `SKU` أو الماركة مع `Pagination` وعزل كامل لأسعار الجمهور (`retail` مقابل `wholesale`).
  - `preview`: معاينة كاملة (قبل وبعد التعديل) داخل معاملة قاعدة بيانات يتم التراجع عنها تلقائياً (`OrderEditPreviewRollback`) لضمان عدم إحداث أي تغيير فعلي أو إشعارات أثناء المعاينة.
  - `apply`: حفظ ذري داخل معاملة قاعدة بيانات مع قفل الطلب والمتغيرات بترتيب ثابت، ودعم `idempotency_key` و`version`، وإصدار نسخة فاتورة في `order_invoice_versions`.
- **[OrderEditorController.php](file:///D:/عطر/app/Http/Controllers/Admin/OrderEditorController.php)**: مسارات AJAX بدون إعادة تحميل الصفحة (`products`, `preview`, `apply`, `versions`).
- **[order-editor.js](file:///D:/عطر/resources/js/order-editor.js)**: واجهة التعديل والمقارنة المباشرة في صفحة الطلب مع `Debounce (300ms)`، ومنع النقر المكرر، وتجاهل استجابات المعاينة القديمة، وتحذير التغييرات غير المحفوظة دون `beforeunload`.

---

## 4. الملفات والجداول المعدلة والمضافة
- **ترحيل قاعدة بيانات إضافي:** [2026_12_31_000004_create_order_invoice_versions_and_edit_fields.php](file:///D:/عطر/database/migrations/2026_12_31_000004_create_order_invoice_versions_and_edit_fields.php)
  - جدول جديد: `order_invoice_versions` (مع فهارس فريدة على `(order_id, version_number)` و`(order_id, idempotency_key)`).
  - أعمدة إضافية على `orders`: `manual_discount_agorot`, `manual_discount_reason`, `delivery_fee_overridden`, `delivery_fee_override_reason`, `last_edited_at`, `last_edited_by`.
  - أعمدة إضافية على `order_items`: `gift_exception_type`, `gift_exception_reason`, `gift_exception_by`.
- **النماذج والخدمات:** `OrderInvoiceVersion.php`, `Order.php`, `OrderItem.php`, `OrderEditorService.php`, `TelegramOrderNotificationService.php`, `Permissions.php`, `config/backup.php`.
- **الواجهات واللغات:** `resources/views/orders/admin/show.blade.php`, `resources/views/orders/track.blade.php`, `resources/js/admin.js`, `resources/js/order-editor.js`, `resources/css/admin.css`, `lang/{ar,en,he}/{order,permissions}.php`.

---

## 5. تعديل الطلب قبل التنفيذ vs بعد التنفيذ
- **قبل التنفيذ (`new`, `contacted`, `confirmed`, ...):**
  - تعديل المنتجات والكميات والأحجام والأسعار والعروض والهدايا والتوصيل وفق الصلاحيات.
  - في الطلبات المؤكدة (`confirmed`): يُخصم الفرق عند الزيادة أو الإضافة، ويُستعاد الفرق عند النقصان أو الحذف.
- **بعد التنفيذ (`delivered`):**
  - يتطلب صلاحية مستقلة `orders.edit_after_fulfillment`.
  - **تصحيح السعر أو التوصيل أو الخصم فقط:** لا يحرك المخزون نهائياً.
  - **إضافة كمية/منتج جديد:** يخصم من المخزون بعد التحقق من التوفر.
  - **حذف أو إنقاص منتج مُسلّم:** لا يستعيد المخزون تلقائياً قبل الاستلام والفحص الفعلي، ويسجل تحذيراً (`awaiting_physical_return`).
  - تبقى حالة الطلب `delivered` كما هي ولا تعود لحالة سابقة تلقائياً، وتبقى الفاتورة الأصلية في `order_invoices` محفوظة مع تسجيل نسخة تصحيحية في `order_invoice_versions`.

---

## 6. الصلاحيات المضافة والمعاد استخدامها
- **معاد استخدامها:** `orders.view`, `orders.edit_lines`, `orders.override_price`, `refunds.request`.
- **جديدة (يمنحها الأدمن للموظفين صراحةً):**
  - `orders.edit_discounts` (تطبيق/تعديل الخصم اليدوي وإزالة الكوبون).
  - `orders.manage_gifts` (إزالة/تبديل/منح/استبقاء الهدية كاستثناء إداري موثق).
  - `orders.edit_delivery_fee` (تعديل رسوم التوصيل مع ذكر السبب).
  - `orders.edit_after_fulfillment` (تعديل/تصحيح الطلب بعد التنفيذ).
  - `orders.view_edit_history` (الاطلاع على سجل إصدارات الفاتورة والمقارنات).

---

## 7. مقارنة الفاتورة قبل وبعد + العروض والهدايا والمخزون والمالية
- **المقارنة:** تعرض جدول مقارنة لكل صنف (مُضاف `+`، محذوف `−`، سعر مرتفع `↑`، سعر منخفض `↓`، تغيير كمية `⇄`، دون تغيير `=`) دون الاعتماد على اللون وحده، مع إجماليات قبل وبعد والفرق المالي والمدفوع والمتبقي والفائض وتأثير المخزون.
- **الأسعار والخصومات:** يُمنع السعر السالب أو الصفر لمنتج مدفوع؛ السعر اليدوي يستبعد الصنف تلقائياً من خصومات العروض والكوبونات لمنع الخصم المكرر.
- **الهدايا والعروض:** تُقيّم من لقطة العرض التاريخية للطلب؛ وعند فقدان الأهلية يظهر تحذير واضح للموظف مع إمكانية الإزالة أو الاحتفاظ بالهدية كاستثناء إداري موثق بصلاحية `orders.manage_gifts`.
- **الدفعات:** لا تُعدّل الدفعات التاريخية تلقائياً ولا يُنفذ استرداد تلقائي؛ في حال انخفاض الإجمالي عن المدفوع يُفعّل `requires_financial_review`.

---

## 8. إشعارات Telegram وواجهة العميل
- عند نجاح الحفظ (`DB::afterCommit`) يُنشأ سجل `OutboundMessage` فريد لكل إصدار (`telegram_order_edit_v{version}`) بعنوان `تم تعديل الطلب #...` مع الفروقات المالية والتغييرات ورابط الفاتورة الموقّع.
- في صفحة تتبع الطلب (`orders/track.blade.php`) يظهر تنبيه بتحديث الطلب (`last_edited_at`) دون كشف أي ملاحظات داخلية أو سجل تدقيق الموظفين أو أسعار جملة.

---

## 9. نتائج الاختبارات والبناء
- **اختبارات `ClientUpdate02OrderEditorTest`:** 7 اختبارات ناجحة تغطي تعديل السعر اليدوي وحماية السعر الأصلي، رفض السالب والصفر، المعاينة دون آثار جانبية، المخزون عند الزيادة والنقصان والاستبدال، التعديل بعد التنفيذ وعدم استعادة المخزون المسلم، فقدان الهدية والاستثناء الإداري، القفل التفاؤلي عند التزامن (`409`)، التسوية المالية وإشعار Telegram، وعزل الأسعار وخصوصية العميل.
- **مجموعة الاختبارات الكاملة (`php artisan test --compact` على SQLite):** **175 اختبارًا ناجحًا، 1 متخطى (1917 تأكيدًا)** بعد آخر تعديل.
- **فحص التنسيق (`vendor/bin/pint`):** **ناجح**.
- **بناء الواجهة (`npm run build`):** **ناجح** (`95 modules`, `2.75s`).
- **اختبار MariaDB الحقيقي المعزول (`phpunit.mysql.xml` على `127.0.0.1:33317`, قاعدة `black_white_concurrency`):** **تعذر الاتصال** (`SQLSTATE[HY000] [2002] No connection could be made because the target machine actively refused it`) لأن خادم MariaDB المعزول على المنفذ `33317` غير مشغّل حالياً؛ وبناءً عليه لا تُعد اختبارات SQLite إثباتاً لسلامة التزامن على MariaDB ويجب تشغيل `ConcurrencyIntegrationTest` على خادم MariaDB المعزول قبل النشر.

---

## 10. التراجع الآمن (Safe Rollback)
- يمكن التراجع عن الترحيل الإضافي عبر `php artisan migrate:rollback --step=1` (مع أخذ نسخة احتياطية مسبقة في حال وجود سجلات في `order_invoice_versions`).
- لن تتأثر الطلبات أو الفواتير أو الدفعات التاريخية عند التراجع لأن الحقول والجداول الجديدة إضافية بالكامل.
