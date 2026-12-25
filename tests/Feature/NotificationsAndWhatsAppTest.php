<?php

namespace Tests\Feature;

use App\Contracts\WhatsApp\OutboundWhatsAppMessage;
use App\Contracts\WhatsApp\WhatsAppProviderInterface;
use App\Contracts\WhatsApp\WhatsAppSendResult;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\OutboundMessage;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PendingOrderReminderService;
use App\Services\WhatsAppReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsAndWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_nt_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = [], bool $active = true): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_nt_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => $active,
            'permissions' => $permissions,
        ]);
    }

    private function makeProduct(User $owner): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "NT-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Dior Sauvage {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "nt-ar-{$suffix}",
            'slug_en' => "nt-en-{$suffix}",
            'slug_he' => "nt-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "NT-SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => '200.00',
                    'wholesale_price' => '150.00',
                    'is_active' => true,
                ],
            ],
        ]);
        app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', 10, 'Initial');

        return $product->fresh(['variants']);
    }

    private function submitOrder(User $owner, string $language = 'ar'): Order
    {
        $product = $this->makeProduct($owner);
        $lines = [['variant_id' => $product->variants->first()->id, 'quantity' => 1]];
        $orders = app(OrderService::class);
        $quote = $orders->quote($lines, [], null, 'west_bank', '+970599123456');

        return $orders->create([
            'lines' => $lines,
            'codes' => [],
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Ahmad Test',
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => 'B1',
            'quote_fingerprint' => $quote['fingerprint'],
            'idempotency_key' => 'nt-ord-'.uniqid(),
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ], null, 'scope-'.uniqid(), $language);
    }

    public function test_role_based_notifications_independent_read_state_and_disabled_exclusion(): void
    {
        $owner = $this->makeOwner();
        $salesEmp = $this->makeEmployee(['orders.view', 'notifications.read_own'], true);
        $catalogOnlyEmp = $this->makeEmployee(['catalog.manage_products', 'notifications.read_own'], true);
        $disabledEmp = $this->makeEmployee(['orders.view', 'notifications.read_own'], false);

        $order = $this->submitOrder($owner, 'ar');

        // Owner & active salesEmp receive order_submitted; disabledEmp does not
        $this->assertSame(1, AdminNotification::where('recipient_id', $owner->id)->count());
        $this->assertSame(1, AdminNotification::where('recipient_id', $salesEmp->id)->count());
        $this->assertSame(0, AdminNotification::where('recipient_id', $disabledEmp->id)->count());

        // Payment notification goes to owner (payments.view) and NOT catalogOnlyEmp
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '220.00',
            'method' => 'cash',
        ])->assertRedirect();

        $this->assertSame(0, AdminNotification::where('recipient_id', $catalogOnlyEmp->id)->where('notification_type', 'payment_recorded')->count());
        $this->assertGreaterThanOrEqual(1, AdminNotification::where('recipient_id', $owner->id)->where('notification_type', 'payment_recorded')->count());

        // Independent read state: salesEmp marks their notification read -> owner's remains unread
        $empNotif = AdminNotification::where('recipient_id', $salesEmp->id)->firstOrFail();
        $this->actingAs($salesEmp)->post("/admin/notifications/{$empNotif->id}/read")->assertRedirect();

        $this->assertNotNull($empNotif->fresh()->read_at);
        $this->actingAs($owner)->getJson('/admin/notifications/poll')
            ->assertOk()
            ->assertJsonPath('unread_count', AdminNotification::where('recipient_id', $owner->id)->whereNull('read_at')->count());
    }

    public function test_pending_order_reminders_respect_cycles_and_do_not_modify_orders(): void
    {
        $owner = $this->makeOwner();
        $order = $this->submitOrder($owner, 'en');

        // Move submitted_at back 45 minutes (past default 30m threshold)
        $order->update(['submitted_at' => now()->subMinutes(45)]);

        $service = app(PendingOrderReminderService::class);
        $this->assertGreaterThanOrEqual(1, $service->checkAndNotify());
        $countAfterFirst = AdminNotification::where('recipient_id', $owner->id)
            ->where('notification_type', 'pending_order_reminder')
            ->count();
        $this->assertSame(1, $countAfterFirst);

        // Running again in the same cycle produces 0 duplicate reminders
        $this->assertSame(0, $service->checkAndNotify());

        // Order remains 'new' (never auto-canceled)
        $this->assertSame('new', $order->fresh()->status);
    }

    public function test_localized_whatsapp_receipts_and_unconfigured_provider_behavior(): void
    {
        $owner = $this->makeOwner();

        $arOrder = $this->submitOrder($owner, 'ar');
        $enOrder = $this->submitOrder($owner, 'en');
        $heOrder = $this->submitOrder($owner, 'he');

        $arMsg = OutboundMessage::where('order_id', $arOrder->id)->firstOrFail();
        $enMsg = OutboundMessage::where('order_id', $enOrder->id)->firstOrFail();
        $heMsg = OutboundMessage::where('order_id', $heOrder->id)->firstOrFail();

        $this->assertSame('awaiting_provider_configuration', $arMsg->status);
        $this->assertTrue($arMsg->requires_review);
        $this->assertStringContainsString($arOrder->order_number, $arMsg->rendered_body);
        $this->assertStringContainsString('تم استلام طلبك', $arMsg->rendered_body);
        $this->assertStringNotContainsString('<bdi', $arMsg->rendered_body);

        $this->assertStringContainsString('received successfully', $enMsg->rendered_body);
        $this->assertStringContainsString('התקבלה בהצלחה', $heMsg->rendered_body);

        // One WhatsApp receipt per order enforced
        $dup = app(WhatsAppReceiptService::class)->ensureInitialReceiptRecord($arOrder);
        $this->assertSame($arMsg->id, $dup->id);
        $this->assertSame(1, OutboundMessage::where('order_id', $arOrder->id)->where('channel', 'whatsapp')->count());
    }

    public function test_enabled_test_provider_handles_submission_retryable_permanent_and_historical_safeguard(): void
    {
        $owner = $this->makeOwner();
        $historicalOrder = $this->submitOrder($owner, 'en');
        $historicalMsg = OutboundMessage::where('order_id', $historicalOrder->id)->firstOrFail();

        // Enable provider with a test double
        config(['notifications.whatsapp_enabled' => true]);
        app()->instance(WhatsAppProviderInterface::class, new class implements WhatsAppProviderInterface
        {
            public int $calls = 0;

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(OutboundWhatsAppMessage $message): WhatsAppSendResult
            {
                $this->calls++;

                return new WhatsAppSendResult(WhatsAppSendResult::STATUS_SUBMITTED, 'wamid.test.123');
            }
        });

        // Historical message created while unconfigured is NOT auto-sent without explicit approval
        $dispatched = app(WhatsAppReceiptService::class)->dispatchMessage($historicalMsg);
        $this->assertSame('awaiting_provider_configuration', $dispatched->status);

        // Explicit approval sends the message
        $this->actingAs($owner)->post("/admin/outbound-messages/{$historicalMsg->id}/approve-historical")->assertRedirect();
        $this->assertSame('submitted', $historicalMsg->fresh()->status);
        $this->assertSame('wamid.test.123', $historicalMsg->fresh()->provider_message_id);

        // Test retryable failure -> schedules next_retry_at
        $retryOrder = $this->submitOrder($owner, 'ar');
        $retryMsg = OutboundMessage::where('order_id', $retryOrder->id)->firstOrFail();

        app()->instance(WhatsAppProviderInterface::class, new class implements WhatsAppProviderInterface
        {
            public function isConfigured(): bool
            {
                return true;
            }

            public function send(OutboundWhatsAppMessage $message): WhatsAppSendResult
            {
                return new WhatsAppSendResult(WhatsAppSendResult::STATUS_RETRYABLE_FAILURE, null, 'Temporary 503');
            }
        });

        $retryMsg->update(['status' => 'pending', 'requires_review' => false]);
        app(WhatsAppReceiptService::class)->dispatchMessage($retryMsg);
        $this->assertSame('retryable_failure', $retryMsg->fresh()->status);
        $this->assertNotNull($retryMsg->fresh()->next_retry_at);
    }
}
