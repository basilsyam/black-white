# AUTH RECOVERY 01 REPORT
**Project:** BLACK & WHITE  
**Date:** 2026-12-30  

---

## 1. نتيجة الفحص قبل التنفيذ
- المشروع يستخدم جدول `users` موحد (`account_type`: `owner`, `employee`, `customer`, `merchant`).
- `VerifyAccountSession` يفرض `active` ويمنع `remember_me` لغير العملاء، ويبطل الجلسات عبر `session_version` دون المساس بجلسات باقي العملاء.
- لم يكن هناك مسار `/a` موحد للموظفين، ولا استعادة ذاتية عبر البريد للأدمن، ولا TOTP 2FA، ولا أمر CLI للطوارئ.
- لا توجد أي خدمات مدفوعة أو اعتماديات خارجية جديدة مطلوبة.

---

## 2. الملفات المضافة والمعدلة
- **Migration:** [2026_12_31_000005_add_staff_auth_recovery_and_totp_fields.php](file:///D:/عطر/database/migrations/2026_12_31_000005_add_staff_auth_recovery_and_totp_fields.php) (إضافية وغير مدمرة).
- **Model:** [StaffPasswordRecoveryToken.php](file:///D:/عطر/app/Models/StaffPasswordRecoveryToken.php) + تحديث [User.php](file:///D:/عطر/app/Models/User.php) (`totp_secret` مشفر عبر `'encrypted'`, `hasTotpEnabled()`, `isStaff()`).
- **TOTP Helper (Zero-Dependency RFC 6238):** [Totp.php](file:///D:/عطر/app/Support/Totp.php).
- **Service:** [StaffRecoveryService.php](file:///D:/عطر/app/Services/StaffRecoveryService.php).
- **Mail:** [StaffPasswordResetMail.php](file:///D:/عطر/app/Mail/StaffPasswordResetMail.php).
- **Controller:** [StaffAuthController.php](file:///D:/عطر/app/Http/Controllers/StaffAuthController.php) + إجراءات المالك في [AdminAccountsController.php](file:///D:/عطر/app/Http/Controllers/AdminAccountsController.php).
- **Middleware:** [EnsureStaffPasswordChanged.php](file:///D:/عطر/app/Http/Middleware/EnsureStaffPasswordChanged.php) (مسجل في [bootstrap/app.php](file:///D:/عطر/bootstrap/app.php)).
- **CLI Command:** [AdminRecoverPassword.php](file:///D:/عطر/app/Console/Commands/AdminRecoverPassword.php) (`php artisan admin:recover-password` — CLI فقط).
- **Routes & Rate Limiters:** [routes/web.php](file:///D:/عطر/routes/web.php) + [AppServiceProvider.php](file:///D:/عطر/app/Providers/AppServiceProvider.php).
- **Views:** `resources/views/staff/auth/{layout,login,forgot,reset,change-password,totp-challenge,totp-settings,mail-reset}.blade.php` + قسم إدارة حساب الموظف في [employee.blade.php](file:///D:/عطر/resources/views/accounts/admin/employee.blade.php).
- **Translations:** `lang/{ar,en,he}/staff_auth.php`.
- **Tests:** [AuthRecovery01Test.php](file:///D:/عطر/tests/Feature/AuthRecovery01Test.php).

---

## 3. طريقة الاستخدام
### بوابة الدخول الموحدة `/a`
- مخصصة فقط لـ`owner` (الأدمن) و`employee` (موظف المبيعات).
- ترفض العملاء والتجار برسالة عامة.
- مخفية عن `Header`, `Footer`, `sitemap.xml`، ومضافة إلى `Disallow: /a` في `robots.txt`، مع ترويسات `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow`.

### استعادة كلمة مرور الأدمن
1. الدخول إلى `/a/forgot-password` وإدخال البريد الموثق.
2. يُرسل رابط صلاحيته **15 دقيقة** ويُستخدم **مرة واحدة فقط** (بعد تفعيل `STAFF_EMAIL_RECOVERY_ENABLED=true` وإعداد SMTP).
3. عند نجاح الاستعادة تُبطل الجلسات والرموز السابقة وتبقى **المصادقة الثنائية (2FA)** مفعلة.

### إدارة كلمات مرور موظفي المبيعات (بواسطة المالك فقط)
من صفحة تفاصيل الموظف `/admin/employees/{id}`:
- توليد رابط استعادة لمرة واحدة (بعد تأكيد كلمة مرور المالك).
- تعيين كلمة مرور مؤقتة تجبر الموظف على تغييرها قبل دخول أي لوحة.
- إنهاء جميع جلسات الموظف فورًا.

### المصادقة الثنائية (Google Authenticator / Microsoft Authenticator)
- متاحة من `/a/security/2fa` (توليد سر مشفر + `otpauth://` محليًا دون إرسال السر لأي خدمة خارجية + 8 رموز استرداد مشفّرة تُستخدم مرة واحدة).

### الاستعادة الطارئة عبر SSH (عند فقدان البريد)
```bash
php artisan admin:recover-password --email=owner@example.com
```
- يعمل تفاعليًا من CLI فقط، ويطلب تأكيدًا صريحًا وإدخال كلمة مرور مخفية، ويحفظ حدثًا في `account_audits` دون تسجيل كلمة المرور، مع الحفاظ على 2FA.

---

## 4. تفعيل Gmail SMTP بعد النشر (مؤجل حاليًا)
متغيرات `.env` المطلوبة (مضافة كمعلّقة في `.env.example` بدون أسرار):
```env
STAFF_EMAIL_RECOVERY_ENABLED=false
OWNER_TOTP_REQUIRED=false
# MAIL_MAILER=smtp
# MAIL_SCHEME=smtps
# MAIL_HOST=smtp.gmail.com
# MAIL_PORT=465
# MAIL_USERNAME=
# MAIL_PASSWORD=
# MAIL_FROM_ADDRESS=
# MAIL_FROM_NAME="BLACK & WHITE"
```
بعد رفع الموقع: إنشاء حساب Gmail مخصص للعميل → تفعيل 2-Step Verification → إصدار App Password → ضبط متغيرات SMTP و`APP_URL` → اختبار الإرسال → تفعيل `STAFF_EMAIL_RECOVERY_ENABLED=true`.

---

## 5. نتائج الاختبارات
- `AuthRecovery01Test`: **6 passed (108 assertions)** — يشمل `/a` باللغات الثلاث، عزل الأدوار، تعطيل SMTP قبل التفعيل، `Mail::fake()`، حماية Account Enumeration، صلاحية 15 دقيقة، إبطال الرمز السابق، منع Replay، الكلمة المؤقتة وإجبار التغيير، TOTP 2FA، رموز الاسترداد لمرة واحدة، وأمر SSH CLI.
- `node --test tests/pwa-cache.test.cjs`: **2 passed, 0 failed**.
- `composer audit`: **0 vulnerabilities** | `npm audit`: **0 vulnerabilities**.

---

## 6. طريقة التراجع الآمن
- لإيقاف الاستعادة عبر البريد فورًا دون تعديل كود: ضبط `STAFF_EMAIL_RECOVERY_ENABLED=false`.
- للتراجع الكامل عن Migration الجديدة (على بيئة معزولة أو بعد نسخة احتياطية): `php artisan migrate:rollback --path=database/migrations/2026_12_31_000005_add_staff_auth_recovery_and_totp_fields.php`.
