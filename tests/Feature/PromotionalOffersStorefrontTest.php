<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\DeliveryRegion;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\PromotionalOffer;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\PricingService;
use App\Services\PromotionalOfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionalOffersStorefrontTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_pos_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeCustomer(): User
    {
        return User::forceCreate([
            'name' => 'Retail Customer',
            'username' => 'cust_pos_'.uniqid(),
            'phone' => '+970599100200',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);
    }

    private function makeMerchant(string $status = 'approved', bool $active = true): User
    {
        return User::forceCreate([
            'name' => 'Wholesale Merchant',
            'username' => 'merch_pos_'.uniqid(),
            'phone' => '+970599300400',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => $status,
            'active' => $active,
        ]);
    }

    private function makeProduct(string $retail = '200.00', string $wholesale = '135.00', array $overrides = []): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct(array_merge([
            'internal_code' => "POS-{$suffix}",
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => "عطر نوار {$suffix}",
            'name_en' => "Noir Perfume {$suffix}",
            'name_he' => "בושם נואר {$suffix}",
            'slug_ar' => "pos-ar-{$suffix}",
            'slug_en' => "pos-en-{$suffix}",
            'slug_he' => "pos-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "POS-SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => $retail,
                    'wholesale_price' => $wholesale,
                    'is_active' => true,
                ],
            ],
        ], $overrides));

        return $product->load(['brand', 'categories', 'variants']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOffer(User $actor, array $overrides = []): PromotionalOffer
    {
        return app(PromotionalOfferService::class)->create($actor, array_merge([
            'name_ar' => 'حملة التجزئة الشتوية',
            'name_en' => 'Winter Retail Campaign',
            'name_he' => 'קמפיין חורף קמעונאי',
            'description_ar' => 'وصف عرض التجزئة اليدوي.',
            'description_en' => 'Manual retail campaign description.',
            'description_he' => 'תיאור ידני של מבצע קמעונאי.',
            'audience' => 'retail',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'all',
            'status' => 'active',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(5),
            'rule_config' => [
                'required_quantity' => 3,
                'fixed_total_price_agorot' => 45000,
                'can_repeat' => true,
            ],
            'max_total_uses' => 100,
            'max_uses_per_customer' => 2,
            'allow_with_coupons' => true,
            'targets' => [],
            'bundle_items' => [],
        ], $overrides));
    }

    public function test_placement_keeps_conditional_offers_on_the_unified_page_and_respects_home_choice(): void
    {
        $owner = $this->makeOwner();
        $home = $this->createOffer($owner, ['name_en' => 'Home rule', 'placement' => 'home_and_offers']);
        $only = $this->createOffer($owner, ['name_en' => 'Offers only rule', 'placement' => 'offers_only']);

        $this->get('/?lang=en')->assertOk()->assertSee('Home rule')->assertDontSee('Offers only rule')
            ->assertDontSee('href="'.route('promotional-offers.index').'"', false);
        $this->get('/catalog/offers?lang=en')->assertOk()->assertSee('Home rule')->assertSee('Offers only rule');
        $this->get('/promotional-offers?lang=en')->assertRedirect(route('catalog.offers', ['lang' => 'en']));
        $this->assertSame('offers_only', $only->fresh()->placement);
        $this->assertSame('home_and_offers', $home->fresh()->placement);
    }

    public function test_audience_isolation_across_guest_customer_approved_unapproved_and_inactive_merchants(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct('220.00', '145.00');

        $retailOffer = $this->createOffer($owner, [
            'name_en' => 'Retail Exclusive Deal 3x450',
            'audience' => 'retail',
            'qualifying_scope' => 'products',
            'targets' => [
                ['role' => 'qualifying', 'target_type' => 'product', 'product_id' => $product->id],
            ],
        ]);

        $wholesaleOffer = $this->createOffer($owner, [
            'name_ar' => 'عرض الجملة السري 10 قطع',
            'name_en' => 'Confidential Wholesale 10x990',
            'name_he' => 'מבצע סיטונאי סודי',
            'description_en' => 'Approved wholesale tier deal.',
            'audience' => 'wholesale',
            'qualifying_scope' => 'products',
            'rule_config' => [
                'required_quantity' => 10,
                'fixed_total_price_agorot' => 99000,
                'can_repeat' => true,
            ],
            'targets' => [
                ['role' => 'qualifying', 'target_type' => 'product', 'product_id' => $product->id],
            ],
        ]);

        // 1. Guest sees retail only on home and offers list; direct wholesale URL returns 404
        $this->get('/?lang=en')
            ->assertOk()
            ->assertSee('Retail Exclusive Deal 3x450')
            ->assertDontSee('Confidential Wholesale 10x990')
            ->assertDontSee('990.00');

        $this->get('/catalog/offers?lang=en')
            ->assertOk()
            ->assertSee('Retail Exclusive Deal 3x450')
            ->assertDontSee('Confidential Wholesale 10x990')
            ->assertDontSee('990.00');

        $this->get(route('promotional-offers.show', $retailOffer).'?lang=en')
            ->assertOk()
            ->assertSee('Retail Exclusive Deal 3x450')
            ->assertSee('220.00')
            ->assertDontSee('145.00');

        $this->get(route('promotional-offers.show', $wholesaleOffer).'?lang=en')
            ->assertNotFound();

        // 2. Regular logged-in customer sees retail only
        $customer = $this->makeCustomer();
        $this->actingAs($customer)->get('/catalog/offers?lang=en')
            ->assertOk()
            ->assertSee('Retail Exclusive Deal 3x450')
            ->assertDontSee('Confidential Wholesale 10x990');
        $this->actingAs($customer)->get(route('promotional-offers.show', $wholesaleOffer))->assertNotFound();

        // 3. Pending / rejected / inactive merchants do NOT see wholesale offers
        $pendingMerchant = $this->makeMerchant('pending', true);
        $rejectedMerchant = $this->makeMerchant('rejected', true);
        $inactiveMerchant = $this->makeMerchant('approved', false);

        foreach ([$pendingMerchant, $rejectedMerchant] as $nonApproved) {
            $this->actingAs($nonApproved)->get('/catalog/offers?lang=en')
                ->assertOk()
                ->assertSee('Retail Exclusive Deal 3x450')
                ->assertDontSee('Confidential Wholesale 10x990');
            $this->actingAs($nonApproved)->get(route('promotional-offers.show', $wholesaleOffer))->assertNotFound();
        }

        // Inactive approved merchant has no wholesale access (treated as guest/retail and gets 404 on wholesale URL)
        $this->assertFalse($wholesaleOffer->isEligibleForUser($inactiveMerchant));
        $this->actingAs($inactiveMerchant)->get('/catalog/offers?lang=en')
            ->assertOk()
            ->assertSee('Retail Exclusive Deal 3x450')
            ->assertDontSee('Confidential Wholesale 10x990');
        $this->actingAs($inactiveMerchant)->get(route('promotional-offers.show', $wholesaleOffer))->assertNotFound();

        // 4. Approved active merchant sees ONLY wholesale offers, and gets 404 on retail offer URL
        $approvedMerchant = $this->makeMerchant('approved', true);
        $this->actingAs($approvedMerchant)->get('/?lang=en')
            ->assertOk()
            ->assertSee('Confidential Wholesale 10x990')
            ->assertDontSee('Retail Exclusive Deal 3x450');

        $this->actingAs($approvedMerchant)->get('/catalog/offers?lang=en')
            ->assertOk()
            ->assertSee('Confidential Wholesale 10x990')
            ->assertDontSee('Retail Exclusive Deal 3x450');

        $this->actingAs($approvedMerchant)->get(route('promotional-offers.show', $wholesaleOffer).'?lang=en')
            ->assertOk()
            ->assertSee('Confidential Wholesale 10x990')
            ->assertSee('990.00')
            ->assertSee('145.00');

        $this->actingAs($approvedMerchant)->get(route('promotional-offers.show', $retailOffer).'?lang=en')
            ->assertNotFound();

        // 5. After logout, visible offers immediately switch back to retail
        $this->actingAs($approvedMerchant)->post(route('logout'))->assertRedirect();
        $this->get('/catalog/offers?lang=en')
            ->assertOk()
            ->assertSee('Retail Exclusive Deal 3x450')
            ->assertDontSee('Confidential Wholesale 10x990');
    }

    public function test_inactive_scheduled_expired_and_unfulfillable_offers_are_hidden_and_return_404(): void
    {
        $owner = $this->makeOwner();
        $publishedProduct = $this->makeProduct();
        $draftProduct = $this->makeProduct(overrides: ['publication_status' => 'draft', 'published_at' => null]);

        $draftOffer = $this->createOffer($owner, ['name_en' => 'Draft Promo', 'status' => 'draft']);
        $pausedOffer = $this->createOffer($owner, ['name_en' => 'Paused Promo', 'status' => 'paused']);
        $futureOffer = $this->createOffer($owner, [
            'name_en' => 'Future Scheduled Promo',
            'status' => 'active',
            'starts_at' => now()->addMinutes(30),
            'ends_at' => now()->addDays(2),
        ]);
        $expiredOffer = $this->createOffer($owner, [
            'name_en' => 'Expired Past Promo',
            'status' => 'active',
            'starts_at' => now()->subDays(3),
            'ends_at' => now(), // exclusive boundary: now <= now() means expired
        ]);
        $brokenBundleOffer = $this->createOffer($owner, [
            'name_en' => 'Broken Draft Product Bundle',
            'offer_type' => 'fixed_price_bundle',
            'qualifying_scope' => null,
            'status' => 'active',
            'rule_config' => ['bundle_price_agorot' => 30000, 'can_repeat' => true],
            'bundle_items' => [
                ['item_type' => 'product', 'product_id' => $publishedProduct->id, 'variant_id' => null, 'quantity' => 1, 'sort_order' => 0],
                ['item_type' => 'product', 'product_id' => $draftProduct->id, 'variant_id' => null, 'quantity' => 1, 'sort_order' => 1],
            ],
        ]);
        $validOffer = $this->createOffer($owner, [
            'name_en' => 'Currently Active Promo',
            'status' => 'active',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
        ]);

        $list = $this->get('/catalog/offers?lang=en')->assertOk();
        $list->assertSee('Currently Active Promo');
        foreach (['Draft Promo', 'Paused Promo', 'Future Scheduled Promo', 'Expired Past Promo', 'Broken Draft Product Bundle'] as $hiddenName) {
            $list->assertDontSee($hiddenName);
        }

        foreach ([$draftOffer, $pausedOffer, $futureOffer, $expiredOffer, $brokenBundleOffer] as $hiddenOffer) {
            $this->get(route('promotional-offers.show', $hiddenOffer))->assertNotFound();
        }

        // Travel past validOffer's end instant: it immediately expires and returns 404
        $this->travelTo($validOffer->ends_at);
        $this->get('/catalog/offers?lang=en')->assertOk()->assertDontSee('Currently Active Promo');
        $this->get(route('promotional-offers.show', $validOffer))->assertNotFound();
    }

    public function test_three_locales_direction_empty_states_bdi_images_gift_and_bundle_details(): void
    {
        $owner = $this->makeOwner();

        // Empty homepage sections are hidden; the offers index retains its empty state.
        $this->get('/?lang=ar')
            ->assertOk()
            ->assertSee('lang="ar" dir="rtl"', false)
            ->assertDontSee('data-home-promotional-offers', false);

        $this->get('/catalog/offers?lang=en')
            ->assertOk()
            ->assertSee('lang="en" dir="ltr"', false)
            ->assertSee(__('f07.empty', [], 'en'));

        $this->get('/catalog/offers?lang=he')
            ->assertOk()
            ->assertSee('lang="he" dir="rtl"', false)
            ->assertSee(__('f07.empty', [], 'he'));

        // 2. Create brand, category, product with real image, and sold-out product
        $brand = Brand::create([
            'internal_code' => 'BRD-DIOR-1',
            'name_ar' => 'Maison Luxe 2026',
            'name_en' => 'Maison Luxe 2026',
            'name_he' => 'Maison Luxe 2026',
            'slug_ar' => 'maison-ar',
            'slug_en' => 'maison-en',
            'slug_he' => 'maison-he',
            'is_visible' => true,
        ]);
        $category = Category::create([
            'internal_code' => 'CAT-OUD-1',
            'name_ar' => 'عود ملكي',
            'name_en' => 'Royal Oud',
            'name_he' => 'עוד מלכותי',
            'slug_ar' => 'royal-oud-ar',
            'slug_en' => 'royal-oud-en',
            'slug_he' => 'royal-oud-he',
            'is_visible' => true,
        ]);

        $productWithImage = $this->makeProduct('180.00', '120.00', [
            'brand_id' => $brand->id,
            'category_ids' => [$category->id],
            'name_ar' => 'عطر Atelier Noir 50ml',
            'name_en' => 'Atelier Noir 50ml',
            'name_he' => 'בושם Atelier Noir 50ml',
        ]);
        $productWithImage->variants->first()->update(['stock_quantity' => 5]);
        $asset = MediaAsset::create([
            'disk' => 'public',
            'original_filename' => 'test-card.webp',
            'mime_type' => 'image/webp',
            'size_bytes' => 1024,
            'width' => 800,
            'height' => 800,
            'checksum' => hash('sha256', 'test-card'),
            'variants' => [
                'card' => ['path' => 'products/test-card-400.webp', 'width' => 400, 'height' => 400],
                'detail' => ['path' => 'products/test-card-800.webp', 'width' => 800, 'height' => 800],
            ],
        ]);
        ProductImage::create([
            'product_id' => $productWithImage->id,
            'media_asset_id' => $asset->id,
            'path' => 'products/test-card.webp',
            'width' => 800,
            'height' => 800,
            'alt_ar' => 'صورة عطر نوار',
            'alt_en' => 'Noir Bottle Photo',
            'alt_he' => 'תמונת בושם נואר',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $soldOutGiftProduct = $this->makeProduct('95.00', '60.00', [
            'name_ar' => 'بخور هدية نفد',
            'name_en' => 'Sold Out Gift Bakhoor',
            'name_he' => 'קטורת מתנה שאזלה',
        ]); // default stock_quantity = 0 (sold out)

        // Gift offer with authentic image, mixed Latin/RTL names, customer choice, and sold-out gift item
        $giftOffer = $this->createOffer($owner, [
            'name_ar' => 'عرض Maison Luxe اشترِ 2 واحصل على 1',
            'name_en' => 'Maison Luxe Buy 2 Get 1',
            'name_he' => 'מבצע Maison Luxe קנה 2 קבל 1',
            'description_ar' => 'وصف عربي يدوي للعرض.',
            'description_en' => 'English manual gift offer description.',
            'description_he' => 'תיאור עברי ידני למבצע מתנה.',
            'offer_type' => 'buy_x_get_y_gift',
            'qualifying_scope' => 'brands',
            'allow_with_coupons' => false,
            'rule_config' => [
                'buy_quantity' => 2,
                'gift_quantity' => 1,
                'can_repeat' => false,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'products',
                'gift_selection_mode' => 'customer_choice',
                'gift_price_comparison_basis' => 'after_product_discount',
                'gift_selection_priority' => 'lowest_price',
                'gift_min_price_agorot' => 5000,
                'gift_max_price_agorot' => 12000,
                'gift_must_not_exceed_bought_price' => true,
            ],
            'targets' => [
                ['role' => 'qualifying', 'target_type' => 'brand', 'brand_id' => $brand->id],
                ['role' => 'gift', 'target_type' => 'product', 'product_id' => $soldOutGiftProduct->id],
            ],
        ]);

        // Offer without any product image uses clean visual fallback without inventing images
        $noImageProduct = $this->makeProduct('110.00', '75.00');
        $bundleNoImage = $this->createOffer($owner, [
            'name_ar' => 'مجموعة بدون صورة',
            'name_en' => 'Fallback Visual Bundle',
            'name_he' => 'חבילה ללא תמונה',
            'offer_type' => 'fixed_price_bundle',
            'qualifying_scope' => null,
            'rule_config' => ['bundle_price_agorot' => 19000, 'can_repeat' => true],
            'bundle_items' => [
                ['item_type' => 'product', 'product_id' => $noImageProduct->id, 'variant_id' => null, 'quantity' => 2, 'sort_order' => 0],
            ],
        ]);

        // Verify Arabic RTL detail page: bdi tags, authentic image, gift rules, disclaimer, coupon rule, sold-out status, and no misleading apply button
        $arDetail = $this->get(route('promotional-offers.show', $giftOffer).'?lang=ar')->assertOk();
        $arDetail->assertSee('lang="ar" dir="rtl"', false)
            ->assertSee('<bdi>عرض Maison Luxe اشترِ 2 واحصل على 1</bdi>', false)
            ->assertSee('<bdi>Maison Luxe 2026</bdi>', false)
            ->assertSee('test-card-800.webp')
            ->assertSee(__('promotional_offers.gift_selection_modes.customer_choice', [], 'ar'))
            ->assertSee(__('promotional_offers.storefront.gift_disclaimer', [], 'ar'))
            ->assertSee(__('promotional_offers.storefront.coupons_blocked_badge', [], 'ar'))
            ->assertDontSee(__('promotional_offers.storefront.stage2_notice_body', [], 'ar'))
            ->assertSee(__('catalog.sold_out', [], 'ar'));

        // Verify visual fallback when no image exists
        $this->get(route('promotional-offers.show', $bundleNoImage).'?lang=en')
            ->assertOk()
            ->assertSee('po-card__fallback', false)
            ->assertSee('190.00 ₪')
            ->assertSee(__('catalog.sold_out', [], 'en'));
    }

    public function test_cache_headers_seo_privacy_feature_gate_and_existing_cart_integrity(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct('200.00', '130.00');
        $variant = $product->variants->firstOrFail();
        $variant->update(['stock_quantity' => 10]);

        $retailOffer = $this->createOffer($owner, [
            'name_en' => 'Public Retail Campaign',
            'audience' => 'retail',
            'rule_config' => ['required_quantity' => 2, 'fixed_total_price_agorot' => 25000, 'can_repeat' => true],
        ]);
        $wholesaleOffer = $this->createOffer($owner, [
            'name_en' => 'Secret Wholesale Campaign',
            'audience' => 'wholesale',
            'rule_config' => ['required_quantity' => 5, 'fixed_total_price_agorot' => 50000, 'can_repeat' => true],
        ]);

        // 1. Private no-store cache headers & Vary: Cookie on homepage, list, and detail; noindex on promotional pages
        foreach (['/', '/catalog/offers', route('promotional-offers.show', $retailOffer, false)] as $path) {
            $res = $this->get($path);
            $res->assertOk();
            $cacheControl = strtolower((string) $res->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $cacheControl);
            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertStringContainsString('Cookie', (string) $res->headers->get('Vary'));
        }

        $this->get('/promotional-offers')->assertRedirect(route('catalog.offers'));
        $this->get('/catalog/offers')->assertDontSee('Secret Wholesale Campaign');

        // Sitemap does not leak wholesale offers or promotional offer URLs
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('promotional-offers', (string) $sitemap);
        $this->assertStringNotContainsString((string) $wholesaleOffer->id.'/secret', (string) $sitemap);

        // 2. Unit pricing remains unchanged while cart quote applies active promotional offer (OFFERS 03)
        $region = DeliveryRegion::create([
            'identifier' => 'wb_pos_test',
            'name_ar' => 'الضفة',
            'name_en' => 'West Bank',
            'name_he' => 'הגדה',
            'delivery_fee_agorot' => 2000,
            'is_active' => true,
        ]);

        $priced = app(PricingService::class)->priceVariant($variant, 'retail');
        $this->assertSame(20000, $priced['final_price_agorot']);

        $this->postJson(route('cart.quote'), [
            'lines' => [
                ['variant_id' => $variant->id, 'quantity' => 2],
            ],
            'delivery_region_id' => $region->identifier,
        ])
            ->assertOk()
            ->assertJsonPath('merchandise_subtotal_agorot', 25000)
            ->assertJsonPath('promotional_discount_agorot', 15000)
            ->assertJsonPath('final_order_total_agorot', 27000);

        // 3. Feature gate (promotions.storefront_enabled = false) hides nav/home section and returns 404 on pages
        config(['promotions.storefront_enabled' => false]);

        $this->get('/?lang=en')
            ->assertOk()
            ->assertDontSee('data-home-promotional-offers', false)
            ->assertDontSee(route('promotional-offers.index'), false);

        $this->get('/promotional-offers')->assertRedirect(route('catalog.offers'));
        $this->get(route('promotional-offers.show', $retailOffer))->assertNotFound();
    }
}
