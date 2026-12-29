# S01 — مصفوفة الصلاحيات الفعلية (Permissions Matrix)

**المصادر المعتمدة:** `app/Support/Permissions.php`, `app/Policies/AccountPolicy.php`, `routes/web.php`, `app/Http/Controllers/OrderTrackingController.php`, `app/Http/Controllers/Admin/BackupController.php`.

| الوظيفة / المسار | Guest | Customer | Pending Merchant | Approved Merchant | Suspended Merchant | Sales (موظف بصلاحيات محدودة) | Admin (`owner`) | الدليل / الاختبار |
|---|---|---|---|---|---|---|---|---|
| تصفح الكتالوج والعروض العامة (`/`, `/catalog`, `/promotional-offers`) | **PASS** (تجزئة فقط) | **PASS** (تجزئة فقط) | **PASS** (تجزئة فقط) | **PASS** (جملة فقط) | **PASS** (تجزئة فقط) | **PASS** (حسب حالة الحساب) | **PASS** | `routes/web.php` + `PricingAudience` |
| مشاهدة أسعار الجملة | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (مسموح) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (مسموح عبر الإدارة) | `User::isApprovedMerchant()` |
| تتبع طلب برقم مرجعي + هاتف (`POST /orders/track`) | **PASS** (بالتحقق + Throttle) | **PASS** (بالتحقق + ملكيته) | **PASS** | **PASS** (ملكيته فقط) | **PASS** | **PASS** | **PASS** | `OrderTrackingController::lookup()` |
| عرض طلب خاص بعميل آخر (`/account/orders/{id}`) | **PASS** (تحويل `/login`) | **PASS** (`404`) | **PASS** (`404`) | **PASS** (`404`) | **PASS** (`404`) | **PASS** (`404`) | **PASS** (`404` عبر مسار العميل) | `OrderTrackingController::showOwned()` |
| لوحة الإدارة (`/admin/dashboard`) | **PASS** (تحويل `/login`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (حسب `reports.view`) | **PASS** (مسموح) | `S01SecurityHardeningTest` |
| إدارة العملاء (`/admin/customers`) | **PASS** (تحويل `/login`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (حسب `customers.view`) | **PASS** (مسموح) | `S01SecurityHardeningTest` + `AccountPolicy` |
| إصدار رابط استعادة كلمة المرور (`/admin/customers/{id}/recovery`) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (بصلاحية `customers.issue_recovery` + إعادة كلمة مرور الموظف) | **PASS** (مسموح + إعادة كلمة المرور) | `CustomerRecoveryService::issue()` |
| اعتماد / تعليق / رفض تاجر (`merchants.decide`, `merchants.set_activation`) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع — محصور بالمالك) | **PASS** (مسموح) | `AccountPolicy::manageMerchant()` |
| ترقية موظف لصلاحيات أعلى من صلاحياته أو تعديل نفسه | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (مسموح لغير نفسه) | `AccountPolicy::manageEmployee()` |
| النسخ الاحتياطية (`/admin/backups`, تنزيل، إنشاء، حذف) | **PASS** (تحويل `/login`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (`403`) | **PASS** (ممنوع افتراضيًا — `Permissions::protected`) | **PASS** (مسموح) | `BackupController` + `Permissions::protected()` |
| الاستعادة الحية للنسخ (`POST /admin/backups/{id}/restore`) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (معطّلة بـ `503`) | `BackupController::restore()` |
| قراءة كلمات المرور الأصلية للمستخدمين | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع — `hashed` + `$hidden`) | `User.php` |
| استخدام `remember_me` في الجلسة | — | **PASS** (مسموح) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | **PASS** (ممنوع) | `VerifyAccountSession.php` |
