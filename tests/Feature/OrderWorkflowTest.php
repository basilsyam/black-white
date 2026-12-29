<?php

namespace Tests\Feature;

use App\Events\OrderWorkflowUpdated;
use App\Models\Coupon;
use App\Models\DeliveryRegion;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\OutboundMessage;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CouponService;
use App\Services\InventoryService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_ow_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_ow_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => $permissions,
        ]);
    }

    private function makeMerchant(string $status = 'approved', bool $active = true): User
    {
        return User::forceCreate([
            'name' => 'Merchant',
            'username' => 'merch_ow_'.uniqid(),
            'phone' => '+970599000011',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => $status,
            'active' => $active,
        ]);
    }

    private function makeProduct(User $owner, int $stock = 10, string $retail = '100.00', string $wholesale = '70.00', string $type = 'perfume'): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "OW-{$suffix}",
            'product_type' => $type,
            'name_ar' => "منتج {$suffix}",
            'name_en' => "Product {$suffix}",
            'name_he' => "מוצר {$suffix}",
            'slug_ar' => "ow-ar-{$suffix}",
            'slug_en' => "ow-en-{$suffix}",
            'slug_he' => "ow-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "OW-SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => $retail,
                    'wholesale_price' => $wholesale,
                    'is_active' => true,
                ],
            ],
        ]);

        if ($stock > 0) {
            app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', $stock, 'Initial stock');
        }

        return $product->fresh(['variants']);
    }

    private function submitWebsiteOrder(array $lines, array $codes = [], string $phone = '599123456', string $region = 'west_bank'): Order
    {
        $orders = app(OrderService::class);
        $quote = $orders->quote($lines, $codes, null, $region, "+970{$phone}");

        return $orders->create([
            'lines' => $lines,
            'codes' => $codes,
            'delivery_region_id' => $region,
            'full_name' => 'Test Customer',
            'country_calling_code' => '+970',
            'phone' => $phone,
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => 'Bldg 1',
            'quote_fingerprint' => $quote['fingerprint'],
            'idempotency_key' => 'sub-'.uniqid(),
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ], null, 'scope-'.uniqid(), 'ar');
    }

    public function test_confirmation_deducts_stock_once_prevents_competing_orders_and_rolls_back_on_shortage(): void
    {
        Event::fake([OrderWorkflowUpdated::class]);
        $owner = $this->makeOwner();
        $perfume = $this->makeProduct($owner, 3, '100.00');
        $giftBox = $this->makeProduct($owner, 2, '150.00', '110.00', 'gift_box');

        $pVar = $perfume->variants->first();
        $gVar = $giftBox->variants->first();

        // Two competing orders each requesting 2 units of perfume (only 3 in stock)
        $order1 = $this->submitWebsiteOrder([['variant_id' => $pVar->id, 'quantity' => 2]]);
        $order2 = $this->submitWebsiteOrder([['variant_id' => $pVar->id, 'quantity' => 2]]);

        // Multi-item order submitted while giftBox has 2, then 1 unit is removed before confirmation
        $orderShort = $this->submitWebsiteOrder([
            ['variant_id' => $pVar->id, 'quantity' => 1],
            ['variant_id' => $gVar->id, 'quantity' => 2],
        ]);
        app(InventoryService::class)->adjust($owner, $gVar, 'reduction', 1, 'Damaged box');
        $this->actingAs($owner)->post("/admin/orders/{$orderShort->id}/confirm", [
            'version' => $orderShort->version,
        ])->assertSessionHasErrors("lines.{$orderShort->items->last()->id}");
        $this->assertSame(3, $pVar->fresh()->stock_quantity);

        // Confirm order1 -> deducts 2 (1 left)
        $this->actingAs($owner)->post("/admin/orders/{$order1->id}/confirm", [
            'version' => $order1->version,
            'idempotency_key' => 'confirm-k1',
        ])->assertRedirect();

        $this->assertSame('confirmed', $order1->fresh()->status);
        $this->assertSame(1, $pVar->fresh()->stock_quantity);
        $this->assertSame(2, $order1->items()->first()->confirmed_quantity);

        // Idempotent replay does not deduct again
        $this->actingAs($owner)->post("/admin/orders/{$order1->id}/confirm", [
            'version' => $order1->version,
            'idempotency_key' => 'confirm-k1',
        ])->assertRedirect();
        $this->assertSame(1, $pVar->fresh()->stock_quantity);

        // Competing order2 must be blocked due to insufficient stock (1 available, 2 requested)
        $this->actingAs($owner)->post("/admin/orders/{$order2->id}/confirm", [
            'version' => $order2->version,
        ])->assertSessionHasErrors("lines.{$order2->items->first()->id}");
        $this->assertSame('new', $order2->fresh()->status);
        $this->assertSame(1, $pVar->fresh()->stock_quantity);
    }

    public function test_custom_statuses_core_protection_historical_labels_and_delivery_gate(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct($owner, 5);
        $order = $this->submitWebsiteOrder([['variant_id' => $product->variants->first()->id, 'quantity' => 1]]);

        // Core status cannot be archived
        $coreConfirmed = OrderStatus::where('code', 'confirmed')->firstOrFail();
        $this->actingAs($owner)->post("/admin/order-statuses/{$coreConfirmed->id}/archive")
            ->assertSessionHasErrors('status');

        // Create custom follow-up status
        $this->actingAs($owner)->post('/admin/order-statuses', [
            'code' => 'vip_follow_up',
            'fulfillment_semantics' => 'follow_up',
            'name_ar' => 'متابعة خاصة',
            'name_en' => 'VIP Follow Up',
            'name_he' => 'מעקב מיוחד',
        ])->assertRedirect();

        $custom = OrderStatus::where('code', 'vip_follow_up')->firstOrFail();

        // Transition to custom follow-up status does not deduct stock
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/transition", [
            'status' => 'vip_follow_up',
            'version' => $order->version,
        ])->assertRedirect();
        $this->assertSame(5, $product->variants->first()->fresh()->stock_quantity);

        // Rename custom status -> historical OrderHistory preserves old label
        $this->actingAs($owner)->patch("/admin/order-statuses/{$custom->id}", [
            'name_ar' => 'متابعة VIP محدثة',
            'name_en' => 'VIP Updated',
            'name_he' => 'VIP מעודכן',
        ])->assertRedirect();

        $history = $order->histories()->where('status', 'vip_follow_up')->firstOrFail();
        $this->assertSame('VIP Follow Up', $history->status_label);

        // Cannot jump directly to delivered without confirmation
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/transition", [
            'status' => 'delivered',
            'version' => $order->fresh()->version,
        ])->assertSessionHasErrors('status');
    }

    public function test_cancellation_restoration_review_and_reconfirmation_ledger(): void
    {
        $owner = $this->makeOwner();
        // The ledger scenario needs four units; gift boxes are not subject to the perfume cap.
        $product = $this->makeProduct($owner, 10, '100.00', '70.00', 'gift_box');
        $variant = $product->variants->first();

        $order = $this->submitWebsiteOrder([['variant_id' => $variant->id, 'quantity' => 4]]);
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '100.00',
            'method' => 'cash',
        ])->assertRedirect();
        $order->refresh();

        // Confirm -> 6 remaining, 4 confirmed_quantity
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/confirm", [
            'version' => $order->version,
        ])->assertRedirect();
        $this->assertSame(6, $variant->fresh()->stock_quantity);

        $item = $order->items()->firstOrFail();

        // Partial restoration without discrepancy reason fails
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/cancel", [
            'version' => $order->fresh()->version,
            'reason' => 'Customer changed mind',
            'restoration_quantities' => [$item->id => 2],
        ])->assertSessionHasErrors("discrepancy_reasons.{$item->id}");

        // Excessive restoration fails
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/cancel", [
            'version' => $order->fresh()->version,
            'reason' => 'Customer changed mind',
            'restoration_quantities' => [$item->id => 5],
            'discrepancy_reasons' => [$item->id => 'Extra'],
        ])->assertSessionHasErrors("restoration_quantities.{$item->id}");

        // Partial restoration of 2 units (2 units remained unreturned) -> paid order flagged for financial review
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/cancel", [
            'version' => $order->fresh()->version,
            'reason' => 'Customer kept 2 units',
            'restoration_quantities' => [$item->id => 2],
            'discrepancy_reasons' => [$item->id => '2 units damaged in transit'],
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame('canceled', $order->status);
        $this->assertTrue($order->requires_financial_review);
        $this->assertSame(10000, $order->paid_amount_agorot);
        $this->assertSame(8, $variant->fresh()->stock_quantity);
        $this->assertSame(2, $item->fresh()->confirmed_quantity);

        // Reconfirm -> deducts only the 2 missing units (not all 4!)
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/reconfirm", [
            'version' => $order->version,
            'reason' => 'Customer re-ordered full 4',
        ])->assertRedirect();

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(6, $variant->fresh()->stock_quantity);
        $this->assertSame(4, $item->fresh()->confirmed_quantity);
    }

    public function test_confirmed_order_editing_manual_override_and_coupon_revalidation(): void
    {
        $owner = $this->makeOwner();
        $p1 = $this->makeProduct($owner, 10, '100.00');
        $p2 = $this->makeProduct($owner, 10, '200.00');
        $v1 = $p1->variants->first();
        $v2 = $p2->variants->first();

        $coupon = app(CouponService::class)->createCoupon($owner, [
            'code' => 'SAVE10',
            'name' => 'Save 10',
            'type' => 'merchandise',
            'audience' => 'retail',
            'scope_type' => 'all',
            'retail_enabled' => true,
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'min_order_agorot' => 15000,
            'status' => 'active',
        ]);

        $order = $this->submitWebsiteOrder([
            ['variant_id' => $v1->id, 'quantity' => 2],
        ], ['SAVE10']);

        $this->assertSame(2000, $order->merchandise_coupon_discount_agorot);

        $originalTotal = $order->final_total_agorot;
        $this->actingAs($owner)->patch("/admin/orders/{$order->id}/lines", [
            'version' => $order->version,
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2, 'price_mode' => 'keep_historical']],
        ])->assertRedirect();
        $order->refresh();
        $this->assertSame($originalTotal, $order->final_total_agorot);
        $this->assertSame(20000, $order->items()->firstOrFail()->line_subtotal_agorot);
        $this->assertSame(18000, $order->items()->firstOrFail()->final_line_total_agorot);

        // Confirm order (deducts 2 of v1 -> 8 left)
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/confirm", [
            'version' => $order->version,
        ])->assertRedirect();
        $this->assertSame(8, $v1->fresh()->stock_quantity);

        // Edit confirmed order: increase v1 to 3 (+1), add v2 qty 1, apply manual price on v1 (removes coupon from v1)
        $this->actingAs($owner)->confirmOrderPatch("/admin/orders/{$order->id}/lines", [
            'version' => $order->fresh()->version,
            'reason' => 'VIP adjustment',
            'lines' => [
                [
                    'variant_id' => $v1->id,
                    'quantity' => 3,
                    'price_mode' => 'manual',
                    'manual_price' => '80.00',
                    'manual_price_reason' => 'VIP agreement',
                ],
                [
                    'variant_id' => $v2->id,
                    'quantity' => 1,
                    'price_mode' => 'use_current',
                ],
            ],
        ])->assertOk();

        $this->assertSame(7, $v1->fresh()->stock_quantity);
        $this->assertSame(9, $v2->fresh()->stock_quantity);

        $item1 = $order->items()->where('variant_id', $v1->id)->firstOrFail();
        $this->assertTrue($item1->is_manual_price);
        $this->assertSame(8000, $item1->final_unit_price_agorot);
        $this->assertSame(0, $item1->coupon_discount_agorot);
        $this->assertEquals($order->fresh()->final_total_agorot, $order->items()->sum('final_line_total_agorot') + $order->delivery_fee_agorot);

        // Verify delta movement was logged
        $this->assertTrue(
            InventoryMovement::where('order_id', $order->id)
                ->where('movement_type', 'order_increase_deduction')
                ->where('quantity_change', -1)
                ->exists()
        );
    }

    public function test_manual_order_creation_wholesale_guard_and_stale_concurrency(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct($owner, 10, '100.00', '65.00');
        $variant = $product->variants->first();
        $pendingMerchant = $this->makeMerchant('pending', true);
        $approvedMerchant = $this->makeMerchant('approved', true);

        // Unapproved merchant cannot be used for wholesale manual order
        $this->actingAs($owner)->post('/admin/orders', [
            'source' => 'whatsapp',
            'language' => 'ar',
            'full_name' => 'Pending Guy',
            'country_calling_code' => '+970',
            'phone' => '599111222',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Nablus',
            'street' => 'St 1',
            'building_identifier' => 'B1',
            'wholesale_account_id' => $pendingMerchant->id,
            'lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ])->assertSessionHasErrors('wholesale_account_id');

        // Approved merchant manual order + immediate confirm + receipt outbox
        $this->actingAs($owner)->post('/admin/orders', [
            'source' => 'phone',
            'language' => 'en',
            'full_name' => 'Approved Merchant',
            'country_calling_code' => '+970',
            'phone' => '599333444',
            'delivery_region_id' => 'jerusalem',
            'governorate' => 'Jerusalem',
            'street' => 'St 2',
            'building_identifier' => 'B2',
            'wholesale_account_id' => $approvedMerchant->id,
            'send_initial_receipt' => '1',
            'confirm_now' => '1',
            'lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('wholesale', $order->customer_audience);
        $this->assertSame('confirmed', $order->status);
        $this->assertSame(8, $variant->fresh()->stock_quantity);
        $this->assertSame(6500, $order->items->first()->final_unit_price_agorot);
        $this->assertTrue(OutboundMessage::where('order_id', $order->id)->where('channel', 'telegram')->exists());

        // Stale version update returns 409 Conflict
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/cancel", [
            'version' => 999,
            'reason' => 'Stale attempt',
        ])->assertStatus(409);

        // Unauthorized employee cannot confirm or cancel
        $viewOnlyEmployee = $this->makeEmployee(['orders.view']);
        $this->actingAs($viewOnlyEmployee)->post("/admin/orders/{$order->id}/cancel", [
            'version' => $order->version,
            'reason' => 'No permission',
        ])->assertForbidden();
    }

    public function test_delivery_region_modification_updates_fee_only_when_region_changes(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct($owner, 10, '100.00');
        $order = $this->submitWebsiteOrder([['variant_id' => $product->variants->first()->id, 'quantity' => 1]], [], '599555666', 'west_bank');

        $initialFee = $order->delivery_fee_agorot;
        DeliveryRegion::where('identifier', 'west_bank')->update(['delivery_fee_agorot' => 2500]);

        // Address edit in SAME region preserves historical 2000 agorot fee
        $this->actingAs($owner)->patch("/admin/orders/{$order->id}/customer", [
            'version' => $order->version,
            'customer_name' => 'Updated Name',
            'country_calling_code' => '+970',
            'phone' => '599555666',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'New Street',
            'building_identifier' => 'Bldg 9',
        ])->assertRedirect();

        $this->assertSame($initialFee, $order->fresh()->delivery_fee_agorot);

        // Changing region to jerusalem applies jerusalem's 3000 agorot fee
        $this->actingAs($owner)->confirmOrderPatch("/admin/orders/{$order->id}/customer", [
            'version' => $order->fresh()->version,
            'customer_name' => 'Updated Name',
            'country_calling_code' => '+970',
            'phone' => '599555666',
            'delivery_region_id' => 'jerusalem',
            'governorate' => 'Jerusalem',
            'street' => 'New Street',
            'building_identifier' => 'Bldg 9',
        ])->assertOk();

        $this->assertSame(3000, $order->fresh()->delivery_fee_agorot);
    }

    public function test_manual_coupon_allocation_and_idempotent_confirmation(): void
    {
        $owner = $this->makeOwner();
        $variant = $this->makeProduct($owner)->variants->first();
        $other = $this->makeProduct($owner)->variants->first();
        foreach ([
            ['code' => 'MANUAL10', 'type' => 'merchandise', 'retail_method' => 'percentage', 'retail_value' => 1000],
            ['code' => 'SHIPFREE', 'type' => 'delivery', 'retail_method' => 'free'],
        ] as $coupon) {
            app(CouponService::class)->createCoupon($owner, $coupon + [
                'name' => $coupon['code'], 'audience' => 'retail', 'scope_type' => 'all', 'status' => 'active',
            ]);
        }
        $payload = [
            'source' => 'phone', 'language' => 'en', 'full_name' => 'Customer',
            'country_calling_code' => '+970', 'phone' => '599111222', 'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah', 'street' => 'Main', 'building_identifier' => '1',
            'idempotency_key' => 'manual-replay', 'confirm_now' => true, 'codes' => ['MANUAL10'],
            'lines' => [
                ['variant_id' => $variant->id, 'quantity' => 2],
                ['variant_id' => $other->id, 'quantity' => 1, 'manual_price' => '75.00', 'manual_price_reason' => 'Agreed price'],
            ],
        ];
        $this->actingAs($owner)->post('/admin/orders', $payload)->assertRedirect();
        $this->post('/admin/orders', $payload)->assertRedirect();
        $order = Order::sole();
        $this->assertSame(27500, $order->final_total_agorot);
        $this->assertSame(2000, $order->merchandise_coupon_discount_agorot);
        $this->assertSame(0, $order->delivery_coupon_discount_agorot);
        $this->assertEquals($order->final_total_agorot, $order->items()->sum('final_line_total_agorot') + ($order->delivery_fee_agorot - $order->delivery_coupon_discount_agorot));
        $this->assertSame(0, $order->items()->where('variant_id', $other->id)->firstOrFail()->coupon_discount_agorot);
        $this->assertSame(8, $variant->fresh()->stock_quantity);
        $this->assertDatabaseCount('coupon_reservations', 1);
        $this->postJson('/admin/orders', [...$payload, 'full_name' => 'Different payload'])->assertConflict();
    }

    public function test_edits_revalidate_reserved_scope_minimum_delivery_region_and_phone(): void
    {
        $owner = $this->makeOwner();
        $eligible = $this->makeProduct($owner)->variants->first();
        $other = $this->makeProduct($owner)->variants->first();
        app(CouponService::class)->createCoupon($owner, [
            'code' => 'SCOPED', 'name' => 'Scoped', 'type' => 'merchandise', 'audience' => 'retail',
            'scope_type' => 'products', 'product_ids' => [$eligible->product_id], 'retail_method' => 'percentage',
            'retail_value' => 1000, 'minimum_merchandise_agorot' => 15000, 'status' => 'active',
        ]);
        $delivery = app(CouponService::class)->createCoupon($owner, [
            'code' => 'REGION', 'name' => 'Region', 'type' => 'delivery', 'audience' => 'retail',
            'scope_type' => 'regions', 'scope_regions' => ['west_bank'], 'retail_method' => 'free',
            'per_phone_limit' => 1, 'status' => 'active',
        ]);
        $lines = [['variant_id' => $eligible->id, 'quantity' => 1], ['variant_id' => $other->id, 'quantity' => 1]];
        $scopedOrder = $this->submitWebsiteOrder($lines, ['SCOPED']);
        $deliveryOrder = $this->submitWebsiteOrder($lines, ['REGION']);
        $this->submitWebsiteOrder($lines, ['REGION'], '599111222');
        $delivery->update(['ends_at' => now()->subDay()]);
        $this->actingAs($owner)->confirmOrderPatch("/admin/orders/{$scopedOrder->id}/lines", [
            'version' => $scopedOrder->version, 'lines' => [$lines[1]],
        ])->assertOk();
        $scopedOrder->refresh();
        $this->assertSame(0, $scopedOrder->merchandise_coupon_discount_agorot);
        $this->assertSame(12000, $scopedOrder->final_total_agorot);
        $this->confirmOrderPatch("/admin/orders/{$deliveryOrder->id}/customer", [
            'version' => $deliveryOrder->version, 'customer_name' => 'Customer', 'country_calling_code' => '+970',
            'phone' => '599111222', 'delivery_region_id' => 'west_bank', 'governorate' => 'Ramallah',
            'street' => 'Main', 'building_identifier' => '1',
        ])->assertOk();
        $this->assertSame(0, $deliveryOrder->fresh()->delivery_coupon_discount_agorot);
        $this->assertDatabaseHas('coupon_reservations', [
            'coupon_id' => $delivery->id, 'order_reference' => $deliveryOrder->order_number, 'state' => 'released',
        ]);
    }

    public function test_discounted_canceled_order_requires_explicit_reconfirmation_without_released_coupon(): void
    {
        $owner = $this->makeOwner();
        $variant = $this->makeProduct($owner)->variants->first();
        app(CouponService::class)->createCoupon($owner, [
            'code' => 'RECONFIRM', 'name' => 'Reconfirm', 'type' => 'merchandise',
            'audience' => 'retail', 'scope_type' => 'all', 'retail_method' => 'percentage',
            'retail_value' => 1000, 'status' => 'active',
        ]);
        $order = $this->submitWebsiteOrder([['variant_id' => $variant->id, 'quantity' => 1]], ['RECONFIRM']);
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/cancel", [
            'version' => $order->version, 'reason' => 'Canceled before confirmation',
        ])->assertRedirect();
        $order->refresh();
        $payload = ['version' => $order->version, 'reason' => 'Customer returned'];
        $this->postJson("/admin/orders/{$order->id}/reconfirm", $payload)->assertUnprocessable();
        $this->assertSame('canceled', $order->fresh()->status);
        $this->assertSame(10, $variant->fresh()->stock_quantity);
        $this->postJson("/admin/orders/{$order->id}/reconfirm", [...$payload, 'drop_released_coupons' => true])->assertOk();
        $this->assertSame(12000, $order->fresh()->final_total_agorot);
        $this->assertSame(0, $order->items()->firstOrFail()->coupon_discount_agorot);
        $this->assertSame(9, $variant->fresh()->stock_quantity);
    }
}
