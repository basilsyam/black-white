# CU03-D Report — Excel Export & Templates
- **Status:** COMPLETED.
- **Modes implemented** in `ProductImportExportService::buildWorkbook()` & `ProductImportExportController`:
  1. Empty 31-column XLSX template with 4 sheets (`المنتجات`, `أمثلة`, `التعليمات`, live `المراجع` from DB brands/categories/classifications).
  2. Export products with `added_quantity = 0`.
  3. Export products with actual stock snapshot (`mode=actual_stock`).
  4. Selected product IDs filter (`product_ids[]`).
  5. Filtered products (`brand_id`, `audience`, `status`).
  6. Unresolved import rows with separate `Errors` sheet.
- **Security:** Formula-injection sanitization (`Cu03ExcelContract::sanitizeCellValue`) and `DataType::TYPE_STRING` preserving leading zeros in SKU & barcode.
