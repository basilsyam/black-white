<?php

namespace Tests\Feature;

use App\Models\DeliveryRegion;
use App\Models\Offer;
use App\Models\OfferVariantAllocation;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\OfferService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Fix041OffersRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-f41@bw.test',
            'username' => 'owner_f41',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $this->owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        DeliveryRegion::create([
            'identifier' => 'ramallah',
            'name_ar' => 'رام الله',
            'name_en' => 'Ramallah',
            'name_he' => 'רמאללה',
            'delivery_fee_agorot' => 2000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->product = app(CatalogService::class)->createProduct([
            'internal_code' => 'QA-AMBER-41',
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'عنبر الليل',
            'name_en' => 'QA Amber Night',
            'name_he' => 'ענבר לילה',
            'slug_ar' => 'qa-amber-41-ar',
            'slug_en' => 'qa-amber-41-en',
            'slug_he' => 'qa-amber-41-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => 'QA41-50',
                    'label_ar' => '50 مل',
                    'label_en' => '50 ml',
                    'label_he' => '50 מ"ל',
                    'retail_price' => '160.00',
                    'retail_discount_percentage' => '10',
                    'wholesale_price' => '100.00',
                    'wholesale_discount_percentage' => '0',
                    'stock_quantity' => 20,
                    'active' => true,
                    'available_for_retail' => true,
                    'available_for_wholesale' => true,
                ],
                [
                    'sku' => 'QA41-100',
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => '240.00',
                    'retail_discount_percentage' => '10',
                    'wholesale_price' => '150.00',
                    'wholesale_discount_percentage' => '0',
                    'stock_quantity' => 20,
                    'active' => true,
                    'available_for_retail' => true,
                    'available_for_wholesale' => true,
                ],
            ],
        ]);
    }

    public function test_qa_amber_night_pricing_with_and_without_direct_discount_and_preview_match(): void
    {
        $v50 = $this->product->variants()->where('sku', 'QA41-50')->firstOrFail();
        $v100 = $this->product->variants()->where('sku', 'QA41-100')->firstOrFail();
        $v50->update(['retail_discount_bps' => 1000]);
        $v100->update(['retail_discount_bps' => 1000]);

        // 1. Preview WITHOUT direct discount (default): 50ml = 128.00, 100ml = 192.00
        $this->actingAs($this->owner)
            ->postJson(route('admin.offers.preview'), [
                'name_ar' => 'عرض العنبر',
                'name_en' => 'Amber Offer',
                'name_he' => 'מבצע ענבר',
                'collection_type' => 'offer',
                'status' => 'active',
                'placement' => 'home_and_offers',
                'scope_type' => 'products',
                'product_ids' => [$this->product->id],
                'retail_enabled' => '1',
                'retail_method' => 'percentage',
                'retail_amount' => '20',
                'retail_with_direct_discount' => '0',
                'f07_contract' => '1',
                'business_timezone' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('product_count', 1)
            ->assertJsonPath('variant_count', 2)
            ->assertJsonPath('variants.0.prices.retail.final_agorot', 12800)
            ->assertJsonPath('variants.0.prices.retail.savings_agorot', 3200)
            ->assertJsonPath('variants.1.prices.retail.final_agorot', 19200);

        // 2. Preview WITH direct discount: 50ml = 115.20 (28%), 100ml = 172.80
        $this->actingAs($this->owner)
            ->postJson(route('admin.offers.preview'), [
                'name_ar' => 'عرض العنبر',
                'name_en' => 'Amber Offer',
                'name_he' => 'מבצע ענבר',
                'collection_type' => 'offer',
                'status' => 'active',
                'placement' => 'home_and_offers',
                'scope_type' => 'products',
                'product_ids' => [$this->product->id],
                'retail_enabled' => '1',
                'retail_method' => 'percentage',
                'retail_amount' => '20',
                'retail_with_direct_discount' => '1',
                'f07_contract' => '1',
                'business_timezone' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('variants.0.prices.retail.final_agorot', 11520)
            ->assertJsonPath('variants.0.prices.retail.total_discount_percent', 28)
            ->assertJsonPath('variants.1.prices.retail.final_agorot', 17280);

        // 3. Create offer WITH direct discount and verify PricingService + storefront card match
        $offer = app(OfferService::class)->createOffer($this->owner, [
            'name_ar' => 'عرض العنبر',
            'name_en' => 'Amber Offer',
            'name_he' => 'מבצע ענבר',
            'collection_type' => 'offer',
            'status' => 'active',
            'placement' => 'home_and_offers',
            'scope_type' => 'products',
            'product_ids' => [$this->product->id],
            'retail_enabled' => true,
            'retail_method' => 'percentage',
            'retail_value' => 2000,
            'retail_with_direct_discount' => true,
            'wholesale_enabled' => false,
        ]);

        $pricing = app(PricingService::class);
        $this->assertSame(11520, $pricing->priceVariant($v50->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(17280, $pricing->priceVariant($v100->fresh(), 'retail')['final_price_agorot']);

        // 4. Updating the offer must NOT duplicate active allocations in show view
        app(OfferService::class)->updateOffer($this->owner, $offer->fresh(), [
            'name_ar' => 'عرض العنبر المحدث',
            'name_en' => 'Amber Offer Updated',
            'name_he' => 'מבצע ענבר מעודכן',
            'collection_type' => 'offer',
            'status' => 'active',
            'placement' => 'home_and_offers',
            'scope_type' => 'products',
            'product_ids' => [$this->product->id],
            'retail_enabled' => true,
            'retail_method' => 'percentage',
            'retail_value' => 2000,
            'retail_with_direct_discount' => true,
            'wholesale_enabled' => false,
        ], $offer->version);

        $activeCount = OfferVariantAllocation::where('offer_id', $offer->id)->where('is_active', true)->count();
        $this->assertSame(2, $activeCount);

        $this->actingAs($this->owner)
            ->get(route('admin.offers.show', $offer))
            ->assertOk()
            ->assertSee('Amber Offer Updated')
            ->assertSee('115.20');
    }

    public function test_old_promotional_offers_index_redirects_to_unified_offers_page(): void
    {
        $this->get('/promotional-offers')->assertRedirect(route('catalog.offers'));
    }
}
