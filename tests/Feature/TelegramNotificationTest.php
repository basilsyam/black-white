<?php

namespace Tests\Feature;

use App\Events\OrderSubmitted;
use App\Models\DeliveryRegion;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_telegram_notification_is_skipped_when_disabled(): void
    {
        Http::fake();
        config([
            'notifications.telegram_enabled' => false,
            'notifications.telegram_bot_token' => 'test-token',
            'notifications.telegram_sales_chat_id' => '123456',
        ]);

        $order = $this->createSampleOrder();
        OrderSubmitted::dispatch($order->id);

        Http::assertNothingSent();
    }

    public function test_telegram_notification_sends_order_summary_when_enabled(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        config([
            'queue.default' => 'sync',
            'notifications.telegram_enabled' => true,
            'notifications.telegram_bot_token' => '12345:ABC-TEST',
            'notifications.telegram_sales_chat_id' => '-100998877',
        ]);

        $order = $this->createSampleOrder();
        OrderSubmitted::dispatch($order->id);

        Http::assertSent(function ($request) use ($order) {
            return str_contains($request->url(), 'https://api.telegram.org/bot12345:ABC-TEST/sendMessage')
                && $request['chat_id'] === '-100998877'
                && str_contains($request['text'], $order->order_number)
                && str_contains($request['text'], '250.00 ₪');
        });
    }

    private function createSampleOrder(): Order
    {
        $region = DeliveryRegion::first() ?? DeliveryRegion::create([
            'identifier' => 'west_bank',
            'name_ar' => 'الضفة',
            'name_en' => 'West Bank',
            'name_he' => 'הגדה',
            'delivery_fee_agorot' => 2000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return Order::forceCreate([
            'order_number' => 'BW-TG-'.uniqid(),
            'public_reference' => 'REF-TG-'.uniqid(),
            'customer_name' => 'Telegram Test',
            'phone_normalized' => '970599000111',
            'phone_display' => '+970599000111',
            'delivery_region_id' => $region->id,
            'delivery_region_snapshot' => ['name_ar' => 'الضفة', 'name_en' => 'West Bank', 'name_he' => 'הגדה'],
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'customer_audience' => 'retail',
            'source' => 'website',
            'language' => 'ar',
            'payment_method' => 'cash_on_delivery',
            'status' => 'new',
            'payment_status' => 'unpaid',
            'original_merchandise_agorot' => 23000,
            'offer_discount_agorot' => 0,
            'merchandise_coupon_discount_agorot' => 0,
            'delivery_coupon_discount_agorot' => 0,
            'delivery_fee_agorot' => 2000,
            'final_total_agorot' => 25000,
            'accepted_quote_fingerprint' => hash('sha256', 'tg-test'),
            'submitted_at' => now(),
        ]);
    }
}
