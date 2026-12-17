# WhatsApp Integration Handover Guide

Stage 12 keeps external provider delivery disabled. Browser push requires a compatible transport, credentials and authenticated subscription management. The internal notification inbox operates independently.

This document defines the boundary between the completed Black & White application (Prompts 01–10) and the Meta WhatsApp Cloud API adapter being implemented separately.

## 1. Current State (Stage 10)
- `WHATSAPP_ENABLED` defaults to `false` (`config/notifications.php`).
- `WhatsAppProviderInterface` is bound to `UnconfiguredWhatsAppProvider` in `AppServiceProvider::register()`.
- No network requests are made to Meta. Generated initial receipts are stored in `outbound_messages` with status `awaiting_provider_configuration` and `requires_review = true`.

## 2. Domain Events & Transactional Outbox
- `App\Events\OrderSubmitted` (dispatched `DB::afterCommit` on website checkout and manual orders when `send_initial_receipt=1`) triggers `NotificationService::handleOrderSubmitted()`.
- `WhatsAppReceiptService::ensureInitialReceiptRecord(Order)` creates at most one `OutboundMessage` per `(order_id, purpose)` (`unique(['order_id', 'purpose'])`).

## 3. Provider Interface & DTOs
- **Interface:** `App\Contracts\WhatsApp\WhatsAppProviderInterface`
  - `isConfigured(): bool`
  - `send(OutboundWhatsAppMessage $message): WhatsAppSendResult`
- **Input DTO:** `App\Contracts\WhatsApp\OutboundWhatsAppMessage`
  - `messageUuid`: stable UUID for correlation
  - `recipientPhone`: normalized international digits without `+` (e.g., `970599123456`)
  - `language`: `ar` | `en` | `he` (immutable order submission language)
  - `purpose`: `initial_order_receipt`
  - `templateKey`: `initial_order_receipt`
  - `templateRevision`: `v1`
  - `renderedBody`: plain-text localized receipt (no HTML tags)
  - `templateParameters`: structured snapshot (`order_number`, `customer_name`, `items`, `merchandise_agorot`, `discounts_agorot`, `delivery_fee_agorot`, `final_total_agorot`, `currency`)
  - `idempotencyKey`: `"bw-msg-{$messageUuid}"`
- **Output DTO:** `App\Contracts\WhatsApp\WhatsAppSendResult`
  - `status`: `submitted` | `retryable_failure` | `permanent_failure` | `unknown_outcome` | `awaiting_provider_configuration`
  - `providerMessageId`: Meta `wamid.*` when `submitted`
  - `sanitizedError`: safe error summary (never include access tokens or secrets)

## 4. Localized Receipt Examples
- **Arabic (`ar`):** Greets customer, confirms order receipt (never claims paid/confirmed/delivered), lists items/variants/quantities, subtotals, discounts, delivery, final total in ILS, and states sales will contact the customer.
- **English (`en`) & Hebrew (`he`):** Equivalent plain-text templates preserving English brand/product names, SKUs, and order numbers.

## 5. Activation, Retries & Historical Safeguards
1. Implement `WhatsAppProviderInterface` in your adapter class and bind it in `AppServiceProvider::register()` when `config('notifications.whatsapp_enabled')` is true.
2. Set `WHATSAPP_ENABLED=true` and `WHATSAPP_PROVIDER=meta` in `.env` (never commit tokens).
3. Run `php artisan schedule:work` (or cron `php artisan schedule:run`) and `php artisan queue:work` (database queue).
4. **Historical Safeguard:** Messages created while disabled have `requires_review = true`. They will **not** be sent automatically upon enabling the provider. Authorized staff must explicitly approve them via `POST /admin/outbound-messages/{id}/approve-historical`.
5. **Retries:** `retryable_failure` uses bounded exponential backoff (`[60, 300, 900, 3600, 7200]` seconds, max 5 attempts). `unknown_outcome` halts automatic retries to prevent duplicate customer messages.
6. **Future Webhooks:** Verify Meta `X-Hub-Signature-256`, enforce replay protection, and update `OutboundMessage.status` (`delivered` / `permanent_failure`) using `provider_message_id`.
