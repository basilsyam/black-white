# S01 — نتائج الاختبارات الأمنية (Security Test Results)

**التاريخ:** 2026-12-28

## 1. قبل الإصلاح (Baseline)

| الأداة / الحزمة | النتيجة | التفاصيل |
|---|---|---|
| `vendor/bin/pint --test` | **PASS** | لا مخالفات تنسيق |
| `node tests/pwa-cache.test.cjs` | **PASS** | `2/2` ناجح (`164.8ms`) |
| `npm run build` (Vite Production) | **PASS** | `94` وحدة، `2.46s` |
| `npm audit` | **PASS** | `0` ثغرات (`prod: 1, dev: 163`) |
| `composer validate --strict` | **PASS** (مع تحذير) | صالح؛ تحذير واحد على قيد الإصدار الدقيق `9.0` لـ `giggsey/libphonenumber-for-php-lite` |
| `composer audit` | **FAIL (تحذيران Dependency)** | `nesbot/carbon` `3.15.2 < 3.17.0` (`1 medium`, `1 low`) — غير مستخدمة في `app/` |
| `vendor/bin/phpunit --display-skipped` | **FAIL (1 خطأ عزل Telegram)** | `160` اختبار، `1770` Assertion، **`1` Error** (`C01PolicyUxTest` بسبب غياب `TELEGRAM_ENABLED=false` في `phpunit.xml`)، `1` متخطى (`LocalPerfProbeTest::test_probe`) |

## 2. بعد الإصلاحات الأمنية

| الاختبار / الأداة | النتيجة | التفاصيل |
|---|---|---|
| `vendor/bin/phpunit --display-skipped` (الحزمة الكاملة بعد الإصلاح) | **PASS** | `164` اختبار، `1806` Assertion، `0` فشل، `0` أخطاء، `1` متخطى (`LocalPerfProbeTest::test_probe`) في **`00:20.513`** (مقارنةً بـ `02:16.583` قبل عزل Telegram) |
| `vendor/bin/phpunit tests/Feature/C01PolicyUxTest.php` | **PASS** | `3/3`, `27 assertions`, `3.861s` (عزل تام عن Telegram API) |
| `vendor/bin/phpunit tests/Feature/S01SecurityHardeningTest.php` | **PASS** | `4/4`, `24 assertions`, `3.024s` (SecurityHeaders + Permissions-Policy، رفض حذف مسار مجلد شقيق، حماية مسارات الإدارة/النسخ الاحتياطي) |
| فحص صياغة JavaScript (`node --check resources/js/**/*.js`) | **PASS** | `JS_SYNTAX_OK` |
| `vendor/bin/pint --test` (كامل المشروع) | **PASS** | لا مخالفات تنسيق |
| `node tests/pwa-cache.test.cjs` | **PASS** | `2/2` ناجح (`83.2ms`) |
| `ConcurrencyIntegrationTest` (MariaDB InnoDB — تم في CONCURRENCY 01) | **PASS** | `13/13` ناجح على قاعدة `black_white_concurrency` المعزولة |

## 3. سبب الاختبار المتخطى

- `Tests\Feature\LocalPerfProbeTest::test_probe`: يتطلب `BW_PERF_PROBE=1` (اختبار قياس يدوي).

## 4. اختبارات لم تُنفّذ ضمن S01

| الاختبار | الحالة | السبب |
|---|---|---|
| فحص HTTPS / HSTS / `Secure` Cookie الفعلي | **NOT TESTED** | بيئة التطوير المحلية (XAMPP) تعمل عبر HTTP؛ يُختبر على الاستضافة في **DEP01** |
| اختبار استعادة نسخة احتياطية كاملة فوق قاعدة بيانات تجريبية جديدة | **NOT TESTED** | الاستعادة الحية معطلة بـ `503` لحماية البيانات؛ تُختبر يدويًا في **DEP01** على قاعدة منفصلة |
| اختبار اختراق خارجي / Dynamic Scanner (مثل OWASP ZAP) | **NOT TESTED** | محظور استخدام أدوات فحص عدوانية ضمن قيود المرحلة |
