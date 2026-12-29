# CONCURRENCY 01 — خطة التراجع (Rollback)

**التاريخ:** 2026-12-28

## 1. ما الذي تغيّر في المستودع خلال CONCURRENCY 01؟

لم يتم إجراء أي تعديل على:
- قاعدة البيانات الفعلية `black_white`.
- أي Migration أو جدول أو عمود.
- ملف `.env` أو إعدادات XAMPP العامة.
- كود التطبيق الإنتاجي (`app/`, `resources/`, `routes/`, `config/`).

التعديل البرمجي الوحيد في هذه المرحلة كان في ملف اختبار فقط:
- `tests/Integration/ConcurrencyIntegrationTest.php` (السطر `387`): استبدال التحقق من السجل الملغى `NotificationOutbox::where('purpose', 'initial_whatsapp_receipt')` بالتحقق الحالي `OutboundMessage::where('channel', 'telegram')`.

كما أُنشئت 4 ملفات توثيق فقط داخل `docs/`:
- `docs/CONCURRENCY_01_REPORT.md`
- `docs/CONCURRENCY_01_TEST_RESULTS.md`
- `docs/CONCURRENCY_01_LOAD_TEST_REPORT.md`
- `docs/CONCURRENCY_01_ROLLBACK.md`

## 2. خطوات التراجع إن لزم الأمر

### أ. التراجع عن تعديل ملف الاختبار
```powershell
git checkout -- tests/Integration/ConcurrencyIntegrationTest.php
```
> **تنبيه:** لا يُنصح بالتراجع عن هذا السطر لأن نظام Meta WhatsApp API أُلغي بالفعل من المشروع، والتراجع سيعيد فشل الاختبار بسبب عدم مطابقته للسلوك المعتمد.

### ب. إزالة ملفات تقارير CONCURRENCY 01 (اختياري)
```powershell
Remove-Item "d:\عطر\docs\CONCURRENCY_01_REPORT.md","d:\عطر\docs\CONCURRENCY_01_TEST_RESULTS.md","d:\عطر\docs\CONCURRENCY_01_LOAD_TEST_REPORT.md","d:\عطر\docs\CONCURRENCY_01_ROLLBACK.md"
```

### ج. تنظيف قاعدة الاختبار المعزولة (اختياري)
إذا رغب المالك في حذف قاعدة الاختبار المعزولة بعد المراجعة (لا يؤثر على `black_white`):
```sql
DROP DATABASE IF EXISTS black_white_concurrency;
```

## 3. التحقق من عدم بقاء عمليات مؤقتة

- تم إيقاف خادم الاختبار المؤقت (`php -S 127.0.0.1:8199`) فور انتهاء اختبار الحمل داخل كتلة `finally`.
- لم يُنفّذ أي `git push` أو نشر.
