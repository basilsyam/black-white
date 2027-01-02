<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\OfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Fix045ProductCardRedesignTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-f45@bw.test',
            'username' => 'owner_f45',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $this->owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        $this->product = app(CatalogService::class)->createProduct([
            'internal_code' => 'QA-CARD-45',
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'نسيم البحر',
            'name_en' => 'Sea Breeze',
            'name_he' => 'רוח ים',
            'slug_ar' => 'sea-breeze-45-ar',
            'slug_en' => 'sea-breeze-45-en',
            'slug_he' => 'sea-breeze-45-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => 'SB45-50',
                    'label_ar' => '50ml',
                    'label_en' => '50ml',
                    'label_he' => '50ml',
                    'retail_price' => '160.00',
                    'wholesale_price' => '95.00',
                    'stock_quantity' => 15,
                    'active' => true,
                    'available_for_retail' => true,
                    'available_for_wholesale' => true,
                ],
            ],
        ]);
    }

    public function test_card_without_discount_hides_badge_old_price_savings_and_countdown_and_hides_wholesale(): void
    {
        $catalog = app(CatalogService::class);
        $presented = $catalog->presentProduct($this->product->fresh(), 'retail');

        $html = view('components.product-card', ['item' => $presented])->render();

        $this->assertStringContainsString('160.00 ₪', $html);
        $this->assertStringNotContainsString('95.00', $html);
        $this->assertStringNotContainsString('data-offer-countdown', $html);
        $this->assertMatchesRegularExpression('/data-card-discount[^>]*hidden/', $html);
        $this->assertMatchesRegularExpression('/data-card-old[^>]*hidden/', $html);
        $this->assertMatchesRegularExpression('/data-card-savings[^>]*hidden/', $html);
    }

    public function test_card_with_direct_and_offer_discount_renders_exact_totals_and_countdown(): void
    {
        $v50 = $this->product->variants()->where('sku', 'SB45-50')->firstOrFail();
        $v50->update(['retail_discount_bps' => 1000]); // 10% direct

        app(OfferService::class)->createOffer($this->owner, [
            'name_ar' => 'عرض 20%',
            'name_en' => '20% Offer',
            'name_he' => 'מבצע 20%',
            'collection_type' => 'offer',
            'status' => 'active',
            'placement' => 'home_and_offers',
            'scope_type' => 'products',
            'product_ids' => [$this->product->id],
            'retail_enabled' => true,
            'retail_method' => 'percentage',
            'retail_value' => 2000,
            'retail_with_direct_discount' => true,
            'retail_ends_at' => now()->addDays(2),
            'wholesale_enabled' => false,
        ]);

        $catalog = app(CatalogService::class);
        $presented = $catalog->presentProduct($this->product->fresh(['variants.offerAllocations.offer', 'brand', 'images.mediaAsset']), 'retail');
        $html = view('components.product-card', ['item' => $presented])->render();

        $this->assertStringContainsString('115.20 ₪', $html);
        $this->assertStringContainsString('160.00 ₪', $html);
        $this->assertStringContainsString('-28%', $html);
        $this->assertStringContainsString('44.80 ₪', $html);
        $this->assertStringContainsString('data-offer-countdown', $html);
    }
}
