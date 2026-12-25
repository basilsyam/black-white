<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferBundleItem;
use App\Models\PromotionalOfferReservation;
use App\Models\PromotionalOfferTarget;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\FinancialService;
use App\Services\OfferService;
use App\Services\OrderManagementService;
use App\Services\OrderService;
use App\Services\OrderWorkflowService;
use App\Services\PricingService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class PromotionalOffersExecutionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::forceCreate([
            'name' => 'Owner',
            'username' => 'promo_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    public function test_retail_and_wholesale_offers_are_isolated_by_account_approval(): void
    {
        $product = $this->makeProduct('Incense A', '120.00', '80.00', 20, 'incense');
        $variant = $product->variants->first();

        $this->makeQuantityOffer('retail', 3, 30000);
        $this->makeQuantityOffer('wholesale', 3, 20000);

        $approvedWholesale = User::forceCreate([
            'name' => 'Approved Trader',
            'username' => 'trader_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'active' => true,
            'merchant_status' => 'approved',
        ]);

        $pendingWholesale = User::forceCreate([
            'name' => 'Pending Trader',
            'username' => 'pending_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'active' => true,
            'merchant_status' => 'pending',
        ]);

        $orders = app(OrderService::class);

        // Guest sees retail price (120 * 3 = 360.00) and retail offer (300.00 => 60.00 discount)
        $guestQuote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 3]], [], null, 'west_bank');
        $this->assertSame(30000, $guestQuote['merchandise_subtotal_agorot']);
        $this->assertSame(6000, $guestQuote['promotional_discount_agorot']);
        $this->assertSame(32000, $guestQuote['final_order_total_agorot']);

        // Pending wholesale is treated as retail, never wholesale
        $pendingQuote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 3]], [], $pendingWholesale, 'west_bank');
        $this->assertSame(30000, $pendingQuote['merchandise_subtotal_agorot']);
        $this->assertSame(6000, $pendingQuote['promotional_discount_agorot']);

        // Approved wholesale gets wholesale price (80 * 3 = 240.00) and wholesale offer (200.00 => 40.00 discount)
        $wholesaleQuote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 3]], [], $approvedWholesale, 'west_bank');
        $this->assertSame(20000, $wholesaleQuote['merchandise_subtotal_agorot']);
        $this->assertSame(4000, $wholesaleQuote['promotional_discount_agorot']);
        $this->assertSame(22000, $wholesaleQuote['final_order_total_agorot']);
    }

    public function test_mixed_cart_coupon_allowance_and_threshold_after_promotional_offers(): void
    {
        $offerProduct = $this->makeProduct('Offer Item', '100.00', null, 20);
        $regularProduct = $this->makeProduct('Regular Item', '80.00', null, 20);
        $vOffer = $offerProduct->variants->first();
        $vRegular = $regularProduct->variants->first();

        // 2 for 150.00 (50.00 promo discount), NOT allowed with coupons
        $this->makeQuantityOffer('retail', 2, 15000, [
            'qualifying_scope' => 'products',
            'product_ids' => [$offerProduct->id],
            'allow_with_coupons' => false,
        ]);

        // 10% merchandise coupon requiring 200.00 after offers
        Coupon::create([
            'code' => 'MIX10',
            'name' => 'Mix 10%',
            'type' => 'merchandise',
            'audience' => 'retail',
            'scope_type' => 'all',
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'minimum_merchandise_agorot' => 20000,
            'status' => 'active',
            'created_by' => $this->owner->id,
        ]);

        Coupon::create([
            'code' => 'DELIVFREE',
            'name' => 'Free Delivery',
            'type' => 'delivery',
            'audience' => 'retail',
            'scope_type' => 'all',
            'retail_method' => 'free',
            'status' => 'active',
            'created_by' => $this->owner->id,
        ]);

        $orders = app(OrderService::class);

        // Cart: 2 x Offer Item (150.00 after offer) + 1 x Regular Item (80.00) = 230.00 >= 200.00 threshold
        // Only Regular Item (80.00) is eligible for MIX10 => 8.00 coupon discount!
        $quote = $orders->quote([
            ['variant_id' => $vOffer->id, 'quantity' => 2],
            ['variant_id' => $vRegular->id, 'quantity' => 1],
        ], ['MIX10'], null, 'west_bank');

        $this->assertSame(5000, $quote['promotional_discount_agorot']);
        $this->assertSame(800, $quote['merchandise_discount_agorot']);
        $this->assertSame(24200, $quote['final_order_total_agorot']);

        // Delivery coupon still applies on mixed cart even when offer disallows merchandise coupon stacking
        $deliveryQuote = $orders->quote([
            ['variant_id' => $vOffer->id, 'quantity' => 2],
            ['variant_id' => $vRegular->id, 'quantity' => 1],
        ], ['DELIVFREE'], null, 'west_bank');

        $this->assertSame(5000, $deliveryQuote['promotional_discount_agorot']);
        $this->assertSame(2000, $deliveryQuote['delivery_discount_agorot']);
        $this->assertSame(23000, $deliveryQuote['final_order_total_agorot']);
    }

    public function test_fixed_bundle_and_buy_x_get_y_gift_modes_and_competition(): void
    {
        $p1 = $this->makeProduct('Bundle Perfume 1', '100.00', null, 20);
        $p2 = $this->makeProduct('Bundle Perfume 2', '120.00', null, 20);
        $giftLow = $this->makeProduct('Gift Low', '50.00', null, 10);
        $giftHigh = $this->makeProduct('Gift High', '90.00', null, 10);
        // Product-level discount on giftHigh: 90.00 -> 40.00 (lower than giftLow 50.00 after product discount)
        app(OfferService::class)->createOffer($this->owner, [
            'name_ar' => 'خصم',
            'name_en' => 'Promo Discount',
            'name_he' => 'הנחה',
            'collection_type' => 'offer',
            'scope_type' => 'products',
            'product_ids' => [$giftHigh->id],
            'retail_enabled' => true,
            'retail_method' => 'fixed_price',
            'retail_value' => 4000,
            'retail_active' => true,
        ]);

        $v1 = $p1->variants->first();
        $v2 = $p2->variants->first();
        $vGiftLow = $giftLow->variants->first();
        $vGiftHigh = $giftHigh->variants->first();

        // Bundle offer: p1 + p2 for 180.00 (40.00 off 220.00)
        $bundleOffer = PromotionalOffer::create([
            'name_ar' => 'باقة',
            'name_en' => 'Duo Bundle',
            'name_he' => 'חבילה',
            'description_ar' => 'وصف الباقة',
            'description_en' => 'Bundle description',
            'description_he' => 'תיאור חבילה',
            'audience' => 'retail',
            'offer_type' => 'fixed_price_bundle',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => ['bundle_price_agorot' => 18000],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferBundleItem::create([
            'promotional_offer_id' => $bundleOffer->id,
            'item_type' => 'product',
            'product_id' => $p1->id,
            'quantity' => 1,
            'sort_order' => 1,
        ]);
        PromotionalOfferBundleItem::create([
            'promotional_offer_id' => $bundleOffer->id,
            'item_type' => 'product',
            'product_id' => $p2->id,
            'quantity' => 1,
            'sort_order' => 2,
        ]);

        // Competing gift offer on p1: buy 1 p1 get 1 gift (automatic, after_product_discount, lowest_price -> picks giftHigh at 40.00!)
        $giftOffer = PromotionalOffer::create([
            'name_ar' => 'هدية',
            'name_en' => 'Free Gift Offer',
            'name_he' => 'מתנה',
            'description_ar' => 'وصف الهدية',
            'description_en' => 'Gift description',
            'description_he' => 'תיאור מתנה',
            'audience' => 'retail',
            'offer_type' => 'buy_x_get_y_gift',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => [
                'buy_quantity' => 1,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_selection_mode' => 'automatic',
                'gift_price_comparison_basis' => 'after_product_discount',
                'gift_selection_priority' => 'lowest_price',
            ],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $p1->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'gift',
            'target_type' => 'variant',
            'variant_id' => $vGiftLow->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'gift',
            'target_type' => 'variant',
            'variant_id' => $vGiftHigh->id,
        ]);

        $orders = app(OrderService::class);

        // With both p1 and p2 in cart, bundleOffer and giftOffer compete on p1 -> customer decision required!
        $conflictQuote = $orders->quote([
            ['variant_id' => $v1->id, 'quantity' => 1],
            ['variant_id' => $v2->id, 'quantity' => 1],
        ], [], null, 'west_bank');

        $this->assertTrue($conflictQuote['has_blocking_promotional_issues']);
        $this->assertNotEmpty($conflictQuote['competing_offer_groups']);

        // Customer selects the giftOffer explicitly
        $giftChosenQuote = $orders->quote(
            [['variant_id' => $v1->id, 'quantity' => 1], ['variant_id' => $v2->id, 'quantity' => 1]],
            [],
            null,
            'west_bank',
            null,
            null,
            ['selected_offer_ids' => [$giftOffer->id]]
        );
        $this->assertFalse($giftChosenQuote['has_blocking_promotional_issues']);
        $this->assertCount(1, $giftChosenQuote['gift_lines']);
        $this->assertSame($vGiftHigh->id, $giftChosenQuote['gift_lines'][0]['variant_id']);
        $this->assertSame(0, $giftChosenQuote['gift_lines'][0]['line_subtotal_agorot']);

        // Customer selects the bundleOffer instead
        $bundleChosenQuote = $orders->quote(
            [['variant_id' => $v1->id, 'quantity' => 1], ['variant_id' => $v2->id, 'quantity' => 1]],
            [],
            null,
            'west_bank',
            null,
            null,
            ['selected_offer_ids' => [$bundleOffer->id]]
        );
        $this->assertFalse($bundleChosenQuote['has_blocking_promotional_issues']);
        $this->assertEmpty($bundleChosenQuote['gift_lines']);
        $this->assertSame(4000, $bundleChosenQuote['promotional_discount_agorot']);
        $this->assertSame(20000, $bundleChosenQuote['final_order_total_agorot']);
    }

    public function test_gift_out_of_stock_blocks_offer_and_offer_change_triggers_409(): void
    {
        $p1 = $this->makeProduct('Perfume', '100.00', null, 10);
        $gift = $this->makeProduct('Gift', '40.00', null, 0); // OOS gift
        $v1 = $p1->variants->first();
        $vGift = $gift->variants->first();

        $giftOffer = PromotionalOffer::create([
            'name_ar' => 'هدية',
            'name_en' => 'Gift',
            'name_he' => 'מתנה',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'buy_x_get_y_gift',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => [
                'buy_quantity' => 1,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_selection_mode' => 'automatic',
            ],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $p1->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'gift',
            'target_type' => 'variant',
            'variant_id' => $vGift->id,
        ]);

        $orders = app(OrderService::class);
        $quote = $orders->quote([['variant_id' => $v1->id, 'quantity' => 1]], [], null, 'west_bank');
        $this->assertTrue($quote['has_blocking_promotional_issues']);

        // When gift comes back in stock, quote succeeds
        $vGift->update(['stock_quantity' => 5]);
        $validQuote = $orders->quote([['variant_id' => $v1->id, 'quantity' => 1]], [], null, 'west_bank');
        $this->assertFalse($validQuote['has_blocking_promotional_issues']);

        // Now pause the offer before submission using stale fingerprint -> 409 Conflict
        $giftOffer->update(['status' => 'paused']);
        $this->postJson('/checkout', [
            'full_name' => 'Test Buyer',
            'country_calling_code' => '+970',
            'phone' => '599000111',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '12',
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'idempotency_key' => 'offer-changed-key',
            'quote_fingerprint' => $validQuote['fingerprint'],
            'cart' => json_encode([['variant_id' => $v1->id, 'quantity' => 1]]),
            'codes' => [],
        ])->assertConflict();
    }

    public function test_usage_limits_reservation_consumption_reversal_and_snapshot_preservation(): void
    {
        $product = $this->makeProduct('Perfume', '100.00', null, 30);
        $variant = $product->variants->first();

        $offer = $this->makeQuantityOffer('retail', 2, 16000, [
            'max_total_uses' => 2,
            'max_uses_per_customer' => 1,
        ]);

        $orders = app(OrderService::class);
        $workflow = app(OrderWorkflowService::class);
        $financials = app(FinancialService::class);

        $q1 = $orders->quote([['variant_id' => $variant->id, 'quantity' => 2]], [], null, 'west_bank');
        $order1 = $orders->create([
            'source' => 'website',
            'language' => 'en',
            'full_name' => 'Buyer One',
            'country_calling_code' => '+970',
            'phone' => '599111222',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'idempotency_key' => 'key-buyer-1',
            'quote_fingerprint' => $q1['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
            'codes' => [],
        ], null, 'guest:1', 'en');

        $this->assertSame(4000, $order1->promotional_offer_discount_agorot);
        $this->assertSame(18000, $order1->final_total_agorot);
        $this->assertDatabaseHas('promotional_offer_reservations', [
            'promotional_offer_id' => $offer->id,
            'order_id' => $order1->id,
            'state' => 'reserved',
            'uses_count' => 1,
        ]);

        // Same phone cannot reuse offer (max_uses_per_customer = 1)
        $normalizedPhone = PhoneNumber::normalizeWithCallingCode('+970', '599111222');
        $qSamePhone = $orders->quote([['variant_id' => $variant->id, 'quantity' => 2]], [], null, 'west_bank', $normalizedPhone);
        $this->assertSame(0, $qSamePhone['promotional_discount_agorot']);

        // Confirm, pay in full, and deliver -> reservation becomes consumed!
        $workflow->confirm($this->owner, $order1->fresh(), $order1->version);
        OrderPayment::create([
            'order_id' => $order1->id,
            'recorded_by' => $this->owner->id,
            'type' => 'payment',
            'method' => 'cash',
            'amount_agorot' => 18000,
            'payment_reference' => 'CASH-1',
            'paid_at' => now(),
        ]);
        $financials->syncOrderFinancials($order1->fresh(), $this->owner);
        $order1->refresh();
        $workflow->transitionStatus($this->owner, $order1, 'delivered', $order1->version);

        $this->assertDatabaseHas('promotional_offer_reservations', [
            'promotional_offer_id' => $offer->id,
            'order_id' => $order1->id,
            'state' => 'consumed',
        ]);

        // Correct status back from delivered to confirmed -> returns reservation to reserved (not consumed!)
        $order1->refresh();
        $workflow->transitionStatus($this->owner, $order1, 'confirmed', $order1->version);
        $this->assertDatabaseHas('promotional_offer_reservations', [
            'promotional_offer_id' => $offer->id,
            'order_id' => $order1->id,
            'state' => 'reserved',
        ]);

        // Pause and edit offer price after order creation -> historical order1 remains unchanged
        $offer->update([
            'status' => 'paused',
            'rule_config' => ['required_quantity' => 2, 'fixed_total_price_agorot' => 19000],
        ]);
        $order1->refresh();
        $this->assertSame(4000, $order1->promotional_offer_discount_agorot);
        $this->assertSame(18000, $order1->final_total_agorot);
        $this->assertNotEmpty($order1->promotional_offers_snapshot);
    }

    public function test_idempotency_replay_and_conflict_on_different_payload(): void
    {
        $product = $this->makeProduct('Perfume', '100.00', null, 10);
        $variant = $product->variants->first();
        $this->makeQuantityOffer('retail', 2, 16000);

        $orders = app(OrderService::class);
        $quote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 2]], [], null, 'west_bank');

        $payload = [
            'source' => 'website',
            'language' => 'en',
            'full_name' => 'Buyer Replay',
            'country_calling_code' => '+970',
            'phone' => '599333444',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '5',
            'idempotency_key' => 'same-key-replay',
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
            'codes' => [],
        ];

        $first = $orders->create($payload, null, 'guest:2', 'en');
        $second = $orders->create($payload, null, 'guest:2', 'en');
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, PromotionalOfferReservation::where('order_id', $first->id)->count());

        $this->expectException(ConflictHttpException::class);
        $orders->create([...$payload, 'full_name' => 'Modified Name'], null, 'guest:2', 'en');
    }

    public function test_line_reduction_and_cancellation_restore_gift_stock_and_release_offer_without_double_restore(): void
    {
        $p1 = $this->makeProduct('Perfume', '100.00', null, 10);
        $gift = $this->makeProduct('Gift Mini', '30.00', null, 5);
        $v1 = $p1->variants->first();
        $vGift = $gift->variants->first();

        $giftOffer = PromotionalOffer::create([
            'name_ar' => 'هدية',
            'name_en' => 'Buy 2 Get 1 Gift',
            'name_he' => 'מתנה',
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
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $p1->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'gift',
            'target_type' => 'variant',
            'variant_id' => $vGift->id,
        ]);

        $orders = app(OrderService::class);
        $workflow = app(OrderWorkflowService::class);
        $management = app(OrderManagementService::class);

        $quote = $orders->quote([['variant_id' => $v1->id, 'quantity' => 2]], [], null, 'west_bank');
        $order = $orders->create([
            'source' => 'website',
            'language' => 'en',
            'full_name' => 'Buyer Gift',
            'country_calling_code' => '+970',
            'phone' => '599555666',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '9',
            'idempotency_key' => 'gift-edit-cancel-key',
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $v1->id, 'quantity' => 2]],
            'codes' => [],
        ], null, 'guest:3', 'en');

        $workflow->confirm($this->owner, $order->fresh(), $order->version);
        $this->assertSame(8, $v1->fresh()->stock_quantity);
        $this->assertSame(4, $vGift->fresh()->stock_quantity);

        // Reduce purchased quantity from 2 to 1 -> offer no longer qualifies -> gift removed & gift stock restored!
        $updated = $management->updateLines(
            $this->owner,
            $order->fresh(),
            [['variant_id' => $v1->id, 'quantity' => 1]],
            $order->fresh()->version,
        );
        $this->assertSame(9, $v1->fresh()->stock_quantity);
        $this->assertSame(5, $vGift->fresh()->stock_quantity);
        $this->assertDatabaseHas('promotional_offer_reservations', [
            'promotional_offer_id' => $giftOffer->id,
            'order_id' => $updated->id,
            'state' => 'released',
        ]);

        // Cancel order & attempt cancel again -> stock restored once only (10 & 5)
        $workflow->cancel($this->owner, $updated->fresh(), 'Customer canceled', $updated->fresh()->version);
        $this->assertSame(10, $v1->fresh()->stock_quantity);
        $this->assertSame(5, $vGift->fresh()->stock_quantity);

        $this->expectException(ValidationException::class);
        $workflow->cancel($this->owner, $updated->fresh(), 'Duplicate cancel', $updated->fresh()->version);
    }

    public function test_retail_two_per_size_cap_exempts_free_gift_units(): void
    {
        $perfume = $this->makeProduct('Signature Perfume', '100.00', null, 20);
        $variant = $perfume->variants->first();

        $giftOffer = PromotionalOffer::create([
            'name_ar' => 'هدية العطر',
            'name_en' => 'Buy 2 Get 1 Same Perfume',
            'name_he' => 'מתנה',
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
                'gift_source' => 'same_as_qualifying',
                'gift_selection_mode' => 'automatic',
            ],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $perfume->id,
        ]);

        $orders = app(OrderService::class);
        $quote = $orders->quote([['variant_id' => $variant->id, 'quantity' => 2]], [], null, 'west_bank');

        // 2 purchased + 1 free gift of same variant = 3 total units, allowed!
        $order = $orders->create([
            'source' => 'website',
            'language' => 'en',
            'full_name' => 'Cap Buyer',
            'country_calling_code' => '+970',
            'phone' => '599777888',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '3',
            'idempotency_key' => 'gift-cap-exempt',
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
            'codes' => [],
        ], null, 'guest:4', 'en');
        $this->assertSame(1, $order->items()->where('line_type', 'gift')->sum('quantity'));

        // Buying 3 units directly still violates retail 2-per-size cap
        $this->expectException(ValidationException::class);
        $orders->quote([['variant_id' => $variant->id, 'quantity' => 3]], [], null, 'west_bank');
    }

    public function test_existing_unit_offers_and_pricing_service_remain_intact(): void
    {
        $product = $this->makeProduct('Unit Offer Perfume', '150.00', '100.00', 10);
        $variant = $product->variants->first();

        app(OfferService::class)->createOffer($this->owner, [
            'name_ar' => 'خصم',
            'name_en' => '20 Off',
            'name_he' => 'הנחה',
            'collection_type' => 'offer',
            'scope_type' => 'products',
            'product_ids' => [$product->id],
            'retail_enabled' => true,
            'retail_method' => 'fixed_price',
            'retail_value' => 13000,
            'retail_active' => true,
        ]);

        $priced = app(PricingService::class)->priceVariant($variant, 'retail');
        $this->assertSame(15000, $priced['original_price_agorot']);
        $this->assertSame(13000, $priced['final_price_agorot']);
    }

    private function makeProduct(string $name, string $retailPrice, ?string $wholesalePrice, int $stock, string $productType = 'perfume'): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "PO-{$suffix}",
            'product_type' => $productType,
            'name_ar' => $name,
            'name_en' => $name,
            'name_he' => $name,
            'slug_ar' => "po-ar-{$suffix}",
            'slug_en' => "po-en-{$suffix}",
            'slug_he' => "po-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "PO-SKU-{$suffix}",
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => $retailPrice,
                'wholesale_price' => $wholesalePrice ?? '70.00',
                'is_active' => true,
            ]],
        ]);
        $product->variants->first()->update(['stock_quantity' => $stock]);

        return $product->refresh()->load('variants');
    }

    private function makeQuantityOffer(string $audience, int $qty, int $fixedTotalAgorot, array $overrides = []): PromotionalOffer
    {
        $offer = PromotionalOffer::create([
            'name_ar' => 'عرض كمية',
            'name_en' => 'Quantity Offer',
            'name_he' => 'מבצע כמות',
            'description_ar' => 'وصف العرض',
            'description_en' => 'Offer description',
            'description_he' => 'תיאור מבצע',
            'audience' => $audience,
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => $overrides['qualifying_scope'] ?? 'all',
            'status' => 'active',
            'rule_config' => [
                'required_quantity' => $qty,
                'fixed_total_price_agorot' => $fixedTotalAgorot,
            ],
            'max_total_uses' => $overrides['max_total_uses'] ?? null,
            'max_uses_per_customer' => $overrides['max_uses_per_customer'] ?? null,
            'allow_with_coupons' => $overrides['allow_with_coupons'] ?? true,
            'created_by' => $this->owner->id,
        ]);

        foreach ($overrides['product_ids'] ?? [] as $productId) {
            PromotionalOfferTarget::create([
                'promotional_offer_id' => $offer->id,
                'role' => 'qualifying',
                'target_type' => 'product',
                'product_id' => $productId,
            ]);
        }

        return $offer;
    }
}
