<?php

namespace Tests\Feature;

use App\Models\OfferVariantAllocation;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\OfferService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Fix042AjaxAndOffersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-f42@bw.test',
            'username' => 'owner_f42',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $this->owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        $this->product = app(CatalogService::class)->createProduct([
            'internal_code' => 'QA-AMBER-42',
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'عنبر الليل',
            'name_en' => 'QA Amber Night',
            'name_he' => 'ענבר לילה',
            'slug_ar' => 'qa-amber-42-ar',
            'slug_en' => 'qa-amber-42-en',
            'slug_he' => 'qa-amber-42-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => 'QA42-50',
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
                [
                    'sku' => 'QA42-100',
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => '240.00',
                    'wholesale_price' => '175.00',
                    'stock_quantity' => 20,
                    'active' => true,
                    'available_for_retail' => true,
                    'available_for_wholesale' => true,
                ],
            ],
        ]);
    }

    public function test_fixed_price_offer_stop_restores_direct_discount_prices_and_syncs_show_partial(): void
    {
        $v50 = $this->product->variants()->where('sku', 'QA42-50')->firstOrFail();
        $v100 = $this->product->variants()->where('sku', 'QA42-100')->firstOrFail();
        $v50->update(['retail_discount_bps' => 1000, 'wholesale_discount_bps' => 500]);
        $v100->update(['retail_discount_bps' => 1000, 'wholesale_discount_bps' => 500]);

        $offer = app(OfferService::class)->createOffer($this->owner, [
            'name_ar' => 'عرض ثابت',
            'name_en' => 'Fixed Offer',
            'name_he' => 'מבצע קבוע',
            'collection_type' => 'offer',
            'status' => 'active',
            'placement' => 'home_and_offers',
            'scope_type' => 'products',
            'product_ids' => [$this->product->id],
            'retail_enabled' => true,
            'retail_method' => 'fixed_price',
            'retail_value' => 2000, // 20 ILS
            'retail_with_direct_discount' => false,
            'wholesale_enabled' => true,
            'wholesale_method' => 'fixed_price',
            'wholesale_value' => 1000, // 10 ILS
            'wholesale_with_direct_discount' => false,
        ]);

        $pricing = app(PricingService::class);
        $this->assertSame(2000, $pricing->priceVariant($v50->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(2000, $pricing->priceVariant($v100->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(1000, $pricing->priceVariant($v50->fresh(), 'wholesale')['final_price_agorot']);
        $this->assertSame(1000, $pricing->priceVariant($v100->fresh(), 'wholesale')['final_price_agorot']);

        // Edit page restores selected product
        $this->actingAs($this->owner)
            ->get(route('admin.offers.edit', $offer))
            ->assertOk()
            ->assertSee('value="'.$this->product->id.'" checked', false);

        // Stop offer via AJAX
        $this->actingAs($this->owner)
            ->postJson(route('admin.offers.stop', $offer), ['version' => $offer->fresh()->version])
            ->assertOk()
            ->assertJsonPath('status', 'stopped')
            ->assertJsonPath('message', __('f07.stopped_success'));

        // Active allocations deactivated, historical preserved
        $this->assertSame(0, OfferVariantAllocation::where('offer_id', $offer->id)->where('is_active', true)->count());
        $this->assertSame(4, OfferVariantAllocation::where('offer_id', $offer->id)->where('is_active', false)->count());

        // Show partial reflects stopped state & Activate button
        $this->actingAs($this->owner)
            ->get(route('admin.offers.show', $offer), ['X-Offer-Show' => '1'])
            ->assertOk()
            ->assertSee(__('f07.stopped'))
            ->assertSee(__('f07.resume'));

        // Prices revert to direct discount: Retail 144 / 216, Wholesale 104.50 / 166.25
        $this->assertSame(14400, $pricing->priceVariant($v50->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(21600, $pricing->priceVariant($v100->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(10450, $pricing->priceVariant($v50->fresh(), 'wholesale')['final_price_agorot']);
        $this->assertSame(16625, $pricing->priceVariant($v100->fresh(), 'wholesale')['final_price_agorot']);
        $this->assertSame(33250, $pricing->priceVariant($v100->fresh(), 'wholesale')['final_price_agorot'] * 2);
    }

    public function test_pluralization_for_product_count_in_all_locales(): void
    {
        app()->setLocale('ar');
        $this->assertSame('منتج واحد', trans_choice('f07.products_count', 1, ['count' => 1]));

        app()->setLocale('en');
        $this->assertSame('1 product', trans_choice('f07.products_count', 1, ['count' => 1]));

        app()->setLocale('he');
        $this->assertSame('מוצר אחד', trans_choice('f07.products_count', 1, ['count' => 1]));
    }
}
