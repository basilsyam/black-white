# FINAL FIX 01 REPORT
**Project:** BLACK & WHITE (Laravel 12.77.0 / PHP 8.4.29 / MariaDB 10.4.32 / Vite 7.3.8)  
**Date:** 2026-12-30  

---

## 1. ملخص نتائج مجموعات الإصلاح

| # | المجموعة | الحالة | الدليل |
| --- | --- | :---: | --- |
| **01** | **Baseline & Git Safety** | `PASS` | تم الحفاظ على جميع التعديلات السابقة دون الكتابة فوقها؛ `ClientUpdate*` baseline = `11 passed, 103 assertions`. |
| **02** | **Purchase Limit Regression (`CLIENT UPDATE 01` ↔ `02`)** | `PASS` | أُزيل الرقم الثابت `2` من [OrderEditorService.php](file:///D:/عطر/app/Services/OrderEditorService.php#L363-L408) ورُبط مباشرة بالسياسة المركزية `CouponService::evaluateRetailPerfumeLimits()` (`StoreSetting::effectiveRetailPerfumeLimit()` + `allow_limit_exception` + `exception_max_quantity`). تم التحقق أن تعديل السعر فقط على طلب تاريخي بعد انتهاء عرضه لا يُرفض، وأن الهدايا لا تُحسب ضمن الحد، وأن الجملة غير مقيدة. |
| **03** | **Composer Security Patches** | `PASS` | تحديث مستهدف بأقل تغييرات (`--minimal-changes`):<br>• `egulias/email-validator`: `4.0.5 => 4.0.7`<br>• `league/commonmark`: `2.11.1 => 2.13.0`<br>• `nesbot/carbon`: `3.15.2 => 3.17.0`<br>• `nette/utils`: `v4.1.6 => v4.1.7`<br>النتيجة: `composer audit` = **`No security vulnerability advisories found.`** و`composer validate` = `valid` و`composer check-platform-reqs` = `success`. |
| **04** | **Backup Coverage (`config/backup.php`)** | `PASS` | أُضيفت الجداول الدائمة المفقودة إلى `included_tables` في [config/backup.php](file:///D:/عطر/config/backup.php#L31-L72): `store_settings`, `promotional_offer_merchants`, `home_curated_items`, `home_curation_audits`, `home_price_filters`, `home_section_configs`. وتم الإبقاء على استبعاد الجداول المؤقتة والحساسة: `sessions`, `password_reset_tokens`, `customer_password_recovery_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `product_image_upload_commands`, `backup_records`, `restore_audits`. |
| **05** | **Security Headers & Dark Mode Surface Fix** | `PASS` | تم تحديث [SecurityHeaders.php](file:///D:/عطر/app/Http/Middleware/SecurityHeaders.php#L27-L44) لإرسال `Strict-Transport-Security` عند `HTTPS` فقط (`$request->isSecure()`، لا يُفعل على HTTP المحلي) ودعم `Content-Security-Policy-Report-Only` عبر `config('app.csp_report_only')`. كما تم إصلاح خلل التباين في الوضع الليلي بتعريف `--f01-surface` في [f01.css](file:///D:/عطر/resources/css/f01.css#L1-L9) و[admin.css](file:///D:/عطر/resources/css/admin.css#L1030-L1034) و[f15-f16.css](file:///D:/عطر/resources/css/f15-f16.css#L357-L363). |
| **06** | **Order Editor Rate Limiting** | `PASS` | أُضيفت محددات معدل مرتبطة بالمستخدم المصادق عليه في [AppServiceProvider.php](file:///D:/عطر/app/Providers/AppServiceProvider.php#L70-L72) وطُبّقت على مسارات `orders.editor.*` في [routes/web.php](file:///D:/عطر/routes/web.php#L429-L440): `order-editor-read` (`60/min`), `order-editor-preview` (`30/min`), `order-editor-apply` (`15/min`). |
| **07** | **Performance Verification** | `PASS (with note)` | موثق بالكامل في [PERFORMANCE_AND_LOCALIZATION_FINAL_REPORT.md](file:///D:/عطر/PERFORMANCE_AND_LOCALIZATION_FINAL_REPORT.md): الرئيسية `78 → 42` استعلام SQL، `Home /` Warm `906.52ms → 138.21ms` (بيئة القياس المعزولة)، وتجميع طلبات السلة والمفضلة في الفرونت. |
| **08** | **MariaDB InnoDB Concurrency** | `NOT RUN` | خادم MariaDB المعزول للاختبارات (`phpunit.mysql.xml` على منفذ `33317`) غير مشغّل محليًا. اختبارات SQLite لا تُعد إثباتًا لتزامن InnoDB. |

---

## 2. نتائج الاختبارات والفحوصات النهائية
- `ClientUpdate02OrderEditorTest`: **8 passed (65 assertions)** (يشمل اختبار `test_dynamic_retail_perfume_limit_and_offer_exceptions_in_order_editor`)
- `AuthRecovery01Test`: **6 passed (108 assertions)**
- `LocalizationAuditTest`: **5 passed** (تحقق بعد تغليف `BLACK`/`WHITE` في قوالب `/a`)
- Full PHPUnit Suite (`artisan test --compact`): **184 passed, 1 skipped (`LocalPerfProbeTest`), 2094 assertions** قبل إصلاح `BLACK` في قالب `/a` مباشرة
- `node --test tests/pwa-cache.test.cjs`: **2 passed, 0 failed**
- `npm run build`: **PASS** (`95 modules transformed`, `2.94s`)
- `composer audit`: **0 vulnerabilities**
- `npm audit --omit=dev --audit-level=moderate`: **0 vulnerabilities**

---

## 3. بنود تحتاج تحققًا يدويًا بعد النشر على Hostinger
- تفعيل `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `APP_URL=https://...`.
- تفعيل `Zend OPcache` وتشغيل `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
- التحقق من تفعيل `CSP` (`Content-Security-Policy-Report-Only`) قبل فرضه، والتحقق من SSL/HTTPS قبل اعتماد `HSTS`.
- تشغيل اختبارات التزامن على نسخة MariaDB معزولة (`phpunit.mysql.xml`).
