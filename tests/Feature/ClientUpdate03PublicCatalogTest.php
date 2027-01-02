<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\PricingService;
use App\Support\CatalogPriceInput;
use App\Support\StorefrontSeo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClientUpdate03PublicCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_product_payload_omits_internal_identifiers_and_missing_locale_description(): void
    {
        $product = Product::create([
            'internal_code' => 'PRIVATE-01', 'product_type' => 'perfume',
            'name_ar' => 'عطر', 'name_en' => 'Perfume', 'name_he' => 'בושם',
            'slug_ar' => 'private-ar', 'slug_en' => 'private-en', 'slug_he' => 'private-he',
            'description_en' => 'English only', 'publication_status' => 'published', 'published_at' => now(),
        ]);
        $product->variants()->create([
            'sku' => 'SECRET-SKU-001', 'label_ar' => '50 مل', 'label_en' => '50 ml', 'label_he' => '50 מ״ל',
            'retail_price_agorot' => 10000, 'wholesale_price_agorot' => 8000, 'stock_quantity' => 1,
        ]);

        app()->setLocale('ar');
        $presented = app(CatalogService::class)->presentProduct($product->load(['brand', 'activeVariants', 'images']), 'retail');

        $this->assertArrayNotHasKey('internal_code', $presented);
        $this->assertArrayNotHasKey('sku', $presented['variants'][0]);
        $this->assertNull($presented['description']);
    }

    public function test_renaming_product_without_explicit_slugs_preserves_existing_urls(): void
    {
        $owner = User::forceCreate(['name' => 'Owner', 'username' => 'cu03-owner', 'password' => bcrypt('SecretPass123!'), 'account_type' => 'owner', 'active' => true]);
        $product = Product::create([
            'internal_code' => 'STABLE-01', 'product_type' => 'perfume',
            'name_ar' => 'عطر قديم', 'name_en' => 'Old Name', 'name_he' => 'בושם ישן',
            'slug_ar' => 'old-ar', 'slug_en' => 'old-en', 'slug_he' => 'old-he',
        ]);
        $product->refresh();

        $this->actingAs($owner)->patch(route('admin.products.update', $product), [
            'product_type' => 'perfume', 'name_en' => 'New Name',
            'stock_display_mode' => 'available_label', 'version' => $product->version,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame('New Name', $product->name_en);
        $this->assertSame('old-en', $product->slug_en);
        $this->assertSame('old-ar', $product->slug_ar);
        $this->assertSame('عطر قديم', $product->name_ar);
    }

    public function test_direct_discounts_use_integer_money_and_unavailable_audience_cannot_purchase(): void
    {
        $product = Product::create([
            'internal_code' => 'CU03-PRICE', 'product_type' => 'perfume', 'audience' => 'both',
            'name_ar' => 'عطر', 'name_en' => 'Perfume', 'name_he' => 'בושם',
            'slug_ar' => 'cu03-price-ar', 'slug_en' => 'cu03-price-en', 'slug_he' => 'cu03-price-he',
            'publication_status' => 'published', 'published_at' => now(),
        ]);
        $variant = $product->variants()->create([
            'sku' => 'CU03-PRICE-50', 'label_ar' => '50 مل', 'label_en' => '50 ml', 'label_he' => '50 מ״ל',
            'retail_price_agorot' => 20000, 'wholesale_price_agorot' => 15000,
            'retail_discount_bps' => 1000, 'wholesale_discount_bps' => 500,
            'stock_quantity' => 2,
        ]);

        $pricing = app(PricingService::class);
        $this->assertSame(18000, $pricing->priceVariant($variant, 'retail')['final_price_agorot']);
        $this->assertSame(14250, $pricing->priceVariant($variant, 'wholesale')['final_price_agorot']);

        $variant->update(['retail_price_agorot' => null, 'retail_discount_bps' => 0]);
        $product->update(['audience' => 'wholesale']);
        $variant->refresh();
        $this->assertFalse($variant->isPurchasable($product, 'retail'));
        $this->assertTrue($pricing->priceVariant($variant, 'retail')['retail_unavailable']);
        $this->assertSame(14250, $pricing->priceVariant($variant, 'wholesale')['final_price_agorot']);
        $this->assertArrayNotHasKey('offers', app(StorefrontSeo::class)->product(
            $product->load(['activeVariants', 'images', 'brand']),
            app(CatalogService::class)->presentProduct($product, 'wholesale')
        ));
    }

    public function test_price_sentinel_and_invalid_discount_are_rejected(): void
    {
        $this->assertNull(CatalogPriceInput::amount('N'));
        $this->assertSame('wholesale', CatalogPriceInput::audience(null, 1000));
        $this->assertSame(1250, CatalogPriceInput::discount('12.5'));
        foreach ([['N', 'N'], ['0', 'N']] as [$retail, $wholesale]) {
            try {
                CatalogPriceInput::audience(CatalogPriceInput::amount($retail), CatalogPriceInput::amount($wholesale));
                $this->fail('Invalid audience price was accepted.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        try {
            CatalogPriceInput::discount('100');
            $this->fail('A full discount was accepted.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }
}
