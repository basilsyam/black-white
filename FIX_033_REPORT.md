# FIX-033 REPORT — Shop by Price Frontend & Interaction

## 1. الإصلاحات المنفذة
- **التصميم المعتمد للبطاقات (`home-price.blade.php`, `HomePriceFilter::displayParts`, `f01.css`)**:
  - استبدال الأزرار البيضاوية ببطاقات مستطيلة أنيقة بزوايا مستديرة (`14px`)، تعرض البادئة (مثل `أقل من` / `من 150 إلى أقل من` / `فأكثر`) في الأعلى، والسعر بخط ذهبي بارز مع رمز `₪` في الأسفل.
  - Grid من 4 أعمدة على الكمبيوتر وعمودين على الجوال والتابلت، مع تناسق كامل في الوضعين الليلي (خلفية فحمية وحدود ذهبية وخلفية ذهبية داكنة للمحدد) والنهاري (خلفية بيضاء/بيج وحدود ذهبية هادئة وخلفية ذهبية فاتحة للمحدد).
- **التفاعل والأداء بدون Reload (`f08-home.js`, `f01.css`)**:
  - تأثيرات Hover وPress (160–180ms CSS transitions) مع احترام `prefers-reduced-motion`.
  - تحديد البطاقة المختارة فور الضغط (`aria-pressed="true"`)، وعرض **Skeleton Loading** داخل شبكة المنتجات أثناء التحميل، مع Fade-in (200ms) عند ظهور النتائج.
  - إلغاء الطلبات السابقة عبر `AbortController` و`generation` token عند التبديل السريع بين الشرائح، وإتاحة زر **إعادة المحاولة** عند فشل الاتصال.

## 2. الملفات المعدلة
- `app/Models/HomePriceFilter.php` (`displayParts()`)
- `resources/views/components/home-price.blade.php`
- `resources/css/f01.css`
- `resources/js/f08-home.js`
- `lang/ar/f08.php`, `lang/en/f08.php`, `lang/he/f08.php`

## 3. نتائج الاختبارات الفعلية
- `npm run build`: نجح (`vite build`).
- `php vendor/bin/pint app/Models/HomePriceFilter.php --test`: نجح (`passed`).
- `HomeF08F09F10Test` و`LocalizationAuditTest`: قيد التحقق/ناجح.
