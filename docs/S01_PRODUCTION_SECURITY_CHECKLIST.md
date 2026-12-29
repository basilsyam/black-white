# S01 — قائمة التحقق الأمني للإنتاج (Production Security Checklist — DEP01)

هذه القائمة مخصصة للتنفيذ والتحقق على بيئة الاستضافة الإنتاجية (Hostinger أو ما يماثلها) ضمن مرحلة **DEP01** فقط، ولا يجوز فرض عناصر HTTPS/HSTS منها على XAMPP المحلي:

- [ ] **تدوير توكن Telegram Bot:** إنشاء توكن جديد عبر BotFather قبل الإطلاق، ووضعه في بيئة الإنتاج فقط (عدم وضعه في Git أو الوثائق).
- [ ] **إعدادات `.env` الإنتاجية:**
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `APP_URL=https://<production-domain>`
  - `SESSION_SECURE_COOKIE=true`
  - `SESSION_HTTP_ONLY=true`
  - `SESSION_SAME_SITE=lax`
- [ ] **DocumentRoot:** توجيه نطاق الويب إلى مجلد `public/` فقط، والتحقق من أن `.env` و`.git/` و`storage/` و`vendor/` تعيد `403`/`404`.
- [ ] **HTTPS وHSTS:** تفعيل شهادة TLS صالحة، وإعادة توجيه HTTP → HTTPS، ثم تفعيل `Strict-Transport-Security` تدريجيًا.
- [ ] **CSP تدريجي:** اختبار `Content-Security-Policy-Report-Only` أولًا للتحقق من عدم كسر الفيديو، الخطوط المحلية، الصور، AJAX، وPWA قبل الفرض.
- [ ] **Queue Worker / Cron:** ضبط `php artisan queue:work --stop-when-empty` عبر Cron Job (كل دقيقة) على الاستضافة المشتركة لمعالجة إشعارات Telegram بأمان.
- [ ] **مستخدم قاعدة بيانات بصلاحيات محدودة:** عدم استخدام `root` في الإنتاج؛ منح تطبيق Laravel الصلاحيات اللازمة على قاعدته فقط.
- [ ] **النسخ الاحتياطية:** التأكد من حفظ النسخ في `storage/app/private/backups` (خارج `public/`)، وتنفيذ اختبار استعادة كامل يدويًا على قاعدة منفصلة قبل الإطلاق.
- [ ] **ترقية `nesbot/carbon`:** بعد موافقة المالك، الترقية إلى `>=3.17.0` وإعادة تشغيل الاختبارات.
- [ ] **الاحتفاظ بـ Directory Listing مغلقًا:** التحقق من `Options -Indexes` في `public/.htaccess`.
- [ ] **تذكير — Cloudflare Free CDN (طلب المالك):** ربط الدومين بخطة Cloudflare المجانية لتسريع الملفات الثابتة (`public/build/assets/*`، صور WebP، الخطوط) + Brotli + SSL/HTTPS، مع **إبقاء الصفحات الديناميكية بدون كاش** (احترام `Cache-Control: private, no-store` وعدم تفعيل `Cache Everything` على كل الموقع لحماية أسعار الجملة وحسابات العملاء ولوحة الإدارة).
