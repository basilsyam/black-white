<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\DeliveryRegion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PromotionalOffer;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CouponService;
use App\Services\OfferService;
use App\Services\PricingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionalOffersTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_promo_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_promo_'.uniqid(),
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
            'username' => 'merch_promo_'.uniqid(),
            'phone' => '+970599111222',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => $status,
            'active' => $active,
        ]);
    }

    private function makeProduct(string $retail = '120.00', ?string $wholesale = '90.00', array $overrides = []): Product
    {
        $suffix = uniqid();

        return app(CatalogService::class)->createProduct(array_merge([
            'internal_code' => "PO-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Perfume {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "po-ar-{$suffix}",
            'slug_en' => "po-en-{$suffix}",
            'slug_he' => "po-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "PO-SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => $retail,
                    'wholesale_price' => $wholesale,
                    'is_active' => true,
                ],
            ],
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'name_ar' => 'عرض كمية خاص',
            'name_en' => 'Special Quantity Deal',
            'name_he' => 'מבצע כמות מיוחד',
            'description_ar' => 'اشترِ 10 قطع مؤهلة بسعر 900 شيكل.',
            'description_en' => 'Buy 10 qualifying items for 900 ILS.',
            'description_he' => 'קנה 10 יחידות ב-900 ש"ח.',
            'audience' => 'retail',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'all',
            'required_quantity' => 10,
            'fixed_total_price' => '900.00',
            'can_repeat' => '1',
            'status' => 'draft',
            'allow_with_coupons' => '0',
            'allow_limit_exception' => ($overrides['audience'] ?? 'retail') === 'retail' && ($overrides['offer_type'] ?? 'quantity_fixed_price') === 'quantity_fixed_price' ? '1' : '0',
            'exception_max_quantity' => ($overrides['audience'] ?? 'retail') === 'retail' && ($overrides['offer_type'] ?? 'quantity_fixed_price') === 'quantity_fixed_price' ? (int) ($overrides['required_quantity'] ?? 10) : null,
        ], $overrides);
    }

    public function test_authorization_enforced_server_side(): void
    {
        $owner = $this->makeOwner();
        $unauthorizedEmployee = $this->makeEmployee(['orders.view']);
        $authorizedEmployee = $this->makeEmployee(['promotions.manage_discounts']);
        $merchant = $this->makeMerchant('approved', true);

        $this->get(route('admin.promotional-offers.index'))->assertRedirect(route('login'));

        foreach ([$unauthorizedEmployee, $merchant] as $actor) {
            $this->actingAs($actor)->get(route('admin.promotional-offers.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.promotional-offers.create'))->assertForbidden();
            $this->actingAs($actor)->post(route('admin.promotional-offers.store'), $this->basePayload())->assertForbidden();
            $this->actingAs($actor)->postJson(route('admin.promotional-offers.preview'), $this->basePayload())->assertForbidden();
            $this->actingAs($actor)->get(route('admin.promotional-offers.history'))->assertForbidden();
        }

        $this->actingAs($authorizedEmployee)->get(route('admin.promotional-offers.index'))->assertOk();
        $this->actingAs($authorizedEmployee)->get(route('admin.promotional-offers.create'))->assertOk();
        $this->actingAs($authorizedEmployee)->get(route('admin.promotional-offers.history'))->assertForbidden();

        $this->actingAs($owner)->get(route('admin.promotional-offers.index'))->assertOk();
        $this->actingAs($owner)->get(route('admin.promotional-offers.history'))->assertOk();
    }

    public function test_create_edit_activate_and_pause_all_three_offer_types_with_audit(): void
    {
        $owner = $this->makeOwner();
        $p1 = $this->makeProduct('150.00', '100.00');
        $p2 = $this->makeProduct('180.00', '120.00');
        $v1 = $p1->variants->firstOrFail();
        $v2 = $p2->variants->firstOrFail();

        // 1. Quantity fixed price
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'qualifying_scope' => 'products',
                'qualifying_product_ids' => [$p1->id],
                'required_quantity' => 10,
                'fixed_total_price' => '900.50',
                'max_total_uses' => 50,
                'max_uses_per_customer' => 2,
                'allow_with_coupons' => '1',
                'starts_at' => '2026-12-26T10:00',
                'ends_at' => '2026-12-31T22:00',
            ]))
            ->assertRedirect();

        $qtyOffer = PromotionalOffer::query()->where('offer_type', 'quantity_fixed_price')->firstOrFail();
        $this->assertSame(90050, $qtyOffer->ruleValue('fixed_total_price_agorot'));
        $this->assertSame(10, $qtyOffer->ruleValue('required_quantity'));
        $this->assertTrue($qtyOffer->allow_with_coupons);
        $this->assertSame(50, $qtyOffer->max_total_uses);
        $this->assertSame(2, $qtyOffer->max_uses_per_customer);
        // Asia/Hebron (+02:00 in December) -> UTC (08:00)
        $this->assertSame(
            Carbon::parse('2026-12-26 10:00', 'Asia/Hebron')->utc()->toIso8601String(),
            $qtyOffer->starts_at->toIso8601String()
        );
        $this->assertDatabaseHas('promotional_offer_audits', [
            'promotional_offer_id' => $qtyOffer->id,
            'action' => 'created',
        ]);

        // Activate then pause with version check
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.activate', $qtyOffer), ['version' => $qtyOffer->version])
            ->assertRedirect(route('admin.promotional-offers.show', $qtyOffer));
        $qtyOffer->refresh();
        $this->assertSame('active', $qtyOffer->status);
        $this->assertSame(2, $qtyOffer->version);

        // Stale version conflict
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.pause', $qtyOffer), ['version' => 1])
            ->assertConflict();

        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.pause', $qtyOffer), ['version' => $qtyOffer->version])
            ->assertRedirect(route('admin.promotional-offers.show', $qtyOffer));
        $qtyOffer->refresh();
        $this->assertSame('paused', $qtyOffer->status);
        $this->assertDatabaseHas('promotional_offer_audits', [
            'promotional_offer_id' => $qtyOffer->id,
            'action' => 'paused',
        ]);

        // 2. Buy X get Y gift
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'name_ar' => 'اشترِ 2 واحصل على هدية',
                'name_en' => 'Buy 2 Get 1 Gift',
                'name_he' => 'קנה 2 קבל 1 מתנה',
                'offer_type' => 'buy_x_get_y_gift',
                'qualifying_scope' => 'products',
                'qualifying_product_ids' => [$p1->id],
                'buy_quantity' => 2,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_variant_ids' => [$v2->id],
                'gift_selection_mode' => 'customer_choice',
                'gift_price_comparison_basis' => 'after_product_discount',
                'gift_selection_priority' => 'lowest_price',
                'gift_min_price' => '50.00',
                'gift_max_price' => '200.00',
                'gift_must_not_exceed_bought_price' => '1',
                'status' => 'active',
            ]))
            ->assertRedirect();

        $giftOffer = PromotionalOffer::query()->where('offer_type', 'buy_x_get_y_gift')->firstOrFail();
        $this->assertSame(2, $giftOffer->ruleValue('buy_quantity'));
        $this->assertSame(1, $giftOffer->ruleValue('gift_quantity'));
        $this->assertSame('customer_choice', $giftOffer->ruleValue('gift_selection_mode'));
        $this->assertSame('after_product_discount', $giftOffer->ruleValue('gift_price_comparison_basis'));
        $this->assertSame('lowest_price', $giftOffer->ruleValue('gift_selection_priority'));
        $this->assertSame(5000, $giftOffer->ruleValue('gift_min_price_agorot'));
        $this->assertSame(20000, $giftOffer->ruleValue('gift_max_price_agorot'));
        $this->assertTrue($giftOffer->ruleValue('gift_must_not_exceed_bought_price'));
        $this->assertTrue($giftOffer->matchesVariant($v1, 'qualifying'));
        $this->assertFalse($giftOffer->matchesVariant($v2, 'qualifying'));
        $this->assertTrue($giftOffer->matchesVariant($v2, 'gift'));
        $this->assertFalse($giftOffer->matchesVariant($v1, 'gift'));

        // Edit gift offer
        $this->actingAs($owner)
            ->patch(route('admin.promotional-offers.update', $giftOffer), $this->basePayload([
                'version' => $giftOffer->version,
                'name_ar' => 'اشترِ 3 واحصل على هدية',
                'name_en' => 'Buy 3 Get 1 Gift',
                'name_he' => 'קנה 3 קבל 1 מתנה',
                'offer_type' => 'buy_x_get_y_gift',
                'qualifying_scope' => 'products',
                'qualifying_product_ids' => [$p1->id],
                'buy_quantity' => 3,
                'gift_quantity' => 1,
                'gift_source' => 'same_as_qualifying',
                'gift_selection_mode' => 'automatic',
                'gift_price_comparison_basis' => 'original_price',
                'gift_selection_priority' => 'highest_price',
                'allow_limit_exception' => '1',
                'exception_max_quantity' => 3,
                'status' => 'active',
            ]))
            ->assertRedirect(route('admin.promotional-offers.show', $giftOffer));

        $giftOffer->refresh();
        $this->assertSame(3, $giftOffer->ruleValue('buy_quantity'));
        $this->assertSame('same_as_qualifying', $giftOffer->ruleValue('gift_source'));
        $this->assertSame('highest_price', $giftOffer->ruleValue('gift_selection_priority'));
        $this->assertTrue($giftOffer->matchesVariant($v1, 'gift'));
        $this->assertDatabaseHas('promotional_offer_audits', [
            'promotional_offer_id' => $giftOffer->id,
            'action' => 'updated',
        ]);

        // 3. Fixed price bundle (product + specific variant)
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'name_ar' => 'مجموعة العيد',
                'name_en' => 'Eid Bundle',
                'name_he' => 'חבילת חג',
                'offer_type' => 'fixed_price_bundle',
                'bundle_price' => '249.99',
                'bundle_items' => [
                    ['item_type' => 'product', 'target_id' => $p1->id, 'quantity' => 1],
                    ['item_type' => 'variant', 'target_id' => $v2->id, 'quantity' => 2],
                ],
                'status' => 'active',
            ]))
            ->assertRedirect();

        $bundleOffer = PromotionalOffer::query()->where('offer_type', 'fixed_price_bundle')->firstOrFail();
        $this->assertSame(24999, $bundleOffer->ruleValue('bundle_price_agorot'));
        $this->assertCount(2, $bundleOffer->bundleItems);
        $this->assertTrue($bundleOffer->matchesVariant($v1));
        $this->assertTrue($bundleOffer->matchesVariant($v2));

        // Server-side readable preview endpoint
        $this->actingAs($owner)
            ->postJson(route('admin.promotional-offers.preview'), $this->basePayload([
                'offer_type' => 'fixed_price_bundle',
                'bundle_price' => '249.99',
                'bundle_items' => [
                    ['item_type' => 'product', 'target_id' => $p1->id, 'quantity' => 1],
                    ['item_type' => 'variant', 'target_id' => $v2->id, 'quantity' => 1],
                ],
            ]))
            ->assertOk()
            ->assertJsonStructure(['summary' => ['headline', 'bullets']]);
    }

    public function test_retail_and_wholesale_separation_and_unapproved_merchant_exclusion(): void
    {
        $owner = $this->makeOwner();
        $approvedMerchant = $this->makeMerchant('approved', true);
        $pendingMerchant = $this->makeMerchant('pending', true);
        $inactiveMerchant = $this->makeMerchant('approved', false);

        $this->actingAs($owner)->post(route('admin.promotional-offers.store'), $this->basePayload([
            'audience' => 'retail',
            'status' => 'active',
            'fixed_total_price' => '950.00',
        ]))->assertRedirect();

        $this->actingAs($owner)->post(route('admin.promotional-offers.store'), $this->basePayload([
            'audience' => 'wholesale',
            'status' => 'active',
            'fixed_total_price' => '700.00',
        ]))->assertRedirect();

        $retailOffer = PromotionalOffer::query()->forAudience('retail')->firstOrFail();
        $wholesaleOffer = PromotionalOffer::query()->forAudience('wholesale')->firstOrFail();

        $this->assertTrue($retailOffer->isEligibleForUser(null));
        $this->assertFalse($wholesaleOffer->isEligibleForUser(null));

        $this->assertFalse($wholesaleOffer->isEligibleForUser($pendingMerchant));
        $this->assertTrue($retailOffer->isEligibleForUser($pendingMerchant));

        $this->assertFalse($wholesaleOffer->isEligibleForUser($inactiveMerchant));
        $this->assertTrue($retailOffer->isEligibleForUser($inactiveMerchant));

        $this->assertTrue($wholesaleOffer->isEligibleForUser($approvedMerchant));
        $this->assertFalse($retailOffer->isEligibleForUser($approvedMerchant));
    }

    public function test_dynamic_category_and_brand_targeting_includes_future_products(): void
    {
        $owner = $this->makeOwner();
        $category = Category::create([
            'internal_code' => 'CAT-ORI-1',
            'name_ar' => 'عطور شرقية',
            'name_en' => 'Oriental Perfumes',
            'name_he' => 'בשמים מזרחיים',
            'slug_ar' => 'oriental-ar',
            'slug_en' => 'oriental-en',
            'slug_he' => 'oriental-he',
            'is_active' => true,
        ]);
        $brand = Brand::create([
            'internal_code' => 'BRD-LUX-1',
            'name_ar' => 'علامة فاخرة',
            'name_en' => 'Luxury Brand',
            'name_he' => 'מותג יוקרה',
            'slug_ar' => 'lux-ar',
            'slug_en' => 'lux-en',
            'slug_he' => 'lux-he',
            'is_active' => true,
        ]);

        $this->actingAs($owner)->post(route('admin.promotional-offers.store'), $this->basePayload([
            'qualifying_scope' => 'categories',
            'qualifying_category_ids' => [$category->id],
            'status' => 'active',
        ]))->assertRedirect();

        $this->actingAs($owner)->post(route('admin.promotional-offers.store'), $this->basePayload([
            'qualifying_scope' => 'brands',
            'qualifying_brand_ids' => [$brand->id],
            'status' => 'active',
        ]))->assertRedirect();

        $catOffer = PromotionalOffer::query()->where('qualifying_scope', 'categories')->firstOrFail();
        $brandOffer = PromotionalOffer::query()->where('qualifying_scope', 'brands')->firstOrFail();

        // Create a brand new product AFTER the offers were saved
        $newProduct = $this->makeProduct('200.00', '140.00', [
            'brand_id' => $brand->id,
            'category_ids' => [$category->id],
        ]);
        $newVariant = $newProduct->variants->firstOrFail();

        $this->assertTrue($catOffer->matchesVariant($newVariant, 'qualifying'));
        $this->assertTrue($brandOffer->matchesVariant($newVariant, 'qualifying'));
    }

    public function test_validation_rejects_invalid_and_contradictory_rules(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct('150.00', '100.00');
        $variantNoWholesale = $product->variants->firstOrFail();
        $variantNoWholesale->update(['wholesale_price_agorot' => null]);

        // Missing Hebrew name & description
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'name_he' => '',
                'description_he' => '',
            ]))
            ->assertSessionHasErrors(['name_he', 'description_he']);

        // End date before start date
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'starts_at' => '2026-12-30T12:00',
                'ends_at' => '2026-12-29T12:00',
            ]))
            ->assertSessionHasErrors(['ends_at']);

        // Per-customer limit exceeds total limit
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'max_total_uses' => 5,
                'max_uses_per_customer' => 10,
            ]))
            ->assertSessionHasErrors(['max_uses_per_customer']);

        // Gift max price below min price
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'offer_type' => 'buy_x_get_y_gift',
                'buy_quantity' => 2,
                'gift_quantity' => 1,
                'gift_source' => 'same_as_qualifying',
                'gift_selection_mode' => 'automatic',
                'gift_price_comparison_basis' => 'original_price',
                'gift_selection_priority' => 'lowest_price',
                'gift_min_price' => '200.00',
                'gift_max_price' => '100.00',
            ]))
            ->assertSessionHasErrors(['gift_max_price']);

        // Specific gift targets without selecting any target
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'offer_type' => 'buy_x_get_y_gift',
                'buy_quantity' => 2,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'products',
                'gift_product_ids' => [],
                'gift_selection_mode' => 'customer_choice',
                'gift_price_comparison_basis' => 'original_price',
                'gift_selection_priority' => 'lowest_price',
            ]))
            ->assertSessionHasErrors(['gift_product_ids']);

        // Bundle with less than 2 total units
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'offer_type' => 'fixed_price_bundle',
                'bundle_price' => '100.00',
                'bundle_items' => [
                    ['item_type' => 'product', 'target_id' => $product->id, 'quantity' => 1],
                ],
            ]))
            ->assertSessionHasErrors(['bundle_items']);

        // Bundle with duplicate item
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'offer_type' => 'fixed_price_bundle',
                'bundle_price' => '180.00',
                'bundle_items' => [
                    ['item_type' => 'product', 'target_id' => $product->id, 'quantity' => 1],
                    ['item_type' => 'product', 'target_id' => $product->id, 'quantity' => 1],
                ],
            ]))
            ->assertSessionHasErrors(['bundle_items.1.target_id']);

        // Wholesale offer explicitly targeting a variant without wholesale price
        $this->actingAs($owner)
            ->post(route('admin.promotional-offers.store'), $this->basePayload([
                'audience' => 'wholesale',
                'qualifying_scope' => 'variants',
                'qualifying_variant_ids' => [$variantNoWholesale->id],
            ]))
            ->assertSessionHasErrors(['audience']);
    }

    public function test_promotional_offers_do_not_affect_historical_orders_or_existing_pricing_and_coupons(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct('200.00', '140.00');
        $variant = $product->variants->firstOrFail();
        $variant->update(['stock_quantity' => 10]);

        // Create an existing historical order snapshot
        $region = DeliveryRegion::create([
            'identifier' => 'west_bank_test',
            'name_ar' => 'الضفة الغربية',
            'name_en' => 'West Bank',
            'name_he' => 'הגדה המערבית',
            'delivery_fee_agorot' => 2000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'BW-TEST-0001',
            'public_reference' => 'PUB-TEST-0001',
            'customer_audience' => 'retail',
            'status' => 'new',
            'payment_status' => 'unpaid',
            'payment_method' => 'cash_on_delivery',
            'language' => 'ar',
            'source' => 'online',
            'customer_name' => 'Test Customer',
            'phone_normalized' => '+970599000111',
            'phone_display' => '+970599000111',
            'delivery_region_id' => $region->id,
            'delivery_region_snapshot' => ['identifier' => $region->identifier, 'name_ar' => 'الضفة الغربية', 'delivery_fee_agorot' => 2000],
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => '12A',
            'original_merchandise_agorot' => 40000,
            'offer_discount_agorot' => 0,
            'merchandise_coupon_discount_agorot' => 0,
            'delivery_fee_agorot' => 2000,
            'delivery_coupon_discount_agorot' => 0,
            'final_total_agorot' => 42000,
            'currency' => 'ILS',
            'accepted_quote_fingerprint' => hash('sha256', 'test-quote'),
            'submitted_at' => now(),
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'product_type' => $product->product_type,
            'product_name' => $product->name_ar,
            'variant_name' => $variant->label_ar,
            'quantity' => 2,
            'confirmed_quantity' => 0,
            'original_unit_price_agorot' => 20000,
            'promotional_unit_price_agorot' => 20000,
            'final_unit_price_agorot' => 20000,
            'line_subtotal_agorot' => 40000,
            'coupon_discount_agorot' => 0,
            'final_line_total_agorot' => 40000,
            'currency' => 'ILS',
        ]);

        // Create, activate, update, and pause an active promotional offer covering this product
        $this->actingAs($owner)->post(route('admin.promotional-offers.store'), $this->basePayload([
            'qualifying_scope' => 'products',
            'qualifying_product_ids' => [$product->id],
            'required_quantity' => 2,
            'fixed_total_price' => '250.00',
            'status' => 'active',
        ]))->assertRedirect();

        $promo = PromotionalOffer::query()->firstOrFail();

        // PricingService MUST NOT apply the new promotional offer in Stage 1
        $priced = app(PricingService::class)->priceVariant($variant, 'retail');
        $this->assertSame(20000, $priced['final_price_agorot']);
        $this->assertFalse($priced['has_discount']);

        // Existing unit-level OfferService still works cleanly
        $unitOffer = app(OfferService::class)->createOffer($owner, [
            'name_ar' => 'خصم وحدة',
            'name_en' => 'Unit Discount',
            'name_he' => 'הנחת יחידה',
            'scope_type' => 'products',
            'product_ids' => [$product->id],
            'retail_enabled' => true,
            'retail_method' => 'percentage',
            'retail_value' => 1000, // 10%
            'status' => 'active',
        ]);
        $pricedWithUnitOffer = app(PricingService::class)->priceVariant($variant->fresh(), 'retail');
        $this->assertSame(18000, $pricedWithUnitOffer['final_price_agorot']);
        $this->assertSame($unitOffer->id, $pricedWithUnitOffer['offer_id']);

        // Existing CouponService still works cleanly
        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'name' => 'Save 10%',
            'type' => 'merchandise',
            'audience' => 'retail',
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'scope_type' => 'all',
            'status' => 'active',
            'created_by' => $owner->id,
        ]);
        $quote = app(CouponService::class)->quote(
            [['variant_id' => $variant->id, 'quantity' => 2]],
            ['SAVE10'],
            null
        );
        $this->assertSame(25000, $quote['merchandise_subtotal_agorot']);
        $this->assertSame(0, $quote['merchandise_discount_agorot']);

        // Pause the promotional offer and confirm historical order is completely unchanged
        $this->actingAs($owner)->post(route('admin.promotional-offers.pause', $promo), [
            'version' => $promo->version,
        ])->assertRedirect();

        $order->refresh();
        $item->refresh();
        $this->assertSame(42000, $order->final_total_agorot);
        $this->assertSame(40000, $item->final_line_total_agorot);
        $this->assertSame(20000, $item->final_unit_price_agorot);
    }
}
