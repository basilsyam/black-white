# CU03-B Report — Product Images & Storefront Integration
- **Status:** COMPLETED.
- **Completed:**
  - Bulk missing-images workspace route `/admin/products/missing-images` (`ProductImportExportController::missingImages`) + [missing-images.blade.php](file:///D:/عطر/resources/views/catalog/admin/products/missing-images.blade.php).
  - Strict per-locale fragrance notes display on [show.blade.php](file:///D:/عطر/resources/views/catalog/storefront/show.blade.php) (perfumes only, NO cross-language fallback, hides empty stages & section).
  - Manual directional related products prioritized FIRST in `CatalogService::similarProducts()` (limit `12`, auto-fill remaining respecting audience/publication/stock).
  - Imported products stay `draft` until images are uploaded and explicitly published.
- **Safety:** Existing image gallery, WebP optimization, and homepage video untouched.
