<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Fix037OffersAndPricingTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'FIX037 Owner',
            'username' => 'fix037-owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeVariant(): ProductVariant
    {
        $product = Product::create([
            'product_type' => 'perfume',
            'audience' => 'both',
            'publication_status' => 'published',
            'internal_code' => 'PRD-'.Str::upper(Str::random(6)),
            'slug_ar' => 'off-ar-'.Str::random(5),
            'slug_en' => 'off-en-'.Str::random(5),
            'slug_he' => 'off-he-'.Str::random(5),
            'name_ar' => 'عطر عرض',
            'name_en' => 'Offer Perfume',
            'name_he' => 'בושם מבצע',
            'is_visible' => true,
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'OFF-160',
            'label_ar' => '100 مل',
            'label_en' => '100ml',
            'label_he' => '100 מ"ל',
            'retail_price_agorot' => 16000, // 160.00 ILS
            'retail_discount_bps' => 1000,  // 10% direct discount -> 144.00 ILS
            'wholesale_price_agorot' => 12000,
            'wholesale_discount_bps' => 1000,
            'stock_quantity' => 20,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_offer_preview_and_storefront_pricing_match_with_and_without_direct_discount(): void
    {
        $owner = $this->makeOwner();
        $variant = $this->makeVariant();
        $pricing = app(PricingService::class);

        // 1. Default new offer = WITHOUT direct discount (160 * 0.80 = 128.00 ILS)
        $payloadWithout = [
            'name_ar' => 'عرض بدون مباشر',
            'name_en' => 'Offer Without Direct',
            'name_he' => 'מבצע ללא ישיר',
            'collection_type' => 'offer',
            'scope_type' => 'variants',
            'variant_ids' => [$variant->id],
            'placement' => 'offers_only',
            'status' => 'active',
            'retail_enabled' => '1',
            'retail_method' => 'percentage',
            'retail_amount' => '20',
            'retail_with_direct_discount' => '0',
        ];

        $previewWithout = $this->actingAs($owner)->postJson(route('admin.offers.preview'), $payloadWithout)->assertOk();
        $this->assertSame(12800, $previewWithout->json('variants.0.prices.retail.final_agorot'));
        $this->assertSame(20, $previewWithout->json('variants.0.prices.retail.total_discount_percent'));

        $this->actingAs($owner)->postJson(route('admin.offers.store'), $payloadWithout)->assertCreated();
        $quoteWithout = $pricing->priceVariant($variant->fresh(), 'retail');
        $this->assertSame(12800, $quoteWithout['final_price_agorot']);
        $this->assertSame(20, $quoteWithout['discount_percentage']);

        // 2. Update offer to WITH direct discount (160 * 0.90 * 0.80 = 115.20 ILS, 28% total)
        $offer = Offer::firstOrFail();
        $payloadWith = array_merge($payloadWithout, [
            'retail_with_direct_discount' => '1',
            'version' => $offer->version,
            'exclude_offer_id' => $offer->id,
        ]);

        $previewWith = $this->actingAs($owner)->postJson(route('admin.offers.preview'), $payloadWith)->assertOk();
        $this->assertSame(11520, $previewWith->json('variants.0.prices.retail.final_agorot'));
        $this->assertSame(28, $previewWith->json('variants.0.prices.retail.total_discount_percent'));

        $this->actingAs($owner)->patchJson(route('admin.offers.update', $offer), $payloadWith)->assertNoContent();
        $quoteWith = $pricing->priceVariant($variant->fresh(), 'retail');
        $this->assertSame(11520, $quoteWith['final_price_agorot']);
        $this->assertSame(28, $quoteWith['discount_percentage']);
    }
}
