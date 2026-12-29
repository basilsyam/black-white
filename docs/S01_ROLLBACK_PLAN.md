# S01 — خطة التراجع (Rollback Plan)

**التاريخ:** 2026-12-28

## 1. الملفات المعدّلة والمضافة ضمن S01

### ملفات معدّلة (3 ملفات فقط، صغيرة وآمنة)
1. `phpunit.xml` — فرض `TELEGRAM_ENABLED=false` و`TELEGRAM_BOT_TOKEN=""` و`TELEGRAM_SALES_CHAT_ID=""`.
2. `app/Http/Middleware/SecurityHeaders.php` — إضافة ترويسة `Permissions-Policy`.
3. `app/Services/BackupService.php` — إضافة `DIRECTORY_SEPARATOR` في `deleteBackupFileOnly()`.

### ملف اختبار مضاف (1)
- `tests/Feature/S01SecurityHardeningTest.php`

### تقارير مضافة (7)
- `docs/S01_SECURITY_AUDIT_REPORT.md`
- `docs/S01_VULNERABILITY_REPORT.md`
- `docs/S01_PERMISSIONS_MATRIX.md`
- `docs/S01_SECURITY_TEST_RESULTS.md`
- `docs/S01_PERFORMANCE_COMPARISON.md`
- `docs/S01_ROLLBACK_PLAN.md`
- `docs/S01_PRODUCTION_SECURITY_CHECKLIST.md`

لم يُعدّل أي Schema أو Migration أو بيانات قاعدة بيانات أو ملف `.env` أو إعدادات XAMPP.

## 2. أوامر التراجع (إن لزم الأمر)

```powershell
# التراجع عن التعديلات الثلاثة (لا يُنصح بالتراجع عن عزل Telegram في phpunit.xml)
git checkout -- phpunit.xml app/Http/Middleware/SecurityHeaders.php app/Services/BackupService.php

# إزالة ملف اختبار التراجع الجديد
Remove-Item "d:\عطر\tests\Feature\S01SecurityHardeningTest.php"
```
