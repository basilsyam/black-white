<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\OutboundMessage;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PendingOrderReminderService;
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

    public function test_website_orders_use_telegram_outbox_instead_of_whatsapp_meta_api(): void
    {
        $owner = $this->makeOwner();
        config([
            'notifications.telegram_enabled' => false,
            'notifications.telegram_bot_token' => '',
            'notifications.telegram_sales_chat_id' => '',
        ]);

        $order = $this->submitOrder($owner, 'ar');

        $this->assertSame(0, OutboundMessage::where('order_id', $order->id)->where('channel', 'whatsapp')->count());

        $telegramMsg = OutboundMessage::where('order_id', $order->id)->where('channel', 'telegram')->firstOrFail();
        $this->assertSame('awaiting_provider_configuration', $telegramMsg->status);
        $this->assertStringContainsString($order->order_number, $telegramMsg->rendered_body);

        $this->actingAs($owner)
            ->get(route('admin.outbound-messages.index'))
            ->assertOk()
            ->assertSee($telegramMsg->message_uuid);
    }
}
