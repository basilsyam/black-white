# CU03 — تقرير القبول والجودة النهائي (FINAL QA & ACCEPTANCE)

**المشروع:** BLACK & WHITE (`D:\عطر`)  
**التاريخ:** 2026-12-31  
**النطاق:** فحص قبول مستقل، أمان، أداء، ومراجعة ارتداد (للقراءة والاختبار والتقرير **فقط** — بدون تعديل أي كود إنتاجي أو قاعدة بيانات `black_white`).

---

## 1. القرار النهائي (Acceptance Gate)

> **القرار: `NO-GO`** (غير جاهز للاعتماد التجاري أو الترحيل على `black_white` أو النشر حتى تُصلح البنود الحرجة والعالية الموثقة في [CU03_FINDINGS_REGISTER.md](file:///D:/عطر/docs/CU03_FINDINGS_REGISTER.md)).

### ملخص الأسباب الرئيسية للـ `NO-GO`
1. **عقد رؤوس أعمدة Excel الرسمي غير مطابق (`CU03-QA-001` — Critical):** الكود يفرض رؤوسًا إنجليزية (`Group Code`, `SKU`, `Arabic Name`...) بدل الرؤوس الرسمية المختلطة المطلوبة من المالك (`رمز المجموعة`, `رقم المنتج SKU`, `الباركود`, `الاسم العربي`, `English name`, `שם המוצר בעברית`...).
2. **اختبارات تزامن MariaDB InnoDB غير منفّذة (`CU03-QA-011` — Critical Gate):** الاختبارات المحلية جرت على `SQLite :memory:` فقط.
3. **نقص 6 جداول CU03 دائمة في `config/backup.php` (`CU03-QA-002` — High).**
4. **واجهات إدارية جوهرية غير مكتملة (`CU03-QA-003`..`006` — High):** غياب روابط `admin-nav`، غياب البحث الإداري بـSKU/الباركود/الماركة، غياب نموذج التصحيح التفاعلي داخل شاشة المعاينة، غياب حقول الملاحظات العطرية والتصنيفات والمنتجات المرتبطة في نموذج المنتج اليدوي.
5. **غياب منع تعارض العروض عند تغيير الجمهور وغياب تحذير إعادة استيراد المخزون الفعلي (`CU03-QA-007` — High).**
6. **أداء اعتماد Excel الفعلي (`CU03-QA-012` — Medium/High Risk):** `approveValidRows()` يُطلق ~`14` استعلام SQL لكل صف (`14,003 Q` لـ1,000 صف / `24.9s`) ويستهلك `254 MB` في مرحلة `stageUpload()` لـ10,000 صف.

---

## 2. البيئة وخط الأساس المُتحقق منه فعليًا
- **PHP:** `8.4.29 (cli ZTS)` | **Laravel:** `12.77.0` | **Composer:** `2.10.3` | **Node:** `v26.14.0`
- **Git Branch:** `main` (`183` سطر في `git status --short` تشمل تعديلات المالك السابقة — محفوظة بالكامل دون تعديل).
- **اختبارات الخط الأساس المعزولة (SQLite `:memory:`):**
  - `php artisan test --compact`: **`193 passed, 0 failed, 1 skipped (LocalPerfProbeTest), 2439 assertions`** (`113.94s`)
  - `composer audit --no-interaction`: **`No security vulnerability advisories found.`**
  - `composer validate --no-check-publish`: **`valid`** (تحذير غير مانع حول `giggsey/libphonenumber-for-php-lite: 9.0`).
  - `composer check-platform-reqs`: **`success`** (بما في ذلك `ext-zip`, `ext-xmlreader`, `ext-gd`).
  - `npm audit --omit=dev --audit-level=moderate`: **`found 0 vulnerabilities`**
  - `node --test tests/pwa-cache.test.cjs`: **`2 passed, 0 failed`** (`451.8ms`)
  - `vendor/bin/pint --test` (على ملفات CU03 الجديدة فقط): **`passed`**

---

## 3. مصفوفة نتائج القبول (Acceptance Matrix)

| ID | المتطلب | الاختبار / الدليل | النتيجة الفعلية | الحالة | رقم الملاحظة |
| --- | --- | --- | --- | :---: | --- |
| **QA-01** | عزل قاعدة `black_white` و`OSSIY` | `phpunit.xml` + `git status` | لم تُلمس `black_white` ولا `OSSIY` ولا `.env` | `PASS` | — |
| **QA-02** | عقد الـ31 عمودًا (رؤوس رسمية) | [Cu03ExcelContract.php](file:///D:/عطر/app/Support/Cu03ExcelContract.php) | الرؤوس إنجليزية فقط ولا تطابق الرؤوس الرسمية المختلطة | `FAIL` | `CU03-QA-001` |
| **QA-03** | إخفاء `SKU` و`internal_code` علنًا | `ClientUpdate03PublicCatalogTest` | محذوفان من JSON/JSON-LD العام | `PASS` | — |
| **QA-04** | الجمهور والأسعار و`N/n` والخصم المباشر | `ClientUpdate03PublicCatalogTest` | `200 → 180 (10%)` صحيح، `N/N` و`100%` مرفوضان | `PASS` | — |
| **QA-05** | منع تغيير الجمهور عند تعارض عرض قائم | فحص `CatalogService` & `ProductImportExportService` | غير مطبّق | `FAIL` | `CU03-QA-007` |
| **QA-06** | بحث الإدارة بـSKU/باركود/ماركة | [ProductController.php](file:///D:/عطر/app/Http/Controllers/Admin/ProductController.php#L48-L55) | يبحث في الاسم و`internal_code` فقط | `FAIL` | `CU03-QA-004` |
| **QA-07** | نموذج المنتج اليدوي (notes/classifications/related) | `resources/views/catalog/admin/products/form.blade.php` | الحقول غير موجودة في النموذج اليدوي | `FAIL` | `CU03-QA-006` |
| **QA-08** | التصنيفات الديناميكية والـaliases | `ClientUpdate03FullWorkflowTest` | الخدمة تعمل (`الجنس: رجالي`=`Sex: men`=`מגדר: גברים`)، لكن لا توجد شاشة إدارة أو فلاتر متجر | `PARTIAL` | `CU03-QA-008` |
| **QA-09** | الملاحظات العطرية strict per-locale | `ClientUpdate03FullWorkflowTest` + `show.blade.php` | مخفية عند الفراغ وبلا fallback على المتجر، لكن لا يمكن إدخالها يدويًا | `PARTIAL` | `CU03-QA-006` |
| **QA-10** | المنتجات المرتبطة يدويًا + 12 نتيجة | `ClientUpdate03FullWorkflowTest` + `CatalogService` | تعمل من Excel والباك، لكن بلا واجهة اختيار يدوي | `PARTIAL` | `CU03-QA-006` |
| **QA-11** | مساحة الصور الناقصة | `missing-images.blade.php` | تعرض روابط لصفحة المنتج بدل الرفع المباشر من نفس الصفحة | `PARTIAL` | `CU03-QA-009` |
| **QA-12** | معاينة الاستيراد والتصحيح التفاعلي | `import-export/show.blade.php` | الجدول للعرض فقط؛ لا توجد واجهة تعديل صفوف أو diff | `FAIL` | `CU03-QA-005` |
| **QA-13** | زيادة المخزون وعدم التكرار (Idempotency) | `ClientUpdate03FullWorkflowTest` | `approveValidRows` لم يضاعف المخزون عند الإعادة على SQLite | `PASS` | — |
| **QA-14** | تحذير إعادة استيراد `actual_stock` | `ProductImportExportService::buildWorkbook` | غير موجود | `FAIL` | `CU03-QA-007` |
| **QA-15** | تغطية `config/backup.php` لجداول CU03 | [config/backup.php](file:///D:/عطر/config/backup.php) | ينقصه 6 جداول CU03 جديدة | `FAIL` | `CU03-QA-002` |
| **QA-16** | روابط لوحة الإدارة لـCU03 | `admin-nav.blade.php` | غير مضافة | `FAIL` | `CU03-QA-003` |
| **QA-17** | تزامن MariaDB InnoDB الحقيقي | فحص محلي | غير منفّذ (قاعدة MariaDB المعزولة غير متاحة بالاختبار الآلي هنا) | `BLOCKED` | `CU03-QA-011` |
| **QA-18** | فحص أمان الصيغ والحزم وPWA | `composer audit`, `npm audit`, `pwa-cache.test.cjs` | `0` ثغرات + `sanitizeCellValue` يعمل | `PASS` | — |
| **QA-19** | الترجمة `ar/en/he` + RTL/LTR | `LocalizationAuditTest` | `5/5` (`137 assertions`) ضمن Full Suite | `PASS` | — |

---

## 4. فحص ملفات QA الثمانية (`D:\عطر\tests\Fixtures\cu03\`)
جميع الملفات الثمانية موجودة وقابلة للقراءة، لكنها تستخدم **الرؤوس الإنجليزية** المطابقة لـ`Cu03ExcelContract::HEADERS` الحالي (`MATCHES_CODE_ENGLISH`) وليست الرؤوس الرسمية المختلطة المطلوبة في القسم 04:
- `01_VALID_PRODUCTS.xlsx` (`9,885 B`, 4 أوراق, صفّان)
- `02_INVALID_PRODUCTS.xlsx` (`9,854 B`, 4 أوراق, 4 صفوف)
- `03_UPDATE_EXISTING_PRODUCTS.xlsx` (`9,750 B`, 4 أوراق, صف واحد)
- `04_MULTIPLE_SIZES.xlsx` (`9,813 B`, 4 أوراق, صفّان)
- `05_TRANSLATIONS_AND_FILTERS.xlsx` (`9,813 B`, 4 أوراق, صف واحد)
- `06_RELATED_PRODUCTS.xlsx` (`9,789 B`, 4 أوراق, صفّان)
- `07_STOCK_AND_DUPLICATES.xlsx` (`9,793 B`, 4 أوراق, صفّان)
- `08_PERFORMANCE_10000.xlsx` (`237,322 B`, ورقة `المنتجات` فقط, `10,000` صف)

---

## 5. قياسات الأداء الفعلية (تمييز Generation vs End-to-End)

التقرير السابق (`77.7 / 945 / 1195.5 ms`) كان يقيس **توليد الملف فقط** وليس الاستيراد الكامل!  
القياسات الفعلية الجديدة على **`SQLite :memory:` المعزولة** (`PHP 8.4.29 CLI`, دون تغيير كود):

| الحجم | Stage (رفع+قراءة+تحقق+تخزين) | Approve (كتابة DB + مخزون) | الإجمالي الفعلي E2E | السرعة | ذروة الذاكرة |
| --- | ---: | ---: | ---: | ---: | ---: |
| **100 صف** | `632.3 ms` (`8 Q`) | `2,853.3 ms` (`1,403 Q`) | **`3,485.6 ms`** | **`28.7 rows/sec`** | **`94 MB`** |
| **1,000 صف** | `2,104.0 ms` (`11 Q`) | `24,928.9 ms` (`14,003 Q`) | **`27,032.9 ms`** | **`37.0 rows/sec`** | **`100 MB`** |
| **10,000 صف** | **`10,254.4 ms` (`47 Q`)** | *غير منفّذ (مخاطر timeout في طلب واحد)* | — | — | **`254 MB` (stage فقط)** |

---

## 6. التحقق من السلامة
- قاعدة `black_white`: **لم تُمسّ ولم تُهاجَر**.
- مشروع `OSSIY`: **لم يُلمس**.
- `.env` والإعدادات العالمية لـApache/MariaDB/WinNAT: **لم تُعدّل**.
- الكود الإنتاجي: **لم يُعدّل** خلال مرحلة QA هذه.
- الإشعارات الحقيقية (Telegram/SMTP): **معطلة**.
- `git push` / النشر: **لم يُنفّذ**.
