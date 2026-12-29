<?php

namespace App\Services;

use App\Jobs\SendTelegramOrderNotification;
use App\Models\NotificationAudit;
use App\Models\Order;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class TelegramOrderNotificationService
{
    public const PURPOSE = 'telegram_sales_order';

    public const CHANNEL = 'telegram';

    private const MAX_MESSAGE_CHARS = 3800;

    public function isConfigured(): bool
    {
        return (bool) config('notifications.telegram_enabled', false)
            && is_string(config('notifications.telegram_bot_token'))
            && trim((string) config('notifications.telegram_bot_token')) !== ''
            && is_string(config('notifications.telegram_sales_chat_id'))
            && trim((string) config('notifications.telegram_sales_chat_id')) !== '';
    }

    /**
     * Create or reuse the single Telegram OutboundMessage record for a newly committed order
     * and dispatch the queued job when configured.
     */
    public function enqueueNewOrder(int $orderId): ?OutboundMessage
    {
        $order = Order::with([
            'items',
            'deliveryRegion',
            'invoice',
            'promotionalOfferReservations.promotionalOffer',
        ])->find($orderId);

        if ($order === null) {
            return null;
        }

        $body = $this->formatArabicMessage($order);
        $configured = $this->isConfigured();
        $initialStatus = $configured ? 'pending' : 'awaiting_provider_configuration';

        try {
            $message = OutboundMessage::firstOrCreate(
                ['order_id' => $order->id, 'purpose' => self::PURPOSE],
                [
                    'message_uuid' => (string) Str::uuid(),
                    'channel' => self::CHANNEL,
                    'recipient_phone' => 'telegram_sales_group',
                    'language' => 'ar',
                    'template_key' => self::PURPOSE,
                    'template_revision' => 'v1',
                    'rendered_body' => $body,
                    'payload_snapshot' => [
                        'order_number' => $order->order_number,
                        'public_reference' => $order->public_reference,
                        'invoice_number' => $order->invoice?->invoice_number,
                        'final_total_agorot' => (int) $order->final_total_agorot,
                    ],
                    'status' => $initialStatus,
                    'attempt_count' => 0,
                    'last_error' => $configured ? null : 'Telegram integration is disabled or missing credentials.',
                ]
            );
        } catch (QueryException) {
            $message = OutboundMessage::where('order_id', $order->id)
                ->where('purpose', self::PURPOSE)
                ->first();
            if ($message === null) {
                return null;
            }
        }

        if ($message->wasRecentlyCreated && $configured && $message->status === 'pending') {
            SendTelegramOrderNotification::dispatch($order->id, $message->id);
        }

        return $message;
    }

    /**
     * Deliver the Telegram notification for an order and update OutboundMessage state.
     * Throws on retryable HTTP/network failure so the Queue job retries safely.
     */
    public function deliver(Order $order, ?OutboundMessage $message = null, int $attempt = 1, int $maxTries = 3): bool
    {
        $order->loadMissing([
            'items',
            'deliveryRegion',
            'invoice',
            'promotionalOfferReservations.promotionalOffer',
        ]);

        if ($message === null) {
            $message = OutboundMessage::where('order_id', $order->id)
                ->where('purpose', self::PURPOSE)
                ->first();
        }

        if (! $this->isConfigured()) {
            if ($message !== null) {
                $message->update([
                    'status' => 'awaiting_provider_configuration',
                    'last_attempt_at' => now(),
                    'last_error' => 'Telegram integration is disabled or missing credentials.',
                ]);
            }

            return false;
        }

        if ($message !== null && $message->status === 'delivered') {
            return true;
        }

        $token = trim((string) config('notifications.telegram_bot_token'));
        $chatId = trim((string) config('notifications.telegram_sales_chat_id'));
        $text = $message?->rendered_body ?: $this->formatArabicMessage($order);
        $chunks = $this->splitMessageSafely($text, $order->order_number);
        $whatsappUrl = $this->buildWhatsappUrl($order);

        $lastMessageId = null;

        try {
            $totalChunks = count($chunks);
            foreach ($chunks as $idx => $chunk) {
                $payload = [
                    'chat_id' => $chatId,
                    'text' => $chunk,
                    'disable_web_page_preview' => true,
                ];
                if ($whatsappUrl !== null && $idx === $totalChunks - 1) {
                    $payload['reply_markup'] = [
                        'inline_keyboard' => [[
                            ['text' => 'تواصل عبر واتساب', 'url' => $whatsappUrl],
                        ]],
                    ];
                }

                $response = Http::timeout(10)
                    ->post("https://api.telegram.org/bot{$token}/sendMessage", $payload);

                if (! $response->successful()) {
                    $status = $response->status();
                    $errBody = $this->redactToken((string) $response->body(), $token);
                    $errorMessage = "Telegram API HTTP {$status}: ".Str::limit($errBody, 280);
                    $this->recordFailure($message, $errorMessage, $attempt, $maxTries, $status >= 400 && $status < 500 && $status !== 429);

                    if ($status === 429 || $status >= 500) {
                        throw new \RuntimeException($errorMessage);
                    }

                    return false;
                }

                $json = $response->json();
                if (is_array($json) && isset($json['result']['message_id'])) {
                    $lastMessageId = (string) $json['result']['message_id'];
                }
            }

            if ($message !== null) {
                $message->update([
                    'status' => 'delivered',
                    'attempt_count' => $message->attempt_count + 1,
                    'last_attempt_at' => now(),
                    'next_retry_at' => null,
                    'provider_message_id' => $lastMessageId,
                    'last_error' => null,
                ]);
            }

            return true;
        } catch (Throwable $e) {
            $safeError = $this->redactToken($e->getMessage(), $token);
            if ($message !== null && $message->status !== 'delivered') {
                $this->recordFailure($message, $safeError, $attempt, $maxTries, false);
            }

            throw new \RuntimeException($safeError, 0);
        }
    }

    public function retryMessage(User $actor, OutboundMessage $message): OutboundMessage
    {
        Gate::forUser($actor)->authorize('notifications.manage_settings');

        if (! $this->isConfigured()) {
            $message->update([
                'status' => 'awaiting_provider_configuration',
                'last_error' => 'Telegram integration is disabled or missing credentials.',
            ]);

            return $message->fresh();
        }

        $message->update([
            'status' => 'pending',
            'next_retry_at' => now(),
        ]);

        NotificationAudit::create([
            'actor_id' => $actor->id,
            'action' => 'telegram_retry_requested',
            'outbound_message_id' => $message->id,
            'details' => ['order_id' => $message->order_id],
            'created_at' => now(),
        ]);

        SendTelegramOrderNotification::dispatch($message->order_id, $message->id);

        return $message->fresh();
    }

    public function formatArabicMessage(Order $order): string
    {
        $date = ($order->submitted_at ?? $order->created_at ?? now())
            ->timezone('Asia/Hebron')
            ->format('Y-m-d H:i');

        $regionName = $order->deliveryRegion?->name_ar
            ?? ($order->delivery_region_snapshot['name_ar'] ?? $order->delivery_region_id ?? '—');

        $addressParts = array_filter([
            $this->sanitize($regionName),
            $this->sanitize($order->governorate),
            $this->sanitize($order->street),
            $order->building_identifier ? 'مبنى '.$this->sanitize($order->building_identifier) : null,
            $order->additional_address ? $this->sanitize($order->additional_address) : null,
        ]);

        $audienceLabel = $order->customer_audience === 'wholesale' ? 'تاجر جملة معتمد' : 'تجزئة';
        $sourceLabel = $order->source === 'website' ? 'الموقع' : 'طلب يدوي ('.$this->sanitize($order->source).')';
        $paymentMethod = $order->payment_method
            ? __('phone.payment_methods.'.$order->payment_method, [], 'ar')
            : 'غير محدد';

        $lines = [
            "🛍️ طلب جديد #{$order->order_number}",
            "🔖 المرجع: {$order->public_reference}",
        ];

        if ($order->invoice?->invoice_number) {
            $lines[] = "🧾 الفاتورة: {$order->invoice->invoice_number}";
        }

        $lines[] = "📅 التاريخ: {$date}";
        $lines[] = "🏷️ الفئة: {$audienceLabel} • {$sourceLabel}";
        $lines[] = '──────────';
        $lines[] = '👤 الزبون: '.$this->sanitize($order->customer_name);
        $phoneDisplay = $this->sanitize($order->phone_e164 ?: $order->phone_display ?: $order->phone_normalized);
        $lines[] = '📞 الهاتف: '.($phoneDisplay !== '' ? $phoneDisplay : 'غير متوفر');
        $lines[] = '📍 العنوان: '.($addressParts !== [] ? implode('، ', $addressParts) : '—');

        if ($order->delivery_instructions) {
            $lines[] = '📌 تعليمات التوصيل: '.$this->sanitize($order->delivery_instructions);
        }

        $lines[] = '──────────';
        $lines[] = '📦 المنتجات:';

        foreach ($order->items as $item) {
            $name = $this->sanitize($item->product_name);
            $variant = $this->sanitize($item->variant_name);
            $qty = (int) $item->quantity;
            if ($item->isGift()) {
                $lines[] = "  🎁 [هدية مجانية] {$name} ({$variant}) × {$qty} — 0.00 ₪";
            } else {
                $lineTotal = Money::fromAgorot((int) $item->final_line_total_agorot);
                $lines[] = "  • {$name} ({$variant}) × {$qty} — {$lineTotal} ₪";
            }
        }

        $promoSnapshots = is_array($order->promotional_offers_snapshot) ? $order->promotional_offers_snapshot : [];
        if ($promoSnapshots !== []) {
            $lines[] = '';
            $lines[] = '✨ العروض المطبقة:';
            foreach ($promoSnapshots as $snap) {
                $offerName = $this->sanitize($snap['name_ar'] ?? $snap['name_en'] ?? 'عرض ترويجي');
                $disc = Money::fromAgorot((int) ($snap['discount_agorot'] ?? 0));
                $lines[] = "  • {$offerName} (خصم: {$disc} ₪)";
            }
        }

        $lines[] = '──────────';
        $lines[] = '💵 المجموع الأصلي: '.Money::fromAgorot((int) $order->original_merchandise_agorot).' ₪';

        $unitOfferDisc = (int) $order->offer_discount_agorot;
        $promoDisc = (int) $order->promotional_offer_discount_agorot;
        $couponDisc = (int) $order->merchandise_coupon_discount_agorot + (int) $order->delivery_coupon_discount_agorot;

        if ($unitOfferDisc > 0) {
            $lines[] = '🏷️ خصم العروض: -'.Money::fromAgorot($unitOfferDisc).' ₪';
        }
        if ($promoDisc > 0) {
            $lines[] = '🏷️ خصم العروض الترويجية: -'.Money::fromAgorot($promoDisc).' ₪';
        }
        if ($couponDisc > 0) {
            $lines[] = '🎟️ خصم الكوبون: -'.Money::fromAgorot($couponDisc).' ₪';
        }

        $deliveryNet = max(0, (int) $order->delivery_fee_agorot - (int) $order->delivery_coupon_discount_agorot);
        $lines[] = '🚚 التوصيل: '.Money::fromAgorot($deliveryNet).' ₪';
        $lines[] = '💰 الإجمالي النهائي: '.Money::fromAgorot((int) $order->final_total_agorot).' ₪';
        $lines[] = "💳 طريقة الدفع: {$paymentMethod}";

        if ($order->customer_notes) {
            $lines[] = '──────────';
            $lines[] = '📝 ملاحظات الزبون: '.$this->sanitize($order->customer_notes);
        }

        $lines[] = '──────────';
        $lines[] = '🔗 إدارة الطلب: '.route('admin.orders.show', $order);

        return implode("\n", $lines);
    }

    /**
     * Split overly long messages without silently dropping order details.
     *
     * @return list<string>
     */
    private function splitMessageSafely(string $text, string $orderNumber): array
    {
        if (mb_strlen($text, 'UTF-8') <= self::MAX_MESSAGE_CHARS) {
            return [$text];
        }

        $lines = explode("\n", $text);
        $chunks = [];
        $current = '';

        foreach ($lines as $line) {
            $candidate = $current === '' ? $line : $current."\n".$line;
            if (mb_strlen($candidate, 'UTF-8') > self::MAX_MESSAGE_CHARS && $current !== '') {
                $chunks[] = $current;
                $current = $line;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $chunks[] = $current;
        }

        $total = count($chunks);
        if ($total <= 1) {
            return $chunks;
        }

        $labelled = [];
        foreach ($chunks as $idx => $chunk) {
            $partNum = $idx + 1;
            $labelled[] = "[طلب #{$orderNumber} - جزء {$partNum}/{$total}]\n".$chunk;
        }

        return $labelled;
    }

    public function buildWhatsappUrl(Order $order): ?string
    {
        $raw = $order->phone_e164 ?: $order->phone_normalized;
        $digits = PhoneNumber::whatsappDigits($raw);

        return $digits !== null ? "https://wa.me/{$digits}" : null;
    }

    private function recordFailure(
        ?OutboundMessage $message,
        string $error,
        int $attempt,
        int $maxTries,
        bool $isPermanent
    ): void {
        if ($message === null) {
            return;
        }

        $status = ($isPermanent || $attempt >= $maxTries) ? 'permanent_failure' : 'retryable_failure';
        $message->update([
            'status' => $status,
            'attempt_count' => $message->attempt_count + 1,
            'last_attempt_at' => now(),
            'next_retry_at' => $status === 'retryable_failure' ? now()->addMinutes(2) : null,
            'last_error' => Str::limit($error, 500),
        ]);
    }

    private function redactToken(string $text, string $token): string
    {
        if ($token === '') {
            return $text;
        }

        return str_replace(
            [$token, "bot{$token}"],
            ['[REDACTED]', 'bot[REDACTED]'],
            $text
        );
    }

    private function sanitize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

        return trim($clean);
    }
}
