<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\PricingAudit;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\PricingService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingOffersTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_pr_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_pr_'.uniqid(),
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
            'username' => 'merch_pr_'.uniqid(),
            'phone' => '+970599000003',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => $status,
            'active' => $active,
        ]);
    }

    private function makeProduct(string $retail = '200.00', string $wholesale = '140.00', array $overrides = []): Product
    {
        $suffix = uniqid();

        return app(CatalogService::class)->createProduct(array_merge([
            'internal_code' => "PR-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Perfume {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "pr-ar-{$suffix}",
            'slug_en' => "pr-en-{$suffix}",
            'slug_he' => "pr-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "PR-SKU-{$suffix}",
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

    public function test_monetary_precision_and_half_up_rounding(): void
    {
        // 199.95 ILS (19995 agorot) with 15% discount:
        // 19995 * 1500 = 29992500 -> +5000 = 29997500 / 10000 = 2999 agorot discount -> 16996 agorot (169.96)
        $this->assertSame(16996, Money::applyPercentageDiscount(19995, 1500));
        // 100.00 ILS with 12.55% discount: 10000 * 1255 / 10000 = 1255 -> 8745 agorot (87.45)
        $this->assertSame(8745, Money::applyPercentageDiscount(10000, 1255));
        $this->assertSame(33992, Money::multiply(16996, 2));
    }

    public function test_independent_retail_and_wholesale_offers_and_confidentiality(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct('200.00', '140.00');
        $variant = $product->variants->first();

        $this->actingAs($owner)->post('/admin/offers', [
            'name_ar' => 'عرض مزدوج',
            'name_en' => 'Dual Offer',
            'name_he' => 'מבצע כפול',
            'collection_type' => 'daily_offer',
            'scope_type' => 'products',
            'product_ids' => [$product->id],
            'retail_enabled' => '1',
            'retail_method' => 'percentage',
            'retail_amount' => '20',
            'retail_active' => '1',
            'wholesale_enabled' => '1',
            'wholesale_method' => 'fixed_price',
            'wholesale_amount' => '125.00',
            'wholesale_active' => '1',
        ])->assertRedirect();

        auth()->logout();

        // Guest & non-approved merchants see retail 200 -> 160 only
        foreach ([null, $this->makeMerchant('pending', true), $this->makeMerchant('rejected', true), $this->makeMerchant('approved', false)] as $user) {
            if ($user) {
                $this->actingAs($user);
            } else {
                auth()->logout();
            }
            $res = $this->getJson("/catalog/products/{$product->id}")->assertOk();
            $res->assertJsonPath('audience', 'retail')
                ->assertJsonPath('product.variants.0.original_price', '200.00')
                ->assertJsonPath('product.variants.0.price', '160.00')
                ->assertJsonPath('product.variants.0.discount_percentage', 20);
            $this->assertStringNotContainsString('140.00', $res->getContent());
            $this->assertStringNotContainsString('125.00', $res->getContent());
        }

        // Approved active merchant sees wholesale 140 -> 125 only
        $approved = $this->makeMerchant('approved', true);
        $wRes = $this->actingAs($approved)->getJson("/catalog/products/{$product->id}")->assertOk();
        $wRes->assertJsonPath('audience', 'wholesale')
            ->assertJsonPath('product.variants.0.original_price', '140.00')
            ->assertJsonPath('product.variants.0.price', '125.00');
        $this->assertStringNotContainsString('160.00', $wRes->getContent());

        // Daily offers collection includes the product
        $this->getJson('/catalog/daily-offers')->assertOk()->assertJsonCount(1, 'products.data');
    }

    public function test_partial_offer_replacement_and_no_reactivation_when_stopped(): void
    {
        $owner = $this->makeOwner();
        $brand = Brand::create([
            'internal_code' => 'BR-O1',
            'name_ar' => 'ب1', 'name_en' => 'B1', 'name_he' => 'ב1',
            'slug_ar' => 'b1-ar', 'slug_en' => 'b1-en', 'slug_he' => 'b1-he',
        ]);
        $category = Category::create([
            'internal_code' => 'CAT-O1',
            'name_ar' => 'ف1', 'name_en' => 'C1', 'name_he' => 'ק1',
            'slug_ar' => 'c1-ar', 'slug_en' => 'c1-en', 'slug_he' => 'c1-he',
        ]);

        $p1 = $this->makeProduct('200.00', '150.00', ['brand_id' => $brand->id, 'category_ids' => [$category->id]]);
        $p2 = $this->makeProduct('200.00', '150.00', ['brand_id' => $brand->id]);

        // Offer 1 targets brand (both p1 and p2) at 10% retail
        $this->actingAs($owner)->post('/admin/offers', [
            'name_ar' => 'عرض 1', 'name_en' => 'Offer 1', 'name_he' => 'מבצע 1',
            'collection_type' => 'offer',
            'scope_type' => 'brands',
            'brand_ids' => [$brand->id],
            'retail_enabled' => '1',
            'retail_method' => 'percentage',
            'retail_amount' => '10',
        ])->assertRedirect();

        $offer1 = Offer::where('name_en', 'Offer 1')->firstOrFail();

        // Preview conflict for Offer 2 targeting category (p1 only)
        $this->actingAs($owner)->postJson('/admin/offers/preview', [
            'name_ar' => 'عرض 2', 'name_en' => 'Offer 2', 'name_he' => 'מבצע 2',
            'collection_type' => 'offer',
            'scope_type' => 'categories',
            'category_ids' => [$category->id],
            'retail_enabled' => '1',
            'retail_method' => 'percentage',
            'retail_amount' => '25',
        ])->assertOk()->assertJsonPath('conflicts.retail.0.offer_id', $offer1->id);

        // Create Offer 2 -> replaces Offer 1 on p1, preserves Offer 1 on p2!
        $this->actingAs($owner)->post('/admin/offers', [
            'name_ar' => 'عرض 2', 'name_en' => 'Offer 2', 'name_he' => 'מבצע 2',
            'collection_type' => 'offer',
            'scope_type' => 'categories',
            'category_ids' => [$category->id],
            'retail_enabled' => '1',
            'retail_method' => 'percentage',
            'retail_amount' => '25',
        ])->assertRedirect();

        $offer2 = Offer::where('name_en', 'Offer 2')->firstOrFail();
        $pricing = app(PricingService::class);

        $this->assertSame('150.00', $pricing->priceVariant($p1->variants->first(), 'retail')['final_price']);
        $this->assertSame('180.00', $pricing->priceVariant($p2->variants->first(), 'retail')['final_price']);

        // Stop Offer 2 -> p1 returns to base price 200.00, does NOT reactivate Offer 1
        $this->actingAs($owner)->post("/admin/offers/{$offer2->id}/stop")->assertRedirect();
        $this->assertSame('200.00', $pricing->priceVariant($p1->variants->first(), 'retail')['final_price']);
        $this->assertSame('180.00', $pricing->priceVariant($p2->variants->first(), 'retail')['final_price']);
    }

    public function test_scheduled_activation_and_expiration_restore_base_price(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct('200.00', '140.00');
        $variant = $product->variants->first();
        $pricing = app(PricingService::class);

        // Future scheduled offer -> not active yet
        $this->actingAs($owner)->post('/admin/offers', [
            'name_ar' => 'مجدول', 'name_en' => 'Scheduled', 'name_he' => 'מתוזמן',
            'collection_type' => 'offer',
            'scope_type' => 'variants',
            'variant_ids' => [$variant->id],
            'retail_enabled' => '1',
            'retail_method' => 'fixed_price',
            'retail_amount' => '150.00',
            'retail_starts_at' => now()->addHour()->toDateTimeString(),
            'retail_ends_at' => now()->addHours(2)->toDateTimeString(),
        ])->assertRedirect();

        $this->assertSame('200.00', $pricing->priceVariant($variant, 'retail')['final_price']);
        $this->assertSame('150.00', $pricing->priceVariant($variant, 'retail', now()->addMinutes(90))['final_price']);
        $this->assertSame('200.00', $pricing->priceVariant($variant, 'retail', now()->addHours(3))['final_price']);
    }

    public function test_base_price_change_during_active_fixed_offer_requires_confirmation_and_updates_revision(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct('200.00', '140.00');
        $variant = $product->variants->first();
        $pricing = app(PricingService::class);

        $initialQuote = $pricing->quoteLine($variant, null, 2);
        $this->assertSame(40000, $initialQuote['line_subtotal_agorot']);

        // Fixed offer exceeding base price is rejected
        $this->actingAs($owner)->post('/admin/offers', [
            'name_ar' => 'تجاوز', 'name_en' => 'Too High', 'name_he' => 'גבוה',
            'collection_type' => 'offer',
            'scope_type' => 'variants',
            'variant_ids' => [$variant->id],
            'retail_enabled' => '1',
            'retail_method' => 'fixed_price',
            'retail_amount' => '210.00',
        ])->assertSessionHasErrors('retail_value');

        // Valid fixed offer 150.00
        $this->actingAs($owner)->post('/admin/offers', [
            'name_ar' => 'ثابت', 'name_en' => 'Fixed 150', 'name_he' => 'קבוע',
            'collection_type' => 'offer',
            'scope_type' => 'variants',
            'variant_ids' => [$variant->id],
            'retail_enabled' => '1',
            'retail_method' => 'fixed_price',
            'retail_amount' => '150.00',
        ])->assertRedirect();

        // Quote revision detects the offer activation!
        $quoteAfterOffer = $pricing->quoteLine($variant->fresh(), null, 2, $initialQuote['revision']);
        $this->assertTrue($quoteAfterOffer['revision_changed']);
        $this->assertSame(30000, $quoteAfterOffer['line_subtotal_agorot']);
        $this->assertTrue($quoteAfterOffer['coupon_eligible']);

        // Manual override disables coupon eligibility
        $manualQuote = $pricing->quoteLine($variant->fresh(), null, 1, null, 13000);
        $this->assertFalse($manualQuote['coupon_eligible']);
        $this->assertSame(13000, $manualQuote['final_unit_price_agorot']);

        // Lowering retail base price below 150.00 fails without explicit confirmation
        $this->actingAs($owner)->patch("/admin/variants/{$variant->id}", [
            'sku' => $variant->sku,
            'label_ar' => $variant->label_ar,
            'label_en' => $variant->label_en,
            'label_he' => $variant->label_he,
            'retail_price' => '120.00',
            'wholesale_price' => '100.00',
        ])->assertSessionHasErrors('retail_price');

        // With deactivate_invalid_fixed_offers=1 it succeeds and logs audit
        $this->actingAs($owner)->patch("/admin/variants/{$variant->id}", [
            'sku' => $variant->sku,
            'label_ar' => $variant->label_ar,
            'label_en' => $variant->label_en,
            'label_he' => $variant->label_he,
            'retail_price' => '120.00',
            'wholesale_price' => '100.00',
            'deactivate_invalid_fixed_offers' => '1',
        ])->assertRedirect();

        $this->assertSame('120.00', $pricing->priceVariant($variant->fresh(), 'retail')['final_price']);
        $this->assertTrue(PricingAudit::where('action', 'base_price_updated')->exists());
    }

    public function test_price_filtering_sorting_stale_update_and_employee_authorization(): void
    {
        $owner = $this->makeOwner();
        $unprivileged = $this->makeEmployee(['orders.view']);
        $this->actingAs($unprivileged)->get('/admin/offers')->assertForbidden();
        $this->actingAs($unprivileged)->get('/admin/offers/history')->assertForbidden();

        $p1 = $this->makeProduct('200.00', '140.00');
        $p2 = $this->makeProduct('180.00', '130.00');

        // Discount p1 retail by 50% -> effective retail 100.00 (below p2's 180.00!)
        $this->actingAs($owner)->post('/admin/offers', [
            'name_ar' => 'نصف السعر', 'name_en' => 'Half Price', 'name_he' => 'חצי מחיר',
            'collection_type' => 'offer',
            'scope_type' => 'products',
            'product_ids' => [$p1->id],
            'retail_enabled' => '1',
            'retail_method' => 'percentage',
            'retail_amount' => '50',
        ])->assertRedirect();

        $offer = Offer::where('name_en', 'Half Price')->firstOrFail();

        // Stale update returns 409 Conflict
        $this->actingAs($owner)->patch("/admin/offers/{$offer->id}", [
            'name_ar' => 'نصف السعر', 'name_en' => 'Half Price', 'name_he' => 'חצי מחיר',
            'collection_type' => 'offer',
            'scope_type' => 'products',
            'product_ids' => [$p1->id],
            'retail_enabled' => '1',
            'retail_method' => 'percentage',
            'retail_amount' => '50',
            'version' => 999,
        ])->assertStatus(409);

        auth()->logout();
        // Retail max_price=120 returns p1 (effective 100.00) and excludes p2 (180.00)
        $this->getJson('/catalog?max_price=120&sort=price_asc')
            ->assertOk()
            ->assertJsonCount(1, 'products.data')
            ->assertJsonPath('products.data.0.id', $p1->id);

        // Sort by highest discount puts p1 first
        $this->getJson('/catalog?sort=discount_desc')
            ->assertOk()
            ->assertJsonPath('products.data.0.id', $p1->id);
    }
}
