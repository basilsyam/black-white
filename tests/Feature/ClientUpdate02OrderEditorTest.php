<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Order;
use App\Models\OrderInvoice;
use App\Models\OrderInvoiceVersion;
use App\Models\OrderPayment;
use App\Models\OutboundMessage;
use App\Models\Product;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferTarget;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\FinancialService;
use App\Services\OrderInvoiceService;
use App\Services\OrderService;
use App\Services\OrderWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientUpdate02OrderEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::forceCreate([
            'name' => 'Owner',
            'username' => 'cu02_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    public function test_manual_price_override_keeps_catalog_prices_and_rejects_negative_or_zero(): void
    {
        $p1 = $this->makeProduct('Oud Royal', '150.00', '100.00', 10);
        $v1 = $p1->variants->first();
        $order = $this->createOrder([['variant_id' => $v1->id, 'quantity' => 2]]);

        $this->actingAs($this->owner);

        // Reject negative & zero paid prices
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'reason' => 'Bad price',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'manual', 'manual_price' => '-5.00', 'manual_price_reason' => 'Test']],
        ])->assertStatus(422);

        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'reason' => 'Zero price',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'manual', 'manual_price' => '0.00', 'manual_price_reason' => 'Test']],
        ])->assertStatus(422);

        // Override to 130.00 (price decreased) -> catalog remains 150.00
        $res = $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'idempotency_key' => 'cu02-price-130',
            'reason' => 'VIP customer agreement',
            'internal_note' => 'Secret internal note',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'manual', 'manual_price' => '130.00', 'manual_price_reason' => 'Agreed discount']],
        ])->assertOk();

        $res->assertJsonPath('preview.financial_diff_agorot', -4000);
        $res->assertJsonPath('preview.line_diffs.0.status', 'price_decreased');
        $this->assertSame(15000, $v1->fresh()->retail_price_agorot);
        $this->assertSame(10000, $v1->fresh()->wholesale_price_agorot);

        $item = $order->fresh()->items->first();
        $this->assertSame(15000, $item->original_unit_price_agorot);
        $this->assertSame(15000, $item->previous_unit_price_agorot);
        $this->assertSame(13000, $item->final_unit_price_agorot);
        $this->assertSame('Agreed discount', $item->manual_price_reason);
        $this->assertSame($this->owner->id, $item->manual_price_by);

        // Idempotency replay does not create a duplicate invoice version
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'idempotency_key' => 'cu02-price-130',
            'reason' => 'VIP customer agreement',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'manual', 'manual_price' => '130.00', 'manual_price_reason' => 'Agreed discount']],
        ])->assertOk();
        $this->assertSame(1, OrderInvoiceVersion::where('order_id', $order->id)->count());
    }

    public function test_preview_rolls_back_and_performs_zero_mutations(): void
    {
        $p1 = $this->makeProduct('Musk', '100.00', '70.00', 10);
        $p2 = $this->makeProduct('Amber', '80.00', '55.00', 10);
        $v1 = $p1->variants->first();
        $v2 = $p2->variants->first();

        $order = $this->createOrder([['variant_id' => $v1->id, 'quantity' => 1]], true);
        $beforeTotal = $order->final_total_agorot;
        $beforeStock1 = $v1->fresh()->stock_quantity;
        $beforeStock2 = $v2->fresh()->stock_quantity;

        $this->actingAs($this->owner);
        $res = $this->postJson(route('admin.orders.editor.preview', $order), [
            'version' => $order->version,
            'lines' => [
                ['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'keep_historical'],
                ['variant_id' => $v2->id, 'quantity' => 1, 'price_mode' => 'use_current'],
            ],
            'delivery_fee' => '30.00',
            'delivery_fee_override_reason' => 'Special courier',
            'manual_discount' => '10.00',
            'manual_discount_reason' => 'Goodwill',
        ])->assertOk();

        $res->assertJsonPath('preview.after.final_total_agorot', 30000); // 200 + 80 - 10 + 30
        $this->assertSame($beforeTotal, $order->fresh()->final_total_agorot);
        $this->assertSame($beforeStock1, $v1->fresh()->stock_quantity);
        $this->assertSame($beforeStock2, $v2->fresh()->stock_quantity);
        $this->assertSame(0, OrderInvoiceVersion::where('order_id', $order->id)->count());
        $this->assertSame(0, OutboundMessage::where('order_id', $order->id)->where('purpose', 'like', 'telegram_order_edit_%')->count());
    }

    public function test_confirmed_order_inventory_add_remove_swap_and_insufficient_stock(): void
    {
        $p1 = $this->makeProduct('Perfume A', '100.00', '70.00', 5, 'incense');
        $p2 = $this->makeProduct('Perfume B', '120.00', '80.00', 2, 'incense');
        $v1 = $p1->variants->first();
        $v2 = $p2->variants->first();

        $order = $this->createOrder([['variant_id' => $v1->id, 'quantity' => 2]], true); // v1 stock: 3
        $this->assertSame(3, $v1->fresh()->stock_quantity);

        $this->actingAs($this->owner);

        // Reject exceeding available stock
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'reason' => 'Try exceeding stock',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 10, 'price_mode' => 'keep_historical']],
        ])->assertStatus(422);
        $this->assertSame(3, $v1->fresh()->stock_quantity);

        // Swap v1 -> v2 (restores 2 of v1 -> 5, deducts 2 of v2 -> 0)
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'reason' => 'Customer swapped scent',
            'lines' => [['variant_id' => $v2->id, 'quantity' => 2, 'price_mode' => 'use_current']],
        ])->assertOk();

        $this->assertSame(5, $v1->fresh()->stock_quantity);
        $this->assertSame(0, $v2->fresh()->stock_quantity);
    }

    public function test_post_fulfillment_edit_requires_permission_and_never_auto_restores_delivered_stock(): void
    {
        $p1 = $this->makeProduct('Delivered Item', '100.00', '70.00', 10, 'incense');
        $p2 = $this->makeProduct('Extra Item', '50.00', '30.00', 10, 'incense');
        $v1 = $p1->variants->first();
        $v2 = $p2->variants->first();

        $order = $this->createOrder([['variant_id' => $v1->id, 'quantity' => 2]], true);
        app(OrderWorkflowService::class)->transitionStatus($this->owner, $order->fresh(), 'delivered', $order->fresh()->version);
        $order->refresh();
        $originalInvoice = OrderInvoice::where('order_id', $order->id)->firstOrFail();

        $salesWithoutPost = User::forceCreate([
            'name' => 'Sales Restricted',
            'username' => 'cu02_sales_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view', 'orders.edit_lines', 'orders.override_price'],
        ]);

        // Denied without orders.edit_after_fulfillment
        $this->actingAs($salesWithoutPost)
            ->patchJson(route('admin.orders.editor.apply', $order), [
                'version' => $order->version,
                'reason' => 'Unauthorized post edit',
                'lines' => [['variant_id' => $v1->id, 'quantity' => 1, 'price_mode' => 'keep_historical']],
            ])->assertForbidden();

        // Owner corrects post-fulfillment: reduces v1 from 2->1 and adds v2 qty 1
        $this->actingAs($this->owner);
        $res = $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'reason' => 'Post-delivery correction',
            'lines' => [
                ['variant_id' => $v1->id, 'quantity' => 1, 'price_mode' => 'keep_historical'],
                ['variant_id' => $v2->id, 'quantity' => 1, 'price_mode' => 'use_current'],
            ],
        ])->assertOk();

        // v1 stock MUST remain 8 (NOT auto-restored!), while v2 stock deducts 1 (10 -> 9)
        $this->assertSame(8, $v1->fresh()->stock_quantity);
        $this->assertSame(9, $v2->fresh()->stock_quantity);
        $this->assertSame('delivered', $order->fresh()->status);
        // Original invoice snapshot remains immutable
        $this->assertSame(22000, $originalInvoice->fresh()->snapshot['final_total_agorot']);
        $versionRecord = OrderInvoiceVersion::where('order_id', $order->id)->firstOrFail();
        $this->assertTrue($versionRecord->is_post_fulfillment);
        $this->assertSame(22000, $versionRecord->previous_total_agorot);
        $this->assertSame(17000, $versionRecord->new_total_agorot);
        $res->assertJsonPath('preview.is_post_fulfillment', true);
    }

    public function test_promotional_gift_loss_warning_and_authorized_gift_exception(): void
    {
        $perfume = $this->makeProduct('Promo Perfume', '100.00', '70.00', 10, 'incense');
        $gift = $this->makeProduct('Gift Mini', '30.00', '20.00', 5, 'incense');
        $vPerfume = $perfume->variants->first();
        $vGift = $gift->variants->first();

        $offer = PromotionalOffer::create([
            'name_ar' => 'اشتر 2 واحصل على هدية',
            'name_en' => 'Buy 2 Get 1 Gift',
            'name_he' => 'קנה 2 קבל מתנה',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'buy_x_get_y_gift',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => [
                'buy_quantity' => 2,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_selection_mode' => 'automatic',
            ],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create(['promotional_offer_id' => $offer->id, 'role' => 'qualifying', 'target_type' => 'product', 'product_id' => $perfume->id]);
        PromotionalOfferTarget::create(['promotional_offer_id' => $offer->id, 'role' => 'gift', 'target_type' => 'variant', 'variant_id' => $vGift->id]);

        $order = $this->createOrder([['variant_id' => $vPerfume->id, 'quantity' => 2]], true);
        $giftItem = $order->items()->where('line_type', 'gift')->firstOrFail();

        // Sales without orders.manage_gifts cannot retain gift exception
        $noGiftStaff = User::forceCreate([
            'name' => 'No Gift Staff',
            'username' => 'cu02_nogift_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view', 'orders.edit_lines'],
        ]);
        $this->actingAs($noGiftStaff)->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'reason' => 'Reduce qty',
            'lines' => [['variant_id' => $vPerfume->id, 'quantity' => 1, 'price_mode' => 'keep_historical']],
            'gift_actions' => [['action' => 'retain_exception', 'gift_item_id' => $giftItem->id, 'reason' => 'VIP']],
        ])->assertForbidden();

        // Owner reduces qty to 1 (losing gift eligibility) and retains gift as documented admin exception
        $this->actingAs($this->owner);
        $res = $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->version,
            'reason' => 'Customer kept 1 + gift exception',
            'lines' => [['variant_id' => $vPerfume->id, 'quantity' => 1, 'price_mode' => 'keep_historical']],
            'gift_actions' => [['action' => 'retain_exception', 'gift_item_id' => $giftItem->id, 'reason' => 'Approved VIP exception']],
        ])->assertOk();

        $retainedGift = $order->fresh()->items()->where('line_type', 'gift')->firstOrFail();
        $this->assertSame('retained_exception', $retainedGift->gift_exception_type);
        $this->assertSame('Approved VIP exception', $retainedGift->gift_exception_reason);
        $this->assertSame(0, $retainedGift->final_line_total_agorot);
        $this->assertNotEmpty($res->json('preview.warnings'));
    }

    public function test_concurrent_edit_optimistic_locking_payment_reconciliation_and_telegram(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200)]);
        config(['notifications.telegram_enabled' => true, 'notifications.telegram_bot_token' => 'test-token', 'notifications.telegram_sales_chat_id' => '12345']);

        $p1 = $this->makeProduct('Paid Product', '250.00', '180.00', 10, 'incense');
        $v1 = $p1->variants->first();
        $order = $this->createOrder([['variant_id' => $v1->id, 'quantity' => 2]], true); // 500 + 20 delivery = 520

        // Partial payment of 200.00
        OrderPayment::create([
            'order_id' => $order->id,
            'recorded_by' => $this->owner->id,
            'type' => 'payment',
            'method' => 'cash',
            'amount_agorot' => 20000,
            'payment_reference' => 'CASH-CU02-1',
            'paid_at' => now(),
        ]);
        app(FinancialService::class)->syncOrderFinancials($order->fresh(), $this->owner);

        $this->actingAs($this->owner);
        $staleVersion = $order->fresh()->version;

        // First edit succeeds (total goes 520 -> 470, paid remains 200, outstanding = 270)
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $staleVersion,
            'reason' => 'Discount 50 ILS',
            'manual_discount' => '50.00',
            'manual_discount_reason' => 'Loyalty',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'keep_historical']],
        ])->assertOk()
            ->assertJsonPath('preview.after.outstanding_agorot', 27000)
            ->assertJsonPath('preview.after.paid_amount_agorot', 20000);

        // Historical payment untouched
        $this->assertSame(20000, $order->fresh()->paid_amount_agorot);

        // Telegram edit notification queued & delivered once for this version
        $this->assertDatabaseHas('outbound_messages', [
            'order_id' => $order->id,
            'purpose' => 'telegram_order_edit_v'.($staleVersion + 1),
        ]);

        // Second concurrent edit with staleVersion fails with 409 Conflict
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $staleVersion,
            'reason' => 'Stale concurrent write',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 1, 'price_mode' => 'keep_historical']],
        ])->assertStatus(409);
    }

    public function test_audience_price_isolation_and_customer_privacy_of_edit_history(): void
    {
        $p1 = $this->makeProduct('Secret Wholesale', '200.00', '110.00', 10, 'incense');
        $v1 = $p1->variants->first();
        $retailOrder = $this->createOrder([['variant_id' => $v1->id, 'quantity' => 1]]);

        $this->actingAs($this->owner);

        // Product search on a retail order exposes retail price (200.00) and never wholesale price (110.00)
        $searchRes = $this->getJson(route('admin.orders.editor.products', ['order' => $retailOrder, 'q' => 'Secret Wholesale']))->assertOk();
        $searchRes->assertJsonPath('items.0.variants.0.unit_price_agorot', 20000);
        $this->assertStringNotContainsString('110.00', $searchRes->getContent());

        // Save edit with internal note
        $this->patchJson(route('admin.orders.editor.apply', $retailOrder), [
            'version' => $retailOrder->version,
            'reason' => 'Public reason',
            'internal_note' => 'CONFIDENTIAL_STAFF_NOTE_XYZ',
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'keep_historical']],
        ])->assertOk();

        // Guest/customer tracking page shows updated notice, never internal note or staff audit
        $this->post(route('orders.track.lookup'), [
            'reference' => $retailOrder->public_reference,
            'country_calling_code' => '+970',
            'phone' => '599111222',
        ])->assertRedirect(route('orders.track'));

        $trackHtml = $this->get(route('orders.track'))->assertOk()->getContent();
        $this->assertStringNotContainsString('CONFIDENTIAL_STAFF_NOTE_XYZ', $trackHtml);

        // Employee without orders.view_edit_history cannot view edit versions
        $basicStaff = User::forceCreate([
            'name' => 'Basic Staff',
            'username' => 'cu02_basic_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view'],
        ]);
        $this->actingAs($basicStaff)->getJson(route('admin.orders.editor.versions', $retailOrder))->assertForbidden();
        $this->actingAs($this->owner)->getJson(route('admin.orders.editor.versions', $retailOrder))->assertOk()->assertJsonCount(1, 'versions');
    }

    public function test_dynamic_retail_perfume_limit_and_offer_exceptions_in_order_editor(): void
    {
        $perfume = $this->makeProduct('Dynamic Limit Oud', '150.00', '90.00', 20, 'perfume');
        $variant = $perfume->variants->first();

        // Raise global retail perfume limit from 2 -> 4 via StoreSetting
        \App\Models\StoreSetting::current()->update(['retail_perfume_limit' => 4]);

        $order = $this->createOrder([['variant_id' => $variant->id, 'quantity' => 1]]);
        $this->actingAs($this->owner);

        // Editing qty to 4 succeeds (respects dynamic limit 4, not hardcoded 2)
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->fresh()->version,
            'reason' => 'Within dynamic limit 4',
            'lines' => [['variant_id' => $variant->id, 'quantity' => 4, 'price_mode' => 'keep_historical']],
        ])->assertOk();

        // Editing qty to 5 fails when no exception offer exists
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->fresh()->version,
            'reason' => 'Above dynamic limit 4',
            'lines' => [['variant_id' => $variant->id, 'quantity' => 5, 'price_mode' => 'keep_historical']],
        ])->assertStatus(422);

        // Create active retail offer with allow_limit_exception = true & exception_max_quantity = 6
        $offer = PromotionalOffer::create([
            'name_ar' => 'عرض 6 عطور',
            'name_en' => '6 Perfume Deal',
            'name_he' => 'מבצע 6 בשמים',
            'description_ar' => 'وصف العرض',
            'description_en' => 'Offer description',
            'description_he' => 'תיאור המבצע',
            'audience' => 'retail',
            'targeting_mode' => 'audience',
            'offer_type' => 'quantity_fixed_price',
            'status' => 'active',
            'qualifying_scope' => 'products',
            'rule_config' => [
                'qualifying_grouping' => 'any_matching',
                'required_quantity' => 6,
                'fixed_total_price_agorot' => 75000,
                'can_repeat' => false,
            ],
            'allow_limit_exception' => true,
            'exception_max_quantity' => 6,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'created_by' => $this->owner->id,
        ]);
        $offer->targets()->create(['role' => 'qualifying', 'target_type' => 'product', 'product_id' => $perfume->id]);

        // Editing qty to 6 succeeds under active exception offer
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->fresh()->version,
            'reason' => 'Under offer exception 6',
            'lines' => [['variant_id' => $variant->id, 'quantity' => 6, 'price_mode' => 'keep_historical']],
        ])->assertOk();

        // Editing qty to 7 still fails (exceeds exception_max_quantity = 6)
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->fresh()->version,
            'reason' => 'Exceeds exception 6',
            'lines' => [['variant_id' => $variant->id, 'quantity' => 7, 'price_mode' => 'keep_historical']],
        ])->assertStatus(422);

        // Expire the offer: price-only edit on existing historical qty 6 MUST still succeed
        $offer->update(['ends_at' => now()->subMinute()]);
        $this->patchJson(route('admin.orders.editor.apply', $order), [
            'version' => $order->fresh()->version,
            'reason' => 'Price-only edit after offer expired',
            'lines' => [['variant_id' => $variant->id, 'quantity' => 6, 'price_mode' => 'manual', 'manual_price' => '125.00', 'manual_price_reason' => 'Agreed historical price']],
        ])->assertOk();
    }

    private function makeProduct(string $name, string $retailPrice, string $wholesalePrice, int $stock, string $type = 'perfume'): Product
    {
        $suffix = uniqid();
        $brand = Brand::create([
            'internal_code' => "B-{$suffix}",
            'name_ar' => 'ماركة',
            'name_en' => 'Brand',
            'name_he' => 'מותג',
            'slug_ar' => "b-ar-{$suffix}",
            'slug_en' => "b-en-{$suffix}",
            'slug_he' => "b-he-{$suffix}",
            'is_visible' => true,
        ]);
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "CU02-{$suffix}",
            'brand_id' => $brand->id,
            'product_type' => $type,
            'name_ar' => $name,
            'name_en' => $name,
            'name_he' => $name,
            'slug_ar' => "cu02-ar-{$suffix}",
            'slug_en' => "cu02-en-{$suffix}",
            'slug_he' => "cu02-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "CU02-SKU-{$suffix}",
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => $retailPrice,
                'wholesale_price' => $wholesalePrice,
                'is_active' => true,
            ]],
        ]);
        $product->variants->first()->update(['stock_quantity' => $stock]);

        return $product->refresh()->load('variants');
    }

    private function createOrder(array $lines, bool $confirm = false): Order
    {
        $orders = app(OrderService::class);
        $quote = $orders->quote($lines, [], null, 'west_bank');
        $order = $orders->create([
            'source' => 'website',
            'language' => 'ar',
            'full_name' => 'Editor Test Buyer',
            'country_calling_code' => '+970',
            'phone' => '599111222',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'idempotency_key' => 'cu02-ord-'.uniqid(),
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => $lines,
            'codes' => [],
        ], null, hash('sha256', uniqid()), 'ar');

        app(OrderInvoiceService::class)->issueForOrder($order->fresh());
        if ($confirm) {
            app(OrderWorkflowService::class)->confirm($this->owner, $order->fresh(), $order->fresh()->version);
        }

        return $order->fresh(['items']);
    }
}
