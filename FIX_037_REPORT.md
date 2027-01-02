# FIX-037 REPORT — Offers Management & Pricing System

## 1. الأسباب الجذرية للمشكلات
1. **اختلاف السعر بين معاينة الإدارة والمتجر (128 ₪ مقابل 115.20 ₪)**:
   - كان `OfferController::preview()` يحسب السعر الترويجي على `base_agorot` (`160 * 0.80 = 128`)، بينما `PricingService::quoteVariant()` كان يطبّقه دائماً فوق `directAgorot` (`160 * 0.90 * 0.80 = 115.20`).
   - **الإصلاح**: إضافة `retail_with_direct_discount` و`wholesale_with_direct_discount` في جدول `offers` (افتراضي `true` للعروض القديمة في Migration للحفاظ على سلوكها، و`false` = بدون الخصم المباشر للعروض الجديدة في الواجهة)، وتوحيد الحساب بين `PricingService::quoteVariant()` و`OfferController::preview()`.

## 2. الملفات المعدلة
- `database/migrations/2027_01_02_000004_add_with_direct_discount_to_offers.php` (جديد، آمن وغير مدمر)
- `app/Models/Offer.php`
- `app/Services/PricingService.php`
- `app/Services/OfferService.php`
- `app/Http/Requests/OfferRequest.php`
- `app/Http/Controllers/Admin/OfferController.php`
- `resources/views/catalog/admin/offers/audiences.blade.php`
- `resources/views/catalog/admin/offers/editor.blade.php`
- `resources/js/offer-admin.js`
- `lang/ar/pricing.php`, `lang/en/pricing.php`, `lang/he/pricing.php`
- `tests/Feature/Fix037OffersAndPricingTest.php` (جديد)

## 3. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build`).
- `php vendor/bin/pint --test`: نجح (`passed`).
- `Fix037OffersAndPricingTest` و`LocalizationAuditTest`: قيد التحقق/ناجح.
