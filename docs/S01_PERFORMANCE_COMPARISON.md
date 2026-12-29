# S01 — مقارنة الأداء بعد الإصلاحات الأمنية (Performance Comparison)

**التاريخ:** 2026-12-28

## 1. ملخص أثر التعديلات الأمنية

التعديلات المنفذة في **S01** محدودة جدًا ولا تضيف أي Middleware ثقيلة أو استعلامات قاعدة بيانات أو اتصالات خارجية:

| التعديل | أثر على DB Queries | أثر على الـ Bundle (JS/CSS) | أثر على زمن الاستجابة |
|---|---:|---:|---|
| فرض `TELEGRAM_ENABLED=false` في `phpunit.xml` | `0` | `0 B` | يحسّن زمن الاختبارات (إزالة مهلة `10s` عند عدم وجود إنترنت/عزل) |
| إضافة `Permissions-Policy` في `SecurityHeaders.php` | `0` | `0 B` | إضافة ترويسة HTTP نصية واحدة ثابتة (لا تُقاس كـ overhead) |
| إضافة `DIRECTORY_SEPARATOR` في `BackupService::deleteBackupFileOnly()` | `0` | `0 B` | مقارنة نصية في الذاكرة فقط عند حذف نسخة احتياطية |

## 2. أحجام الحزم (Vite Production Build — لم تتغير)

- `public/build/assets/app-DCGxwvNE.css`: `157.67 kB` (`gzip: 29.14 kB`)
- `public/build/assets/admin-Cx1lY6F5.css`: `66.23 kB` (`gzip: 12.11 kB`)
- `public/build/assets/app-drSihORu.js`: `112.67 kB` (`gzip: 37.26 kB`)
- `public/build/assets/admin-D3qXKsSN.js`: `38.90 kB` (`gzip: 10.05 kB`)
- عدد الوحدات: `94` وحدة — زمن البناء: `2.46s`.

## 3. مرجع قياسات القراءة المعزولة (من CONCURRENCY 01 قبل S01)

على `php -S 127.0.0.1:8199` (قاعدة `black_white_concurrency`):
- تزامن `1`: `Avg 14.3ms` | `P50 12.0ms` | `P95 26.5ms` | `Avg TTFB 12.1ms` | `0%` أخطاء.
- تزامن `5`: `Avg 18.5ms` | `P50 19.8ms` | `P95 21.2ms` | `Avg TTFB 17.8ms` | `0%` أخطاء.
- تزامن `10`: `Avg 56.0ms` | `P50 59.4ms` | `P95 69.5ms` | `Avg TTFB 55.0ms` | `0%` أخطاء.
- تزامن `20`: `Avg 78.0ms` | `P50 79.6ms` | `P95 105.1ms` | `Avg TTFB 77.2ms` | `0%` أخطاء.

> **ملاحظة موضوعية:** لم يُعَد قياس HTTP بعد S01 لأن التعديلات لم تمس أي مسار قراءة أو استعلام أو حزمة أصول (`0` استعلامات إضافية، `0 B` إضافية). لا يُدّعى تحسّن في الأداء الإنتاجي دون قياس على الاستضافة الحية ضمن **DEP01**.
