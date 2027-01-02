<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\DeliveryRegion;
use App\Models\Product;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferMerchant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\OrderWorkflowService;
use App\Services\ReportingService;
use App\Services\TelegramOrderNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClientUpdate01OffersTest extends TestCase
{
    use RefreshDatabase;

    private function makeRegion(): DeliveryRegion
    {
        return DeliveryRegion::firstOrCreate(
            ['identifier' => 'west_bank'],
            [
                'name_ar' => 'الضفة',
                'name_en' => 'West Bank',
                'name_he' => 'גדה',
                'delivery_fee_agorot' => 2000,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
    }

    private function makePerfume(string $code, array $sizes = [50 => [10000, 7000, 50], 100 => [15000, 10000, 50]]): array
    {
        $product = Product::create([
            'internal_code' => $code,
            'product_type' => 'perfume',
            'name_ar' => 'عطر '.$code,
            'name_en' => 'Perfume '.$code,
            'name_he' => 'בושם '.$code,
            'slug_ar' => strtolower($code).'-ar',
            'slug_en' => strtolower($code).'-en',
            'slug_he' => strtolower($code).'-he',
            'publication_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $variants = [];
        foreach ($sizes as $ml => [$retail, $wholesale, $stock]) {
            $variants[$ml] = $product->variants()->create([
                'sku' => $code.'-'.$ml,
                'label_ar' => $ml.' مل',
                'label_en' => $ml.' ml',
                'label_he' => $ml.' מ"ל',
                'retail_price_agorot' => $retail,
                'wholesale_price_agorot' => $wholesale,
                'stock_quantity' => $stock,
                'is_active' => true,
            ]);
        }

        return [$product, $variants];
    }

    private function makeMerchant(string $suffix, string $status = 'approved', bool $active = true): User
    {
        return User::forceCreate([
            'name' => 'Merchant '.$suffix,
            'username' => 'merchant_'.$suffix,
            'email' => "merchant_{$suffix}@example.com",
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => $status,
            'active' => $active,
        ]);
    }

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner User',
            'username' => 'owner_user',
            'email' => 'owner@example.com',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    public function test_wholesale_per_variant_quantity_gift_offer_and_multiples(): void
    {
        $region = $this->makeRegion();
        [, $vA] = $this->makePerfume('A');
        [, $vB] = $this->makePerfume('B');
        $merchant = $this->makeMerchant('one');
        $orders = app(OrderService::class);

        $offer = PromotionalOffer::create([
            'name_ar' => 'جملة 6+1',
            'name_en' => 'Wholesale 6+1',
            'name_he' => 'סיטונאות 6+1',
            'description_ar' => 'اشتر 6 من نفس الحجم واحصل على 1 هدية',
            'description_en' => 'Buy 6 of same size get 1 free',
            'description_he' => 'קנה 6 מאותו גודל קבל 1 מתנה',
            'audience' => 'wholesale',
            'targeting_mode' => 'audience',
            'offer_type' => 'buy_x_get_y_gift',
            'qualifying_scope' => 'all',
            'status' => 'active',
            'rule_config' => [
                'buy_quantity' => 6,
                'gift_quantity' => 1,
                'qualifying_grouping' => 'per_variant',
                'can_repeat' => true,
                'gift_source' => 'same_as_qualifying',
                'gift_selection_mode' => 'automatic',
            ],
        ]);

        // 3 of A-50ml + 3 of A-100ml = 0 gifts
        $mixedSizes = $orders->quote([
            ['variant_id' => $vA[50]->id, 'quantity' => 3],
            ['variant_id' => $vA[100]->id, 'quantity' => 3],
        ], [], $merchant, $region->identifier);
        $this->assertEmpty($mixedSizes['gift_lines']);

        // 3 of A-100ml + 3 of B-100ml = 0 gifts
        $mixedProducts = $orders->quote([
            ['variant_id' => $vA[100]->id, 'quantity' => 3],
            ['variant_id' => $vB[100]->id, 'quantity' => 3],
        ], [], $merchant, $region->identifier);
        $this->assertEmpty($mixedProducts['gift_lines']);

        // 6 of A-100ml = 1 gift of A-100ml
        $six = $orders->quote([
            ['variant_id' => $vA[100]->id, 'quantity' => 6],
        ], [], $merchant, $region->identifier);
        $this->assertCount(1, $six['gift_lines']);
        $this->assertSame($vA[100]->id, $six['gift_lines'][0]['variant_id']);
        $this->assertSame(1, $six['gift_lines'][0]['quantity']);
        $this->assertSame(0, $six['gift_lines'][0]['line_subtotal_agorot']);

        // 12 of A-100ml = 2 gifts of A-100ml
        $twelve = $orders->quote([
            ['variant_id' => $vA[100]->id, 'quantity' => 12],
        ], [], $merchant, $region->identifier);
        $this->assertCount(1, $twelve['gift_lines']);
        $this->assertSame(2, $twelve['gift_lines'][0]['quantity']);

        // Retail customer cannot get wholesale offer
        $retailTwo = $orders->quote([
            ['variant_id' => $vA[100]->id, 'quantity' => 2],
        ], [], null, $region->identifier);
        $this->assertEmpty($retailTwo['gift_lines']);
        $this->assertEmpty($retailTwo['promotional_offers']);
    }

    public function test_spend_threshold_gift_for_both_audiences_and_post_coupon_calculation(): void
    {
        $region = $this->makeRegion();
        [$pA, $vA] = $this->makePerfume('SPEND', [100 => [52000, 52000, 20]]);
        [$pGift, $vGift] = $this->makePerfume('GIFT', [50 => [7000, 4500, 10], 100 => [12000, 8500, 10]]);
        $merchant = $this->makeMerchant('spend');
        $orders = app(OrderService::class);

        $owner = $this->makeOwner();
        $coupon = Coupon::create([
            'code' => 'SAVE50',
            'name' => 'Save 50',
            'type' => 'merchandise',
            'audience' => 'retail',
            'scope_type' => 'all',
            'retail_method' => 'fixed_order',
            'retail_value' => 5000,
            'status' => 'active',
            'created_by' => $owner->id,
        ]);

        $offer = PromotionalOffer::create([
            'name_ar' => 'اشتر بـ 500 واحصل على هدية',
            'name_en' => 'Spend 500 get gift',
            'name_he' => 'קנה ב-500 קבל מתנה',
            'description_ar' => 'هدية مجانية',
            'description_en' => 'Free gift',
            'description_he' => 'מתנה חינם',
            'audience' => 'both',
            'targeting_mode' => 'audience',
            'offer_type' => 'spend_threshold_gift',
            'status' => 'active',
            'allow_with_coupons' => true,
            'allow_with_other_offers' => true,
            'rule_config' => [
                'spend_threshold_agorot' => 50000,
                'gift_quantity' => 1,
                'can_repeat' => false,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'products',
                'gift_selection_mode' => 'customer_choice',
                'gift_price_comparison_basis' => 'original_price',
                'gift_selection_priority' => 'lowest_price',
                'retail_gift_max_price_agorot' => 8000,
                'wholesale_gift_max_price_agorot' => 5000,
            ],
        ]);
        $offer->targets()->create([
            'role' => 'gift',
            'target_type' => 'product',
            'product_id' => $pGift->id,
        ]);

        // 520 - 50 coupon = 470 < 500 => NOT qualified
        $afterCoupon = $orders->quote(
            [['variant_id' => $vA[100]->id, 'quantity' => 1]],
            ['SAVE50'],
            null,
            $region->identifier
        );
        $this->assertEmpty($afterCoupon['gift_lines']);
        $this->assertNotEmpty($afterCoupon['spend_threshold_progress']);
        $this->assertFalse($afterCoupon['spend_threshold_progress'][0]['qualified']);
        $this->assertSame(3000, $afterCoupon['spend_threshold_progress'][0]['remaining_agorot']);

        // Without coupon: 520 >= 500 => qualified, requires choice, retail ceiling 80 excludes 120 ILS gift
        $noChoice = $orders->quote(
            [['variant_id' => $vA[100]->id, 'quantity' => 1]],
            [],
            null,
            $region->identifier
        );
        $this->assertTrue($noChoice['has_blocking_promotional_issues']);
        $this->assertCount(1, $noChoice['gift_prompts'][0]['options']);
        $this->assertSame($vGift[50]->id, $noChoice['gift_prompts'][0]['options'][0]['variant_id']);

        // Selecting out-of-ceiling gift (120 ILS > 80 ILS) is rejected
        $badChoice = $orders->quote(
            [['variant_id' => $vA[100]->id, 'quantity' => 1]],
            [],
            null,
            $region->identifier,
            null,
            null,
            ['gift_selections' => [['offer_id' => $offer->id, 'variant_id' => $vGift[100]->id, 'quantity' => 1]]]
        );
        $this->assertTrue($badChoice['has_blocking_promotional_issues']);

        // Selecting valid gift (70 ILS <= 80 ILS) succeeds
        $validRetail = $orders->quote(
            [['variant_id' => $vA[100]->id, 'quantity' => 1]],
            [],
            null,
            $region->identifier,
            null,
            null,
            ['gift_selections' => [['offer_id' => $offer->id, 'variant_id' => $vGift[50]->id, 'quantity' => 1]]]
        );
        $this->assertFalse($validRetail['has_blocking_promotional_issues']);
        $this->assertCount(1, $validRetail['gift_lines']);
        $this->assertSame(7000, $validRetail['gift_lines'][0]['original_unit_price_agorot']);

        // Wholesale merchant sees wholesale ceiling (50 ILS): 45 ILS gift eligible, 85 ILS excluded
        $validWholesale = $orders->quote(
            [['variant_id' => $vA[100]->id, 'quantity' => 1]],
            [],
            $merchant,
            $region->identifier,
            null,
            null,
            ['gift_selections' => [['offer_id' => $offer->id, 'variant_id' => $vGift[50]->id, 'quantity' => 1]]]
        );
        $this->assertFalse($validWholesale['has_blocking_promotional_issues']);
        $this->assertSame(4500, $validWholesale['gift_lines'][0]['original_unit_price_agorot']);
    }

    public function test_private_merchant_offers_isolation_and_404_protection(): void
    {
        $region = $this->makeRegion();
        [$pA, $vA] = $this->makePerfume('PRIV', [100 => [15000, 10000, 20]]);
        $mAllowed = $this->makeMerchant('allowed');
        $mOther = $this->makeMerchant('other');
        $mPending = $this->makeMerchant('pending', 'pending');
        $owner = $this->makeOwner();

        $privateOffer = PromotionalOffer::create([
            'name_ar' => 'عرض خاص',
            'name_en' => 'VIP Merchant Offer',
            'name_he' => 'מבצע פרטי',
            'description_ar' => 'للتاجر المحدد فقط',
            'description_en' => 'Specific merchant only',
            'description_he' => 'לסוחר נבחר בלבד',
            'audience' => 'wholesale',
            'targeting_mode' => 'specific_merchants',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => [
                'required_quantity' => 2,
                'fixed_total_price_agorot' => 15000,
                'can_repeat' => true,
            ],
        ]);
        $privateOffer->targets()->create(['role' => 'qualifying', 'target_type' => 'product', 'product_id' => $pA->id]);
        PromotionalOfferMerchant::create(['promotional_offer_id' => $privateOffer->id, 'user_id' => $mAllowed->id]);

        // Allowed merchant sees it and gets discount
        $this->actingAs($mAllowed)->get('/promotional-offers/'.$privateOffer->id)->assertOk();
        $quoteAllowed = app(OrderService::class)->quote([['variant_id' => $vA[100]->id, 'quantity' => 2]], [], $mAllowed, $region->identifier);
        $this->assertSame(5000, $quoteAllowed['promotional_discount_agorot']);

        // Other approved merchant, pending merchant, and guest get 404 and NO discount
        $this->actingAs($mOther)->get('/promotional-offers/'.$privateOffer->id)->assertNotFound();
        $this->actingAs($mPending)->get('/promotional-offers/'.$privateOffer->id)->assertNotFound();
        auth()->logout();
        $this->get('/promotional-offers/'.$privateOffer->id)->assertNotFound();

        $quoteOther = app(OrderService::class)->quote([['variant_id' => $vA[100]->id, 'quantity' => 2]], [], $mOther, $region->identifier);
        $this->assertSame(0, $quoteOther['promotional_discount_agorot']);

        // Empty targeted list never becomes public
        PromotionalOfferMerchant::query()->where('promotional_offer_id', $privateOffer->id)->delete();
        $this->actingAs($mAllowed)->get('/promotional-offers/'.$privateOffer->id)->assertNotFound();

        // Admin merchant search endpoint
        $this->actingAs($owner)->getJson('/admin/promotional-offers/targets?kind=merchants&q=allowed')
            ->assertOk()
            ->assertJsonCount(1, 'items');
    }

    public function test_smart_retail_limit_exception_and_cart_buildup_and_reporting(): void
    {
        $region = $this->makeRegion();
        [$pA, $vA] = $this->makePerfume('LIM', [100 => [10000, 7000, 20]]);
        $orders = app(OrderService::class);
        $owner = $this->makeOwner();

        // Without exception, 3 units throws ValidationException
        try {
            $orders->quote([['variant_id' => $vA[100]->id, 'quantity' => 3]], [], null, $region->identifier);
            $this->fail('Expected retail limit ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }

        // Create active retail offer: buy 3 for 250 with exception max 3
        $offer = PromotionalOffer::create([
            'name_ar' => '3 عطور بـ 250',
            'name_en' => '3 Perfumes for 250',
            'name_he' => '3 בשמים ב-250',
            'description_ar' => 'عرض 3 قطع',
            'description_en' => '3 units offer',
            'description_he' => 'מבצע 3 יחידות',
            'audience' => 'retail',
            'targeting_mode' => 'audience',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'allow_limit_exception' => true,
            'exception_max_quantity' => 3,
            'rule_config' => [
                'required_quantity' => 3,
                'fixed_total_price_agorot' => 25000,
                'can_repeat' => false,
            ],
        ]);
        $offer->targets()->create(['role' => 'qualifying', 'target_type' => 'product', 'product_id' => $pA->id]);

        // 3 units now allowed, 4 units exceeds exception cap!
        $quote3 = $orders->quote([['variant_id' => $vA[100]->id, 'quantity' => 3]], [], null, $region->identifier);
        $this->assertSame(5000, $quote3['promotional_discount_agorot']);

        $this->postJson('/cart/quote', [
            'lines' => [['variant_id' => $vA[100]->id, 'quantity' => 4]],
            'delivery_region_id' => $region->identifier,
        ])->assertUnprocessable();

        // Pausing offer restores base limit (2) and blocks 3 units at checkout
        $offer->update(['status' => 'paused']);
        $this->postJson('/cart/quote', [
            'lines' => [['variant_id' => $vA[100]->id, 'quantity' => 3]],
            'delivery_region_id' => $region->identifier,
        ])->assertUnprocessable();

        // Reporting separates gifts from paid sales
        $offer->update(['status' => 'active']);
        $giftOffer = PromotionalOffer::create([
            'name_ar' => 'هدية',
            'name_en' => 'Gift',
            'name_he' => 'מתנה',
            'description_ar' => 'هدية',
            'description_en' => 'Gift',
            'description_he' => 'מתנה',
            'audience' => 'retail',
            'targeting_mode' => 'audience',
            'offer_type' => 'spend_threshold_gift',
            'status' => 'active',
            'allow_with_other_offers' => true,
            'rule_config' => [
                'spend_threshold_agorot' => 20000,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_selection_mode' => 'automatic',
            ],
        ]);
        $giftOffer->targets()->create(['role' => 'gift', 'target_type' => 'variant', 'variant_id' => $vA[100]->id]);

        $finalQuote = $orders->quote([['variant_id' => $vA[100]->id, 'quantity' => 3]], [], null, $region->identifier);
        $policyVersions = collect(config('policy.versions', []))
            ->mapWithKeys(fn ($v, $k) => [$k.'_version' => $v])
            ->all();
        $order = $orders->create(array_merge([
            'full_name' => 'Retail Tester',
            'country_calling_code' => '+970',
            'phone' => '0599123456',
            'delivery_region_id' => $region->identifier,
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'policy_acknowledged' => true,
            'idempotency_key' => 'cu01-report-test',
            'quote_fingerprint' => $finalQuote['fingerprint'],
            'lines' => [['variant_id' => $vA[100]->id, 'quantity' => 3]],
            'codes' => [],
        ], $policyVersions), null, 'guest:cu01-report', 'ar');

        $workflow = app(OrderWorkflowService::class);
        $confirmed = $workflow->confirm($owner, $order, $order->version);
        $prep = $workflow->transitionStatus($owner, $confirmed, 'preparing', $confirmed->version);
        $shipped = $workflow->transitionStatus($owner, $prep, 'out_for_delivery', $prep->version);
        $delivered = $workflow->transitionStatus($owner, $shipped, 'delivered', $shipped->version);
        $delivered->update(['payment_status' => 'paid']);

        $sales = app(ReportingService::class)->productSales()->firstWhere('variant_id', $vA[100]->id);
        $this->assertSame(3, (int) $sales->qty_completed_sales);
        $this->assertSame(1, (int) $sales->qty_gifted);
        $this->assertSame(10000, (int) $sales->gift_reference_value_agorot);

        // Invoice & Telegram include 0.00 gift
        $invoice = $order->fresh(['invoice'])->invoice->snapshot;
        $this->assertCount(2, $invoice['items']);
        $giftInvoiceItem = collect($invoice['items'])->firstWhere('is_gift', true);
        $this->assertNotNull($giftInvoiceItem);
        $this->assertSame(0, $giftInvoiceItem['final_line_total_agorot']);
        $tg = app(TelegramOrderNotificationService::class)->formatArabicMessage($order->fresh(['items', 'deliveryRegion', 'invoice', 'promotionalOfferReservations.promotionalOffer']));
        $this->assertStringContainsString('0.00 ₪', $tg);
    }
}
