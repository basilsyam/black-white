<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CouponReservation;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CouponService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CouponsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::forceCreate([
            'name' => 'Coupon Owner',
            'username' => 'coupon_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function employee(array $permissions): User
    {
        return User::forceCreate([
            'name' => 'Coupon Employee',
            'username' => 'coupon_employee_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => $permissions,
        ]);
    }

    private function product(string $retail = '200.00', string $productType = 'perfume')
    {
        $suffix = uniqid();

        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "CP-{$suffix}",
            'product_type' => $productType,
            'name_ar' => "منتج {$suffix}",
            'name_en' => "Product {$suffix}",
            'name_he' => "מוצר {$suffix}",
            'slug_ar' => "cp-ar-{$suffix}",
            'slug_en' => "cp-en-{$suffix}",
            'slug_he' => "cp-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "CP-SKU-{$suffix}",
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => $retail,
                'wholesale_price' => '140.00',
                'is_active' => true,
            ]],
        ]);
        $product->variants->first()->update(['stock_quantity' => 10]);

        return $product->refresh()->load('variants');
    }

    private function coupon(array $overrides = []): Coupon
    {
        return Coupon::create(array_merge([
            'code' => 'SAVE10',
            'name' => 'Save Ten',
            'type' => 'merchandise',
            'audience' => 'retail',
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'scope_type' => 'all',
            'status' => 'active',
        ], $overrides));
    }

    public function test_percentage_coupon_uses_exact_pricing_and_normalizes_code(): void
    {
        $product = $this->product('200.00');
        $coupon = $this->coupon(['code' => 'SAVE-10']);

        $quote = app(CouponService::class)->quote(
            [['variant_id' => $product->variants->first()->id, 'quantity' => 1]],
            [' save 10 '],
            null,
        );

        $this->assertSame('SAVE10', $coupon->code);
        $this->assertSame(2000, $quote['merchandise_discount_agorot']);
        $this->assertSame(18000, $quote['final_order_total_agorot']);
        $this->assertSame('SAVE10', $quote['applied'][0]['code']);
    }

    public function test_best_coupon_per_product_and_fixed_delivery_coupon(): void
    {
        $product = $this->product('200.00');
        $variant = $product->variants->first();
        $this->coupon(['code' => 'TEN', 'retail_value' => 1000]);
        $this->coupon(['code' => 'TWENTY', 'retail_value' => 2000]);
        $this->coupon([
            'code' => 'DELIVERY',
            'type' => 'delivery',
            'retail_method' => 'percentage',
            'retail_value' => 5000,
            'scope_type' => 'all',
        ]);

        $quote = app(CouponService::class)->quote(
            [['variant_id' => $variant->id, 'quantity' => 1]],
            ['TWENTY'],
            null,
            null,
            7000,
            'inside_israel',
        );

        $this->assertSame('TWENTY', $quote['applied'][0]['code']);
        $this->assertSame(4000, $quote['merchandise_discount_agorot']);

        $deliveryQuote = app(CouponService::class)->quote(
            [['variant_id' => $variant->id, 'quantity' => 1]],
            ['DELIVERY'],
            null,
            null,
            7000,
            'inside_israel',
        );

        $this->assertSame(3500, $deliveryQuote['delivery_discount_agorot']);
        $this->assertSame(3500, $deliveryQuote['final_delivery_fee_agorot']);

        $this->expectException(ValidationException::class);
        app(CouponService::class)->quote(
            [['variant_id' => $variant->id, 'quantity' => 1]],
            ['TEN', 'TWENTY', 'DELIVERY'],
            null,
            null,
            7000,
            'inside_israel',
        );
    }

    public function test_fixed_order_coupon_applies_once_across_eligible_products(): void
    {
        $p1 = $this->product('100.00');
        $p2 = $this->product('100.00');
        $this->coupon([
            'code' => 'FIXED',
            'retail_method' => 'fixed_order',
            'retail_value' => 5000,
        ]);

        $quote = app(CouponService::class)->quote([
            ['variant_id' => $p1->variants->first()->id, 'quantity' => 1],
            ['variant_id' => $p2->variants->first()->id, 'quantity' => 1],
        ], ['FIXED'], null);

        $this->assertSame(5000, $quote['merchandise_discount_agorot']);
        $this->assertCount(2, $quote['applied'][0]['allocation']);
    }

    public function test_scope_and_minimum_order_are_enforced_before_coupon_discount(): void
    {
        $perfume = $this->product('200.00', 'perfume');
        $bakhoor = $this->product('100.00', 'bakhoor');
        $this->coupon([
            'code' => 'PERFUME',
            'scope_type' => 'product_types',
            'scope_product_types' => ['perfume'],
            'minimum_merchandise_agorot' => 30000,
        ]);

        $eligible = app(CouponService::class)->quote([
            ['variant_id' => $perfume->variants->first()->id, 'quantity' => 1],
            ['variant_id' => $bakhoor->variants->first()->id, 'quantity' => 1],
        ], ['PERFUME'], null);
        $this->assertSame(2000, $eligible['merchandise_discount_agorot']);

        $belowMinimum = app(CouponService::class)->quote([
            ['variant_id' => $perfume->variants->first()->id, 'quantity' => 1],
        ], ['PERFUME'], null);
        $this->assertSame('minimum_order_not_satisfied', $belowMinimum['ineligible'][0]['reason']);
        $this->assertSame(30000, $belowMinimum['ineligible'][0]['minimum_merchandise_agorot']);
        $this->assertSame(20000, $belowMinimum['ineligible'][0]['current_merchandise_agorot']);
        $this->assertSame(10000, $belowMinimum['ineligible'][0]['remaining_merchandise_agorot']);
    }

    public function test_coupon_minimum_message_explains_product_shortfall_without_counting_delivery_in_three_languages(): void
    {
        $product = $this->product('41.00');
        $this->coupon(['code' => 'MIN50', 'minimum_merchandise_agorot' => 5000]);
        $payload = [
            'codes' => ['MIN50'],
            'lines' => [['variant_id' => $product->variants->first()->id, 'quantity' => 1]],
            'delivery_fee_agorot' => 2000,
        ];

        foreach (['ar' => 'رسوم التوصيل', 'en' => 'Delivery fees', 'he' => 'דמי המשלוח'] as $locale => $deliveryText) {
            $response = $this->withSession(['locale' => $locale])->postJson('/coupons/validate', $payload);
            $response
                ->assertOk()
                ->assertJsonPath('ineligible.0.reason', 'minimum_order_not_satisfied')
                ->assertJsonPath('ineligible.0.minimum_merchandise_agorot', 5000)
                ->assertJsonPath('ineligible.0.current_merchandise_agorot', 4100)
                ->assertJsonPath('ineligible.0.remaining_merchandise_agorot', 900)
                ->assertJsonPath('final_order_total_agorot', 6100)
                ->assertJsonPath('ineligible.0.message', __('coupon.minimum_order_details', [
                    'minimum' => '50.00', 'current' => '41.00', 'remaining' => '9.00',
                ]));
            $this->assertStringContainsString($deliveryText, $response->json('ineligible.0.message'));
        }
    }

    public function test_checkout_explains_unknown_coupon_codes_in_each_language(): void
    {
        foreach (['ar', 'en', 'he'] as $locale) {
            $this->withSession(['locale' => $locale])
                ->get('/checkout')
                ->assertOk()
                ->assertSee(__('coupon.invalid_coupon'));
        }
    }

    public function test_usage_limit_and_phone_limit_are_enforced_at_reservation(): void
    {
        $coupon = $this->coupon([
            'code' => 'LIMIT',
            'max_uses' => 1,
            'per_phone_limit' => 1,
        ]);
        $service = app(CouponService::class);

        $service->reserve(['LIMIT'], 'order-1', ['audience' => 'retail'], null, '+970 599-000-001');

        try {
            $service->reserve(['LIMIT'], 'order-2', ['audience' => 'retail'], null, '970599000001');
            $this->fail('The same normalized phone should not reserve twice.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $this->assertSame(1, CouponReservation::where('coupon_id', $coupon->id)->count());
    }

    public function test_reservation_lifecycle_is_idempotent(): void
    {
        $this->coupon(['code' => 'LIFE']);
        $service = app(CouponService::class);
        $reservation = $service->reserve(['LIFE'], 'order-life', ['audience' => 'retail'])->first();

        $consumed = $service->consume($reservation, true, true);
        $this->assertSame('consumed', $consumed->state);
        $this->assertSame('consumed', $service->consume($consumed, true, true)->state);

        $reserved = $service->returnToReserved($consumed);
        $this->assertSame('reserved', $reserved->state);
        $this->assertSame('released', $service->release($reserved, 'canceled')->state);
        $this->assertSame('released', $service->release($reservation, 'canceled')->state);
        $this->assertSame(
            ['reserved', 'consumed', 'reserved', 'released'],
            collect($reservation->refresh()->snapshot['state_history'])->pluck('state')->all(),
        );
    }

    public function test_authorized_admin_can_create_coupon(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post('/admin/coupons', [
            'code' => 'admin save',
            'name' => 'Admin Coupon',
            'type' => 'merchandise',
            'audience' => 'retail',
            'retail_method' => 'percentage',
            'retail_value' => '10',
            'scope_type' => 'all',
            'status' => 'active',
        ])->assertRedirect();

        $this->assertDatabaseHas('coupons', ['code' => 'ADMINSAVE', 'status' => 'active']);
    }

    public function test_coupon_permission_is_enforced_by_coupon_type(): void
    {
        $employee = $this->employee(['promotions.manage_merchandise_coupons']);

        $this->actingAs($employee)->post('/admin/coupons', [
            'code' => 'EMPLOYEE',
            'name' => 'Employee Coupon',
            'type' => 'merchandise',
            'audience' => 'retail',
            'retail_method' => 'percentage',
            'retail_value' => '10',
            'scope_type' => 'all',
            'status' => 'active',
        ])->assertRedirect();

        $this->actingAs($employee)->post('/admin/coupons', [
            'code' => 'DELIVERY',
            'name' => 'Delivery Coupon',
            'type' => 'delivery',
            'audience' => 'retail',
            'retail_method' => 'free',
            'retail_value' => '0',
            'scope_type' => 'all',
            'status' => 'active',
        ])->assertForbidden();
    }

    public function test_public_validation_endpoint_returns_server_calculated_discount(): void
    {
        $product = $this->product('200.00');
        $this->coupon(['code' => 'PUBLIC']);

        $this->postJson('/coupons/validate', [
            'codes' => ['PUBLIC'],
            'lines' => [['variant_id' => $product->variants->first()->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('audience', 'retail')
            ->assertJsonPath('merchandise_discount_agorot', 2000);
    }

    public function test_per_phone_limit_blocks_bypass_between_guest_and_logged_in_account(): void
    {
        $product = $this->product('200.00');
        $variantId = $product->variants->first()->id;
        $coupon = $this->coupon(['code' => 'ONCEONLY', 'per_phone_limit' => 1]);
        $service = app(CouponService::class);

        $customer = User::forceCreate([
            'name' => 'Clever Customer',
            'username' => 'clever_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'retail_customer',
            'active' => true,
            'phone' => '+970599982722',
        ]);

        // 1) Guest reserves ONCEONLY with the customer's registered phone
        $guestQuote = $service->quote(
            [['variant_id' => $variantId, 'quantity' => 1]],
            ['ONCEONLY'],
            null,
            '+970599982722',
        );
        $service->reserve(['ONCEONLY'], 'ORD-GUEST-1', $guestQuote, null, '+970599982722');

        // 2) Same customer logs in and tries to reuse ONCEONLY even with a different phone
        $loggedQuote = $service->quote(
            [['variant_id' => $variantId, 'quantity' => 1]],
            ['ONCEONLY'],
            $customer,
            '+970599111222',
        );
        $this->assertSame('phone_limit_reached', $loggedQuote['ineligible'][0]['reason']);

        $this->expectException(ValidationException::class);
        $service->reserve(['ONCEONLY'], 'ORD-AUTH-2', $loggedQuote, $customer, '+970599111222');
    }

    public function test_free_delivery_coupon_saves_without_value_field(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post('/admin/coupons', [
            'code' => 'freeship',
            'name' => 'Free Delivery',
            'type' => 'delivery',
            'audience' => 'retail',
            'retail_method' => 'free',
            'scope_type' => 'all',
            'status' => 'active',
        ])->assertRedirect();

        $this->assertDatabaseHas('coupons', [
            'code' => 'FREESHIP',
            'type' => 'delivery',
            'retail_method' => 'free',
            'retail_value' => 0,
        ]);
    }

    public function test_coupon_with_one_blank_audience_saves_and_can_be_edited_later_for_both_and_dates(): void
    {
        $owner = $this->owner();

        // Create with audience=both but wholesale left blank -> saves cleanly for retail only
        $this->actingAs($owner)->post('/admin/coupons', [
            'code' => 'FLEX10',
            'name' => 'Flexible Coupon',
            'type' => 'merchandise',
            'audience' => 'both',
            'retail_method' => 'fixed_order',
            'retail_value' => '10',
            'wholesale_method' => '',
            'wholesale_value' => '',
            'scope_type' => 'all',
            'ends_at' => '2026-12-31T23:59',
            'status' => 'active',
        ])->assertRedirect();

        $coupon = Coupon::where('code', 'FLEX10')->firstOrFail();
        $this->assertSame('retail', $coupon->audience);
        $this->assertSame(1000, $coupon->retail_value);
        $this->assertNull($coupon->wholesale_method);

        // Edit later to enable wholesale and shorten end date
        $this->actingAs($owner)->patch("/admin/coupons/{$coupon->id}", [
            'version' => $coupon->version,
            'code' => 'FLEX10',
            'name' => 'Flexible Coupon',
            'type' => 'merchandise',
            'audience' => 'both',
            'retail_method' => 'fixed_order',
            'retail_value' => '10.00',
            'wholesale_method' => 'percentage',
            'wholesale_value' => '15',
            'scope_type' => 'all',
            'ends_at' => '2026-12-29T18:00',
            'status' => 'active',
        ])->assertRedirect();

        $coupon->refresh();
        $this->assertSame('both', $coupon->audience);
        $this->assertSame(1000, $coupon->retail_value);
        $this->assertSame('percentage', $coupon->wholesale_method);
        $this->assertSame(1500, $coupon->wholesale_value);

        $this->actingAs($owner)
            ->get(route('admin.coupons.show', $coupon))
            ->assertOk();
    }
}
