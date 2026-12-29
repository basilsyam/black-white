# S01 — تقرير المراجعة الأمنية الشاملة (Security Audit Report)

**المشروع:** Black & White (`d:\عطر`) — Laravel 12 + Blade + Vanilla JS + MariaDB (`10.4.32-MariaDB`)  
**التاريخ:** 2026-12-28  
**النطاق:** مراجعة أمنية غير مدمرة شاملة للصلاحيات، والمصادقة، وتتبع الطلبات، واستعادة كلمة المرور، وحماية أسعار الجملة، والمالية، ورفع الصور، والنسخ الاحتياطية، وTelegram، والكاش/PWA، والاعتماديات، وإعدادات HTTP Headers.

## 1. الملخص التنفيذي

| المجال | الحالة | الملاحظة الرئيسية |
|---|---|---|
| سلامة بيانات العميل وعدم المساس بها | **PASS** | لم تُمس قاعدة `black_white` أو ملف `.env` أو إعدادات XAMPP |
| عزل بيئة الاختبار | **PASS** (بعد الإصلاح) | اكتُشف غياب `TELEGRAM_ENABLED=false` في `phpunit.xml` وتم إصلاحه بفرض `force="true"` |
| الحماية من SQLi / XSS / Mass Assignment / Hardcoded Secrets | **PASS** | جميع استعلامات SQL الخام تستخدم Bindings؛ سطر `{!! !!}` واحد فقط في `layout.blade.php:58` محمي بـ `json_encode` الآمن؛ 0 توكنات Telegram مسرّبة في الكود |
| المصادقة والجلسات (`VerifyAccountSession`, `AccountController`) | **PASS** | تجديد Session ID عند الدخول، `session_version` لإبطال الجلسات القديمة، حظر `remember` لغير العملاء |
| استعادة كلمة المرور عبر المبيعات (`CustomerRecoveryService`) | **PASS** | رمز 64-hex عشوائي يُخزن كـ SHA-256 فقط، صلاحية 15 دقيقة، استخدام واحد، لا يُسجل الرمز أو الرابط في Audit Log، `Referrer-Policy: no-referrer` |
| الصلاحيات والـ IDOR (`AccountPolicy`, `Permissions`) | **PASS** | حماية خادمية كاملة عبر Gates/Policies؛ اعتماد/تعليق التجار محصور بالمالك (`owner`)؛ منع ترقية الموظف لصلاحياته |
| تتبع الطلبات (`OrderTrackingController`) | **PASS** | يتطلب رقم الطلب المرجعي + رقم الهاتف مع `hash_equals` وRate Limiting وجلسة تتبع تنتهي بعد 15 دقيقة |
| حماية Telegram (`TelegramOrderNotificationService`) | **PASS** | حجب التوكن في الأخطاء (`bot[REDACTED]/sendMessage`)، وجهة الإرسال من `config()` فقط، `Http::timeout(10)` |
| حماية النسخ الاحتياطية (`BackupService`, `BackupController`) | **PASS** (بعد الإصلاح) | أُضيف `DIRECTORY_SEPARATOR` في فحص بادئة المسار داخل `deleteBackupFileOnly()`؛ الاستعادة الحية معطلة بـ `503` |
| HTTP Security Headers (`SecurityHeaders`, `.htaccess`) | **PASS** (بعد الإصلاح) | أُضيف `Permissions-Policy: camera=(), microphone=(), geolocation=()` |
| تدقيق اعتماديات `npm audit` | **PASS** | `0` ثغرات |
| تدقيق اعتماديات `composer audit` | **PASS (مع توصية)** | `nesbot/carbon` `3.15.2 < 3.17.0` (`1 medium`, `1 low`) — الدوال المتأثرة غير مستخدمة في `app/`؛ يُوصى بالترقية بموافقة المالك |
| فرض HTTPS / HSTS / Secure Cookies في الإنتاج | **NOT TESTED** | بيئة التطوير المحلية تعمل على HTTP؛ يجب تفعيلها والتحقق منها في **DEP01** |

## 2. الإصلاحات الأمنية المنفذة (صغيرة وقابلة للتراجع)

1. **`phpunit.xml`** (**S01-VULN-01 — High Test-Isolation / Medium Leak Risk**): فرض `TELEGRAM_ENABLED=false` و`TELEGRAM_BOT_TOKEN=""` و`TELEGRAM_SALES_CHAT_ID=""` لمنع أي اختبار من إرسال طلبات HTTP حقيقية إلى `api.telegram.org`.
2. **`app/Services/BackupService.php`** (**S01-VULN-02 — Low**): إضافة `DIRECTORY_SEPARATOR` في فحص `str_starts_with($target, rtrim($managedRoot, '/\\').DIRECTORY_SEPARATOR)` لمنع حذف ملفات من مجلد شقيق يشترك في نفس البادئة.
3. **`app/Http/Middleware/SecurityHeaders.php`** (**S01-VULN-03 — Low / Defense-in-Depth**): إضافة ترويسة `Permissions-Policy: camera=(), microphone=(), geolocation=()`.
4. **`tests/Feature/S01SecurityHardeningTest.php`**: إضافة 4 اختبارات تراجع أمنية (`24 assertions`, كلها **PASS**).

## 3. ما يحتاج موافقة المالك (لم يُعدّل تلقائيًا)

- ترقية `nesbot/carbon` من `3.15.2` إلى `>=3.17.0` لمعالجة التحذيرين في `composer audit`.
- تشديد قيد إصدار `giggsey/libphonenumber-for-php-lite` (تحذير `composer validate --strict`).
- تفعيل `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` (اختياري), `HSTS`, و`CSP Report-Only` على بيئة الإنتاج فقط ضمن **DEP01**.
- تدوير توكن بوت Telegram قبل الإطلاق الإنتاجي.

## 4. تنويه موضوعي

لا يمكن الادعاء بأن أي موقع محمي بنسبة 100%. تقتصر النتائج المثبتة على النطاق المحلي المختبر (`d:\عطر`)، وتبقى إعدادات الاستضافة الحية (TLS، جدار الحماية، `DocumentRoot`, صلاحيات الملفات على الخادم) ضمن **DEP01**.
