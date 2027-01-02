<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\OfferService;
use App\Services\PricingService;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Fix044FinalOffersAndTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-f44@bw.test',
            'username' => 'owner_f44',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $this->owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        $this->product = app(CatalogService::class)->createProduct([
            'internal_code' => 'QA-AMBER-44',
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'عنبر الليل',
            'name_en' => 'QA Amber Night',
            'name_he' => 'ענבר לילה',
            'slug_ar' => 'qa-amber-44-ar',
            'slug_en' => 'qa-amber-44-en',
            'slug_he' => 'qa-amber-44-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => 'QA44-50',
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
                    'sku' => 'QA44-100',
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

    public function test_business_time_round_trip_and_dst_handling_for_offers(): void
    {
        // Winter (UTC+2): 2027-01-02T12:42 Asia/Hebron => 10:42 UTC
        $winterUtc = BusinessTime::parseLocalToUtc('2027-01-02T12:42');
        $this->assertSame('2027-01-02 10:42:00', $winterUtc->toDateTimeString());
        $this->assertSame('2027-01-02T12:42', BusinessTime::toDateTimeLocalInput($winterUtc));

        // Summer DST (UTC+3): 2027-07-02T12:42 Asia/Hebron => 09:42 UTC
        $summerUtc = BusinessTime::parseLocalToUtc('2027-07-02T12:42');
        $this->assertSame('2027-07-02 09:42:00', $summerUtc->toDateTimeString());
        $this->assertSame('2027-07-02T12:42', BusinessTime::toDateTimeLocalInput($summerUtc));

        // Save via controller and re-open edit form -> exact same local time preserved
        $this->actingAs($this->owner)
            ->postJson(route('admin.offers.store'), [
                'name_ar' => 'عرض التوقيت',
                'name_en' => 'Timezone Offer',
                'name_he' => 'מבצע זמן',
                'collection_type' => 'offer',
                'status' => 'active',
                'placement' => 'offers_only',
                'scope_type' => 'products',
                'product_ids' => [$this->product->id],
                'retail_enabled' => '1',
                'retail_method' => 'percentage',
                'retail_amount' => '10',
                'retail_with_direct_discount' => '0',
                'retail_starts_at' => '2027-01-02T12:42',
                'retail_ends_at' => '2027-07-02T12:42',
                'f07_contract' => '1',
                'business_timezone' => '1',
            ])
            ->assertCreated();

        $offer = Offer::latest('id')->firstOrFail();
        $this->assertSame('2027-01-02 10:42:00', $offer->retail_starts_at->toDateTimeString());
        $this->assertSame('2027-07-02 09:42:00', $offer->retail_ends_at->toDateTimeString());

        $this->actingAs($this->owner)
            ->get(route('admin.offers.edit', $offer))
            ->assertOk()
            ->assertSee('value="2027-01-02T12:42"', false)
            ->assertSee('value="2027-07-02T12:42"', false);
    }

    public function test_qa_amber_night_replacement_status_validation_and_pricing_matrix(): void
    {
        $v50 = $this->product->variants()->where('sku', 'QA44-50')->firstOrFail();
        $v100 = $this->product->variants()->where('sku', 'QA44-100')->firstOrFail();
        $v50->update(['retail_discount_bps' => 1000, 'wholesale_discount_bps' => 500]);
        $v100->update(['retail_discount_bps' => 1000, 'wholesale_discount_bps' => 500]);

        $oldOffer = app(OfferService::class)->createOffer($this->owner, [
            'name_ar' => 'العرض القديم',
            'name_en' => 'Old Fixed Offer',
            'name_he' => 'מבצע ישן',
            'collection_type' => 'offer',
            'status' => 'active',
            'placement' => 'offers_only',
            'scope_type' => 'products',
            'product_ids' => [$this->product->id],
            'retail_enabled' => true,
            'retail_method' => 'fixed_price',
            'retail_value' => 2000,
            'retail_with_direct_discount' => false,
            'wholesale_enabled' => true,
            'wholesale_method' => 'fixed_price',
            'wholesale_value' => 1000,
            'wholesale_with_direct_discount' => false,
        ]);

        // Attempt saving overlapping new offer WITHOUT approval -> clear 422 message with count 4
        $this->actingAs($this->owner)
            ->postJson(route('admin.offers.store'), [
                'name_ar' => 'العرض الجديد',
                'name_en' => 'New Offer',
                'name_he' => 'מבצע חדש',
                'collection_type' => 'offer',
                'status' => 'active',
                'placement' => 'home_and_offers',
                'scope_type' => 'products',
                'product_ids' => [$this->product->id],
                'retail_enabled' => '1',
                'retail_method' => 'percentage',
                'retail_amount' => '30',
                'retail_with_direct_discount' => '0',
                'wholesale_enabled' => '1',
                'wholesale_method' => 'percentage',
                'wholesale_amount' => '40',
                'wholesale_with_direct_discount' => '1',
                'f07_contract' => '1',
                'business_timezone' => '1',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('review_replacements')
            ->assertJsonPath('errors.review_replacements.0', __('f07.replacement_required_error', ['count' => 4]));

        // Now save WITH approval
        $this->actingAs($this->owner)
            ->postJson(route('admin.offers.store'), [
                'name_ar' => 'العرض الجديد',
                'name_en' => 'New Offer',
                'name_he' => 'מבצע חדש',
                'collection_type' => 'offer',
                'status' => 'active',
                'placement' => 'home_and_offers',
                'scope_type' => 'products',
                'product_ids' => [$this->product->id],
                'retail_enabled' => '1',
                'retail_method' => 'percentage',
                'retail_amount' => '30',
                'retail_with_direct_discount' => '0',
                'wholesale_enabled' => '1',
                'wholesale_method' => 'percentage',
                'wholesale_amount' => '40',
                'wholesale_with_direct_discount' => '1',
                'review_replacements' => '1',
                'f07_contract' => '1',
                'business_timezone' => '1',
            ])
            ->assertCreated();

        // Old offer must now display as 'fully_replaced' instead of 'active'
        $this->assertSame('fully_replaced', $oldOffer->fresh()->displayStatus());

        // Exact Section 12 financial matrix:
        $pricing = app(PricingService::class);
        $this->assertSame(11200, $pricing->priceVariant($v50->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(16800, $pricing->priceVariant($v100->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(6270, $pricing->priceVariant($v50->fresh(), 'wholesale')['final_price_agorot']);
        $this->assertSame(9975, $pricing->priceVariant($v100->fresh(), 'wholesale')['final_price_agorot']);
        $this->assertSame(19950, $pricing->priceVariant($v100->fresh(), 'wholesale')['final_price_agorot'] * 2);

        // Stop new offer -> reverts to direct discounts, old offer remains replaced
        $newOffer = Offer::latest('id')->firstOrFail();
        app(OfferService::class)->stopOffer($this->owner, $newOffer, $newOffer->version);

        $this->assertSame(14400, $pricing->priceVariant($v50->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(21600, $pricing->priceVariant($v100->fresh(), 'retail')['final_price_agorot']);
        $this->assertSame(10450, $pricing->priceVariant($v50->fresh(), 'wholesale')['final_price_agorot']);
        $this->assertSame(16625, $pricing->priceVariant($v100->fresh(), 'wholesale')['final_price_agorot']);
    }
}
