<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\OfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Fix043UiAndConflictPreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-f43@bw.test',
            'username' => 'owner_f43',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $this->owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        $this->product = app(CatalogService::class)->createProduct([
            'internal_code' => 'QA-AMBER-43',
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'عنبر الليل',
            'name_en' => 'QA Amber Night',
            'name_he' => 'ענבר לילה',
            'slug_ar' => 'qa-amber-43-ar',
            'slug_en' => 'qa-amber-43-en',
            'slug_he' => 'qa-amber-43-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => 'QA43-50',
                    'label_ar' => '50 مل',
                    'label_en' => '50 ml',
                    'label_he' => '50 מ"ל',
                    'retail_price' => '160.00',
                    'wholesale_price' => '110.00',
                    'stock_quantity' => 20,
                    'active' => true,
                    'available_for_retail' => true,
                    'available_for_wholesale' => true,
                ],
            ],
        ]);
    }

    public function test_conflict_preview_flags_price_increase_against_active_offer(): void
    {
        // Active fixed price offer at 20 ILS
        app(OfferService::class)->createOffer($this->owner, [
            'name_ar' => 'عرض 20 شيكل',
            'name_en' => '20 ILS Offer',
            'name_he' => 'מבצע 20',
            'collection_type' => 'offer',
            'status' => 'active',
            'placement' => 'offers_only',
            'scope_type' => 'products',
            'product_ids' => [$this->product->id],
            'retail_enabled' => true,
            'retail_method' => 'fixed_price',
            'retail_value' => 2000, // 20 ILS
            'retail_with_direct_discount' => false,
            'wholesale_enabled' => false,
        ]);

        // New overlapping offer at 30% off 160 = 112 ILS (price increase of +92 ILS!)
        $this->actingAs($this->owner)
            ->postJson(route('admin.offers.preview'), [
                'name_ar' => 'عرض 30%',
                'name_en' => '30% Offer',
                'name_he' => 'מבצע 30%',
                'collection_type' => 'offer',
                'status' => 'active',
                'placement' => 'offers_only',
                'scope_type' => 'products',
                'product_ids' => [$this->product->id],
                'retail_enabled' => '1',
                'retail_method' => 'percentage',
                'retail_amount' => '30',
                'retail_with_direct_discount' => '0',
                'f07_contract' => '1',
                'business_timezone' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('conflicts.retail.0.offer_name', '20 ILS Offer')
            ->assertJsonPath('conflicts.retail.0.current_final_agorot', 2000)
            ->assertJsonPath('conflicts.retail.0.new_final_agorot', 11200)
            ->assertJsonPath('conflicts.retail.0.price_diff_agorot', 9200)
            ->assertJsonPath('conflicts.retail.0.price_increased', true);
    }

    public function test_storefront_nav_has_no_icons_and_product_card_renders_cleanly(): void
    {
        $response = $this->get(route('home'))
            ->assertOk()
            ->assertSee('QA Amber Night');

        preg_match('/<nav class="f01-nav"[^>]*>.*?<\/nav>/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches[0] ?? '');
        $this->assertStringNotContainsString('<svg', $matches[0]);
    }
}
