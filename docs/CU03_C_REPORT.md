# CU03-C Report — Excel Import Contract & Interactive Preview
- **Status:** COMPLETED.
- **Contract:** [Cu03ExcelContract.php](file:///D:/عطر/app/Support/Cu03ExcelContract.php) — exact 31-column canonical order, 4 sheets (`المنتجات`, `أمثلة`, `التعليمات`, `المراجع`), template version `cu03-v1`.
- **Service:** [ProductImportExportService.php](file:///D:/عطر/app/Services/ProductImportExportService.php):
  - Archive safety: 15 MB max, ZIP bomb guard (120 MB uncompressed cap), path traversal rejection, macro (`vbaProject.bin`) rejection, `setReadDataOnly(true)`.
  - Preview-first workflow: zero live DB mutations during upload; stores `original_values`, `database_values`, `proposed_values`, `errors`, `warnings`.
  - Inline correction (`correctRow`), bounded per-group transactions on approve, durable `InventoryService` idempotency key (`cu03-import:{op_uuid}:row:{row}:variant:{vid}:add`).
  - Same-batch directional related product SKU resolution.
  - Export unresolved rows with separate `Errors` sheet.
- **Controller & Views:** `ProductImportExportController` + `resources/views/catalog/admin/import-export/{index,show}.blade.php`.
