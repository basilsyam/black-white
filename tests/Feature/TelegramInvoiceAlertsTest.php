<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramOrderNotification;
use App\Models\Order;
use App\Models\OrderInvoice;
use App\Models\OutboundMessage;
use App\Models\Product;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferTarget;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\OrderService;
use App\Services\TelegramOrderNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TelegramInvoiceAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::forceCreate([
            'name' => 'Owner',
            'username' => 'tia_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    public function test_telegram_notification_dispatches_on_commit_formats_arabic_details_and_prevents_replay_duplicate(): void
    {
        config([
            'notifications.telegram_enabled' => true,
            'notifications.telegram_bot_token' => '999999:FAKE_TOKEN_FOR_TEST',
            'notifications.telegram_sales_chat_id' => '-100123456',
        ]);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 777]], 200),
        ]);

        $product = $this->makeProduct('Royal Oud', '150.00', 10);
        $variant = $product->variants->first();

        $offer = PromotionalOffer::create([
            'name_ar' => 'عرض العود',
            'name_en' => 'Oud Offer',
            'name_he' => 'מבצע',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => ['required_quantity' => 2, 'fixed_total_price_agorot' => 25000],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $offer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $product->id,
        ]);

        $orders = app(OrderService::class);
        $quote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 2]], [], null, 'west_bank');

        $payload = [
            'source' => 'website',
            'language' => 'ar',
            'full_name' => 'أحمد التجريبي *special*',
            'country_calling_code' => '+970',
            'phone' => '599111222',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'رام الله',
            'street' => 'شارع الإرسال',
            'building_identifier' => 'بناية 4',
            'customer_notes' => 'يرجى الاتصال قبل الوصول',
            'idempotency_key' => 'tg-replay-key-1',
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
            'codes' => [],
        ];

        $order = $orders->create($payload, null, 'guest:tg1', 'ar');
        $replay = $orders->create($payload, null, 'guest:tg1', 'ar');
        $this->assertSame($order->id, $replay->id);

        // Only 1 Telegram OutboundMessage created despite replay!
        $tgMessages = OutboundMessage::where('order_id', $order->id)
            ->where('purpose', TelegramOrderNotificationService::PURPOSE)
            ->get();
        $this->assertCount(1, $tgMessages);
        $msg = $tgMessages->first();
        $this->assertSame('delivered', $msg->status);
        $this->assertSame('777', $msg->provider_message_id);
        $this->assertStringContainsString($order->order_number, $msg->rendered_body);
        $this->assertStringContainsString('أحمد التجريبي *special*', $msg->rendered_body);
        $this->assertStringContainsString('يرجى الاتصال قبل الوصول', $msg->rendered_body);
        $this->assertStringContainsString('عرض العود', $msg->rendered_body);
        $this->assertStringContainsString('270.00 ₪', $msg->rendered_body);
    }

    public function test_rolled_back_transaction_never_sends_telegram_and_failure_redacts_token(): void
    {
        config([
            'notifications.telegram_enabled' => true,
            'notifications.telegram_bot_token' => '999999:SECRET_TOKEN_XYZ',
            'notifications.telegram_sales_chat_id' => '-100123456',
        ]);

        Queue::fake();

        try {
            DB::transaction(function () {
                $product = $this->makeProduct('Perfume', '100.00', 5);
                $variant = $product->variants->first();
                $orders = app(OrderService::class);
                $quote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 1]], [], null, 'west_bank');
                $orders->create([
                    'source' => 'website',
                    'language' => 'ar',
                    'full_name' => 'Rollback Test',
                    'country_calling_code' => '+970',
                    'phone' => '599000111',
                    'delivery_region_id' => 'west_bank',
                    'governorate' => 'Nablus',
                    'street' => 'Main',
                    'building_identifier' => '1',
                    'idempotency_key' => 'rb-key',
                    'quote_fingerprint' => $quote['fingerprint'],
                    'policy_acknowledged' => true,
                    'terms_version' => config('policy.versions.terms'),
                    'returns_version' => config('policy.versions.returns'),
                    'privacy_version' => config('policy.versions.privacy'),
                    'lines' => [['variant_id' => $variant->id, 'quantity' => 1]],
                    'codes' => [],
                ], null, 'guest:rb', 'ar');

                throw new \RuntimeException('Simulated failure after order persist');
            });
        } catch (\RuntimeException) {
        }

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('orders', 0);

        // Now test Telegram API failure: order remains saved, token is redacted from last_error and exception!
        Http::fake([
            'api.telegram.org/*' => Http::response('Error calling https://api.telegram.org/bot999999:SECRET_TOKEN_XYZ/sendMessage', 500),
        ]);

        $product = $this->makeProduct('Perfume 2', '100.00', 5);
        $variant = $product->variants->first();
        $orders = app(OrderService::class);
        $quote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 1]], [], null, 'west_bank');
        $order = $orders->create([
            'source' => 'website',
            'language' => 'ar',
            'full_name' => 'Fail Safe Buyer',
            'country_calling_code' => '+970',
            'phone' => '599222333',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Hebron',
            'street' => 'Main',
            'building_identifier' => '2',
            'idempotency_key' => 'fail-safe-key',
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 1]],
            'codes' => [],
        ], null, 'guest:fs', 'ar');

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $msg = OutboundMessage::where('order_id', $order->id)
            ->where('purpose', TelegramOrderNotificationService::PURPOSE)
            ->firstOrFail();

        try {
            app(TelegramOrderNotificationService::class)->deliver($order, $msg, 1, 3);
            $this->fail('Expected RuntimeException on HTTP 500.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('SECRET_TOKEN_XYZ', $e->getMessage());
        }

        $msg->refresh();
        $this->assertSame('retryable_failure', $msg->status);
        $this->assertStringNotContainsString('SECRET_TOKEN_XYZ', (string) $msg->last_error);

        // Unauthorized user cannot retry; authorized user can retry
        $unauth = User::forceCreate([
            'name' => 'No Perm',
            'username' => 'noperm_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view'],
        ]);
        $this->actingAs($unauth)->post(route('admin.outbound-messages.retry', $msg))->assertForbidden();

        $this->actingAs($this->owner)->post(route('admin.outbound-messages.retry', $msg))->assertRedirect();
        Queue::assertPushed(SendTelegramOrderNotification::class);
    }

    public function test_disabled_telegram_records_awaiting_configuration_without_fake_success(): void
    {
        config(['notifications.telegram_enabled' => false, 'notifications.telegram_bot_token' => null]);

        $product = $this->makeProduct('Disabled TG', '100.00', 5);
        $variant = $product->variants->first();
        $orders = app(OrderService::class);
        $quote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 1]], [], null, 'west_bank');

        $order = $orders->create([
            'source' => 'website',
            'language' => 'en',
            'full_name' => 'Disabled Test',
            'country_calling_code' => '+970',
            'phone' => '599444555',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '3',
            'idempotency_key' => 'disabled-tg-key',
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 1]],
            'codes' => [],
        ], null, 'guest:dis', 'en');

        $this->assertDatabaseHas('outbound_messages', [
            'order_id' => $order->id,
            'purpose' => TelegramOrderNotificationService::PURPOSE,
            'status' => 'awaiting_provider_configuration',
        ]);
    }

    public function test_invoice_issuance_access_control_immutability_and_print_layout(): void
    {
        config(['notifications.telegram_enabled' => false]);

        $customer1 = User::forceCreate([
            'name' => 'Customer 1',
            'username' => 'cust1_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);
        $customer2 = User::forceCreate([
            'name' => 'Customer 2',
            'username' => 'cust2_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);

        $product = $this->makeProduct('Invoice Oud', '200.00', 10);
        $variant = $product->variants->first();
        $orders = app(OrderService::class);

        // Guest order
        $guestQuote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 1]], [], null, 'west_bank');
        $guestOrder = $orders->create([
            'source' => 'website',
            'language' => 'ar',
            'full_name' => 'ضيف الفاتورة',
            'country_calling_code' => '+970',
            'phone' => '599666777',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'idempotency_key' => 'inv-guest-1',
            'quote_fingerprint' => $guestQuote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 1]],
            'codes' => [],
        ], null, 'guest:inv1', 'ar');

        $this->assertNotNull($guestOrder->invoice);
        $this->assertSame(1, OrderInvoice::where('order_id', $guestOrder->id)->count());

        // Unsigned guest invoice access -> 403
        $this->get(route('orders.invoice', $guestOrder))->assertForbidden();

        // Signed guest success page shows confirmation banner & invoice link
        $signedSuccess = URL::temporarySignedRoute('orders.success', now()->addMinutes(30), ['order' => $guestOrder->id]);
        $this->withSession(['locale' => 'ar'])->get($signedSuccess)
            ->assertOk()
            ->assertSee(__('order.order_confirmed_banner', [], 'ar'))
            ->assertSee($guestOrder->invoice->invoice_number)
            ->assertSee(__('order.invoice.print_button', [], 'ar'));

        // Signed guest invoice page works, emits private no-store, and keeps historical snapshot after product price change
        $variant->update(['retail_price_agorot' => 99900]);
        $signedInvoice = URL::temporarySignedRoute('orders.invoice', now()->addMinutes(30), ['order' => $guestOrder->id]);
        $res = $this->get($signedInvoice)->assertOk();
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $res->assertSee('dir="rtl"', false)
            ->assertSee('200.00 ₪')
            ->assertDontSee('999.00 ₪');

        // Customer 1 order
        $c1Quote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 1]], [], $customer1, 'west_bank');
        $c1Order = $orders->create([
            'source' => 'website',
            'language' => 'en',
            'full_name' => 'Customer 1',
            'country_calling_code' => '+970',
            'phone' => '599888999',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Nablus',
            'street' => 'Main',
            'building_identifier' => '9',
            'idempotency_key' => 'inv-c1-1',
            'quote_fingerprint' => $c1Quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 1]],
            'codes' => [],
        ], $customer1, 'acct:'.$customer1->id, 'en');

        // Customer 2 CANNOT access Customer 1's invoice
        $this->actingAs($customer2)->get(route('account.orders.invoice', $c1Order))->assertForbidden();

        // Customer 1 sees print invoice link in profile orders and can open LTR invoice
        $this->actingAs($customer1)->get(route('account.orders'))
            ->assertOk()
            ->assertSee(route('account.orders.invoice', $c1Order));

        $this->actingAs($customer1)->get(route('account.orders.invoice', $c1Order))
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee($c1Order->invoice->invoice_number);
    }

    public function test_unified_alerts_and_confirm_dialog_preserve_accessibility_and_old_inputs(): void
    {
        $this->get('/login?lang=ar')
            ->assertOk()
            ->assertSee('bw-confirm-dialog', false)
            ->assertSee('role="alertdialog"', false);

        // Failed login preserves username & renders unified error alert
        $this->from('/login')
            ->post('/login', [
                'username' => 'kept_username',
                'password' => 'wrong',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors();

        $this->get('/login')
            ->assertOk()
            ->assertSee('bw-alert--error', false)
            ->assertSee('role="alert"', false)
            ->assertSee('kept_username');
    }

    private function makeProduct(string $name, string $retailPrice, int $stock): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "TIA-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => $name,
            'name_en' => $name,
            'name_he' => $name,
            'slug_ar' => "tia-ar-{$suffix}",
            'slug_en' => "tia-en-{$suffix}",
            'slug_he' => "tia-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "TIA-SKU-{$suffix}",
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => $retailPrice,
                'wholesale_price' => '70.00',
                'is_active' => true,
            ]],
        ]);
        $product->variants->first()->update(['stock_quantity' => $stock]);

        return $product->refresh()->load('variants');
    }
}
