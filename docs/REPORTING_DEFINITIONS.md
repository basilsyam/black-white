# Reporting Definitions & Excel Export Contract

Stage 12 tests verified dashboard totals and formula-safe XLSX exports on disposable MariaDB. High-volume report performance remains unmeasured.

## 1. Date & Timezone Semantics
- All timestamps are persisted in UTC and converted using `Asia/Hebron` for reporting boundaries (`ReportingService::resolveDateRange`).
- **Submitted Order Value:** Sum of `orders.final_total_agorot` where `submitted_at` falls in the selected period.
- **Confirmed Order Value:** Sum of `orders.final_total_agorot` where `confirmed_at` falls in the selected period and `status NOT IN ('canceled', 'no_agreement')`.
- **Delivered Order Value:** Sum of `orders.final_total_agorot` where `delivered_at` falls in the selected period and `status = 'delivered'`.
- **Completed Sales:** Sum of `orders.final_total_agorot` where `delivered_at` falls in the selected period, `status = 'delivered'`, and `payment_status = 'paid'`.
- **Cash Flow Metrics:** `gross_received_agorot`, `cash_received_agorot`, `transfer_received_agorot`, and `refunded_agorot` are aggregated by actual transaction date (`order_payments.paid_at`, `order_refunds.refunded_at`), excluding `voided` payments and pending/unrecorded refund reviews.

## 2. Duplicate Aggregation Prevention
- Order totals, payment totals, and item totals are queried via separate non-multiplying aggregations or grouped subqueries (`ReportingService::dashboard`, `ReportingService::productSales`), never by joining `order_items` and `order_payments` in a single `SUM()`.

## 3. Excel Export (`XlsxExporter`)
- Generates genuine multi-sheet OOXML `.xlsx` workbooks using `ZipArchive` (`Order Summary`, `Order Items`, `Payments`, `Refunds`, `Report Information`).
- Supports `selected_ids[]` and full filtered exports up to `config('backup.max_sync_export_rows')` (2000).
- Applies `rightToLeft="1"` for `ar`/`he` locales, freezes row 1, formats monetary columns as numeric cells (`t="n"`), and neutralizes formula injection (`=`, `+`, `-`, `@`, and leading control characters) on all untrusted text cells.
