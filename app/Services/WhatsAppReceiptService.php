<?php

namespace App\Services;

use App\Contracts\WhatsApp\OutboundWhatsAppMessage;
use App\Contracts\WhatsApp\WhatsAppProviderInterface;
use App\Contracts\WhatsApp\WhatsAppSendResult;
use App\Models\NotificationAudit;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WhatsAppReceiptService
{
    public function __construct(private WhatsAppProviderInterface $provider) {}

    public function isIntegrationEnabled(): bool
    {
        return (bool) config('notifications.whatsapp_enabled', false) && $this->provider->isConfigured();
    }

    /**
     * Render plain-text localized receipt from the immutable order snapshot.
     *
     * @return array{body: string, snapshot: array<string, mixed>, language: string}
     */
    public function renderInitialReceipt(Order $order): array
    {
        $order->loadMissing('items');
        $lang = in_array($order->language, ['ar', 'en', 'he'], true) ? $order->language : 'ar';

        $linesText = $order->items->map(function ($item) {
            return "{$item->product_name} — {$item->variant_name} × {$item->quantity}";
        })->implode("\n");

        $merchandise = Money::fromAgorot($order->original_merchandise_agorot);
        $discounts = Money::fromAgorot(
            $order->offer_discount_agorot
            + $order->merchandise_coupon_discount_agorot
            + $order->delivery_coupon_discount_agorot
        );
        $delivery = Money::fromAgorot($order->delivery_fee_agorot);
        $total = Money::fromAgorot($order->final_total_agorot);

        $body = match ($lang) {
            'en' => implode("\n\n", [
                "Hello {$order->customer_name},",
                'Your order from Black & White has been received successfully.',
                "Order Number: {$order->order_number}",
                "Order Details:\n{$linesText}",
                "Products Subtotal: {$merchandise} ILS\nDiscounts: {$discounts} ILS\nDelivery: {$delivery} ILS\nFinal Total: {$total} ILS",
                'Our sales team will contact you shortly to confirm your order and arrange payment and delivery.',
                'Thank you for choosing Black & White.',
            ]),
            'he' => implode("\n\n", [
                "שלום {$order->customer_name},",
                'הזמנתך מחנות Black & White התקבלה בהצלחה.',
                "מספר הזמנה: {$order->order_number}",
                "פרטי ההזמנה:\n{$linesText}",
                "סיכום מוצרים: {$merchandise} ₪\nהנחות: {$discounts} ₪\nמשלוח: {$delivery} ₪\nסה״כ לתשלום: {$total} ₪",
                'צוות המכירות שלנו יצור איתך קשר לאישור ההזמנה ותיאום תשלום ומשלוח.',
                'תודה שבחרת ב-Black & White.',
            ]),
            default => implode("\n\n", [
                "مرحبًا {$order->customer_name}،",
                'تم استلام طلبك من متجر Black & White بنجاح.',
                "رقم الطلب: {$order->order_number}",
                "تفاصيل الطلب:\n{$linesText}",
                "إجمالي المنتجات: {$merchandise} شيكل\nالخصومات: {$discounts} شيكل\nالتوصيل: {$delivery} شيكل\nالإجمالي النهائي: {$total} شيكل",
                'سيتواصل معك فريق المبيعات لتأكيد الطلب وترتيب الدفع والتوصيل.',
                'شكرًا لاختيارك Black & White.',
            ]),
        };

        $snapshot = [
            'order_number' => $order->order_number,
            'customer_name' => $order->customer_name,
            'phone_normalized' => $order->phone_normalized,
            'language' => $lang,
            'merchandise_agorot' => $order->original_merchandise_agorot,
            'discounts_agorot' => $order->offer_discount_agorot + $order->merchandise_coupon_discount_agorot + $order->delivery_coupon_discount_agorot,
            'delivery_fee_agorot' => $order->delivery_fee_agorot,
            'final_total_agorot' => $order->final_total_agorot,
            'currency' => 'ILS',
            'items' => $order->items->map(fn ($i) => [
                'product_name' => $i->product_name,
                'variant_name' => $i->variant_name,
                'quantity' => $i->quantity,
                'line_total_agorot' => $i->final_line_total_agorot,
            ])->values()->all(),
        ];

        return [
            'body' => $body,
            'snapshot' => $snapshot,
            'language' => $lang,
        ];
    }

    public function ensureInitialReceiptRecord(Order $order): OutboundMessage
    {
        $existing = OutboundMessage::where('order_id', $order->id)
            ->where('purpose', 'initial_order_receipt')
            ->first();
        if ($existing !== null) {
            return $existing;
        }

        $rendered = $this->renderInitialReceipt($order);
        $enabled = $this->isIntegrationEnabled();

        try {
            return OutboundMessage::create([
                'message_uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'purpose' => 'initial_order_receipt',
                'channel' => 'whatsapp',
                'recipient_phone' => $order->phone_normalized,
                'language' => $rendered['language'],
                'template_key' => 'initial_order_receipt',
                'template_revision' => 'v1',
                'rendered_body' => $rendered['body'],
                'payload_snapshot' => $rendered['snapshot'],
                'status' => $enabled ? 'pending' : 'awaiting_provider_configuration',
                'requires_review' => ! $enabled,
            ]);
        } catch (QueryException $e) {
            if (str_contains((string) $e->getCode(), '23000')) {
                return OutboundMessage::where('order_id', $order->id)
                    ->where('purpose', 'initial_order_receipt')
                    ->firstOrFail();
            }

            throw $e;
        }
    }

    public function dispatchMessage(OutboundMessage $message): OutboundMessage
    {
        return DB::transaction(function () use ($message) {
            /** @var OutboundMessage $locked */
            $locked = OutboundMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['submitted', 'delivered', 'permanent_failure', 'unknown_outcome', 'skipped'], true)) {
                return $locked;
            }

            $order = $locked->order;
            if ($order === null) {
                $locked->update(['status' => 'skipped', 'last_error' => 'Order missing.']);

                return $locked->refresh();
            }

            $semantics = OrderStatus::withTrashed()->where('code', $order->status)->value('fulfillment_semantics') ?? 'pending';
            if (in_array($semantics, ['canceled', 'no_agreement'], true)) {
                $locked->update(['status' => 'skipped', 'last_error' => 'Order canceled or no agreement.']);

                return $locked->refresh();
            }

            if (! $this->isIntegrationEnabled()) {
                $locked->update([
                    'status' => 'awaiting_provider_configuration',
                    'requires_review' => true,
                    'next_retry_at' => null,
                ]);

                return $locked->refresh();
            }

            // Activation safety: historical messages created while unconfigured require explicit approval
            if ($locked->requires_review && ! $locked->approved_for_historical_send) {
                return $locked;
            }

            // Check if order recipient or total changed after snapshot
            if ($locked->recipient_phone !== $order->phone_normalized
                || (int) ($locked->payload_snapshot['final_total_agorot'] ?? -1) !== (int) $order->final_total_agorot
            ) {
                $locked->update([
                    'requires_review' => true,
                    'approved_for_historical_send' => false,
                    'last_error' => 'Order details changed after receipt snapshot; review required.',
                ]);

                return $locked->refresh();
            }

            $locked->update(['status' => 'processing']);

            $dto = new OutboundWhatsAppMessage(
                messageUuid: $locked->message_uuid,
                recipientPhone: $locked->recipient_phone,
                language: $locked->language,
                purpose: $locked->purpose,
                templateKey: $locked->template_key,
                templateRevision: $locked->template_revision,
                renderedBody: $locked->rendered_body,
                templateParameters: $locked->payload_snapshot,
                idempotencyKey: "bw-msg-{$locked->message_uuid}",
            );

            $result = $this->provider->send($dto);
            $attempts = $locked->attempt_count + 1;

            if ($result->status === WhatsAppSendResult::STATUS_AWAITING_CONFIG) {
                $locked->update([
                    'status' => 'awaiting_provider_configuration',
                    'requires_review' => true,
                    'last_error' => $result->sanitizedError,
                ]);

                return $locked->refresh();
            }

            if ($result->status === WhatsAppSendResult::STATUS_SUBMITTED) {
                $locked->update([
                    'status' => 'submitted',
                    'attempt_count' => $attempts,
                    'last_attempt_at' => now(),
                    'next_retry_at' => null,
                    'provider_message_id' => $result->providerMessageId,
                    'last_error' => null,
                ]);
            } elseif ($result->status === WhatsAppSendResult::STATUS_RETRYABLE_FAILURE) {
                $maxAttempts = (int) config('notifications.outbox_max_attempts', 5);
                $exhausted = $attempts >= $maxAttempts;
                $backoffs = config('notifications.retry_backoff_seconds', [60, 300, 900, 3600, 7200]);
                $delay = $backoffs[min($attempts - 1, count($backoffs) - 1)] ?? 3600;

                $locked->update([
                    'status' => $exhausted ? 'permanent_failure' : 'retryable_failure',
                    'attempt_count' => $attempts,
                    'last_attempt_at' => now(),
                    'next_retry_at' => $exhausted ? null : now()->addSeconds($delay),
                    'last_error' => $result->sanitizedError,
                ]);
            } elseif ($result->status === WhatsAppSendResult::STATUS_UNKNOWN_OUTCOME) {
                $locked->update([
                    'status' => 'unknown_outcome',
                    'attempt_count' => $attempts,
                    'last_attempt_at' => now(),
                    'next_retry_at' => null,
                    'last_error' => $result->sanitizedError ?? 'Unknown provider delivery outcome; manual reconciliation required.',
                ]);
            } else {
                $locked->update([
                    'status' => 'permanent_failure',
                    'attempt_count' => $attempts,
                    'last_attempt_at' => now(),
                    'next_retry_at' => null,
                    'last_error' => $result->sanitizedError,
                ]);
            }

            NotificationAudit::create([
                'action' => "outbound_{$locked->status}",
                'outbound_message_id' => $locked->id,
                'details' => [
                    'attempt' => $attempts,
                    'provider_message_id' => $locked->provider_message_id,
                    'error' => $locked->last_error,
                ],
                'created_at' => now(),
            ]);

            return $locked->refresh();
        });
    }

    public function approveHistoricalSend(User $actor, OutboundMessage $message): OutboundMessage
    {
        Gate::forUser($actor)->authorize('notifications.manage_settings');

        if (! $this->isIntegrationEnabled()) {
            throw ValidationException::withMessages([
                'provider' => __('notifications.provider_disabled'),
            ]);
        }

        $message->update([
            'approved_for_historical_send' => true,
            'requires_review' => false,
            'status' => 'pending',
        ]);

        NotificationAudit::create([
            'actor_id' => $actor->id,
            'action' => 'outbound_historical_approved',
            'outbound_message_id' => $message->id,
            'created_at' => now(),
        ]);

        return $this->dispatchMessage($message);
    }

    public function retryMessage(User $actor, OutboundMessage $message): OutboundMessage
    {
        Gate::forUser($actor)->authorize('notifications.manage_settings');

        if (! $this->isIntegrationEnabled()) {
            throw ValidationException::withMessages([
                'provider' => __('notifications.provider_disabled'),
            ]);
        }

        if (in_array($message->status, ['submitted', 'delivered', 'unknown_outcome', 'skipped'], true)) {
            throw ValidationException::withMessages([
                'message' => __('notifications.cannot_retry_status'),
            ]);
        }

        $message->update([
            'status' => 'pending',
            'next_retry_at' => now(),
        ]);

        NotificationAudit::create([
            'actor_id' => $actor->id,
            'action' => 'outbound_manual_retry',
            'outbound_message_id' => $message->id,
            'created_at' => now(),
        ]);

        return $this->dispatchMessage($message);
    }
}
