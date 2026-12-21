<?php

namespace Tests\Feature;

use App\Models\HomeCurationAudit;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\HomePicksService;
use App\Services\HomePriceFilterService;
use App\Services\OfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HomeF08F09F10Test extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::factory()->create([
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::factory()->create([
            'account_type' => 'employee',
            'active' => true,
            'permissions' => $permissions,
        ]);
    }

    private function makeProduct(array $overrides = []): Product
    {
        $suffix = Str::lower(Str::random(6));
        $type = $overrides['product_type'] ?? 'perfume';

        return app(CatalogService::class)->createProduct(array_merge([
            'internal_code' => 'T-'.$suffix,
            'product_type' => $type,
            'perfume_gender' => $type === 'perfume' ? 'men' : null,
            'name_ar' => 'منتج '.$suffix,
            'name_en' => 'Product '.$suffix,
            'name_he' => 'מוצר '.$suffix,
            'slug_ar' => 'ar-'.$suffix,
            'slug_en' => 'en-'.$suffix,
            'slug_he' => 'he-'.$suffix,
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => 'SKU-'.$suffix,
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => '120.00',
                'wholesale_price' => '80.00',
                'is_active' => true,
            ]],
        ], $overrides));
    }

    public function test_legacy_demo_box_displays_one_plain_box_option_in_all_locales(): void
    {
        $box = $this->makeProduct([
            'internal_code' => 'DEMO-BOX-TEST',
            'product_type' => 'gift_box',
            'variants' => [
                ['sku' => 'DEMO-BOX-TEST-V1', 'label_ar' => 'كلاسيك', 'label_en' => 'Classic', 'label_he' => 'קלאסי', 'retail_price' => '129.00', 'wholesale_price' => '90.00', 'is_active' => true],
                ['sku' => 'DEMO-BOX-TEST-V2', 'label_ar' => 'فاخر', 'label_en' => 'Deluxe', 'label_he' => 'יוקרתי', 'retail_price' => '219.00', 'wholesale_price' => '150.00', 'is_active' => true],
            ],
        ]);

        foreach (['ar' => 'صندوق', 'en' => 'Box', 'he' => 'מארז'] as $locale => $label) {
            app()->setLocale($locale);
            $variants = app(CatalogService::class)->presentProduct($box->load('activeVariants'), 'retail')['variants'];
            $this->assertCount(1, $variants);
            $this->assertSame($label, $variants[0]['label']);
            $this->assertSame('129.00', $variants[0]['price']);
        }
    }

    public function test_homepage_section_order_and_picks_curation_flow(): void
    {
        $owner = $this->makeOwner();
        $picks = app(HomePicksService::class);

        $perfume = $this->makeProduct(['name_en' => 'Pick Perfume Alpha', 'product_type' => 'perfume', 'perfume_gender' => 'men']);
        $bakhoor = $this->makeProduct(['name_en' => 'Pick Bakhoor Beta', 'product_type' => 'bakhoor', 'is_featured_home' => true]);
        $box = $this->makeProduct(['name_en' => 'Pick Box Gamma', 'product_type' => 'gift_box', 'is_featured_home' => true]);

        // Add products (idempotent duplicate add should not duplicate)
        $picks->addProduct($owner, $box->id);
        $picks->addProduct($owner, $perfume->id);
        $picks->addProduct($owner, $bakhoor->id);
        $picks->addProduct($owner, $box->id);

        $this->assertDatabaseCount('home_curated_items', 3);

        // Offer on perfume so Offers section renders first
        app(OfferService::class)->createOffer($owner, [
            'name_ar' => 'عرض',
            'name_en' => 'Home Offer',
            'name_he' => 'מבצע',
            'scope_type' => 'products',
            'product_ids' => [$perfume->id],
            'retail_enabled' => true,
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'placement' => 'home_and_offers',
            'status' => 'active',
        ]);

        $this->get('/?lang=en')
            ->assertOk()
            ->assertSeeInOrder([
                'Offers',
                'Black &amp; White Picks',
                'Pick Box Gamma',
                'Pick Perfume Alpha',
                'Pick Bakhoor Beta',
                'Perfumes',
                'Selected gift boxes',
                'Shop by Price',
                'Selected bakhoor',
            ], false);

        // Reorder with stale version returns 409 Conflict
        $this->actingAs($owner)
            ->postJson(route('admin.picks.reorder'), [
                'order' => [$perfume->id, $bakhoor->id, $box->id],
                'version' => 1,
            ])
            ->assertStatus(409);

        $config = $picks->sectionConfig();
        $this->actingAs($owner)
            ->postJson(route('admin.picks.reorder'), [
                'order' => [$perfume->id, $bakhoor->id, $box->id],
                'version' => $config->version,
            ])
            ->assertOk()
            ->assertJsonStructure(['version']);

        // Removing from Picks does not delete the product
        $this->actingAs($owner)
            ->deleteJson(route('admin.picks.destroy', $box->id))
            ->assertOk();

        $this->assertNotNull(Product::find($box->id));
        $this->assertGreaterThanOrEqual(4, HomeCurationAudit::where('section', 'bw_picks')->count());
    }

    public function test_atomic_product_create_with_picks_and_offer_replay_and_permissions(): void
    {
        $owner = $this->makeOwner();
        $employeeNoPicks = $this->makeEmployee(['catalog.manage_products']);

        $this->actingAs($employeeNoPicks)
            ->get(route('admin.picks.index'))
            ->assertForbidden();

        $this->actingAs($employeeNoPicks)
            ->postJson(route('admin.picks.membership', $this->makeProduct()), ['selected' => true])
            ->assertForbidden();

        $command = (string) Str::uuid();
        $payload = [
            'creation_command' => $command,
            'internal_code' => 'ATOMIC-01',
            'product_type' => 'perfume',
            'perfume_gender' => 'women',
            'name_ar' => 'عطر ذري',
            'name_en' => 'Atomic Perfume',
            'name_he' => 'בושם אטומי',
            'slug_ar' => 'atomic-ar',
            'slug_en' => 'atomic-en',
            'slug_he' => 'atomic-he',
            'stock_display_mode' => 'available_label',
            'add_to_picks' => '1',
            'variants' => [[
                'sku' => 'ATOMIC-SKU-1',
                'label_ar' => '50 مل',
                'label_en' => '50 ml',
                'label_he' => '50 מ"ל',
                'retail_price' => '140.00',
                'wholesale_price' => '95.00',
                'is_active' => '1',
            ]],
        ];

        $this->actingAs($owner)->postJson(route('admin.products.store'), $payload)->assertCreated();
        // Replay with same command key must not duplicate product or pick
        $this->actingAs($owner)->postJson(route('admin.products.store'), $payload)->assertCreated();

        $this->assertSame(1, Product::where('internal_code', 'ATOMIC-01')->count());
        $this->assertDatabaseCount('home_curated_items', 1);
    }

    public function test_f09_gender_filtering_and_pagination_are_strict(): void
    {
        $men = $this->makeProduct(['name_en' => 'Strict Men Scent', 'perfume_gender' => 'men']);
        $women = $this->makeProduct(['name_en' => 'Strict Women Scent', 'perfume_gender' => 'women']);
        $unisex = $this->makeProduct(['name_en' => 'Strict Unisex Scent', 'perfume_gender' => 'unisex']);
        $unassigned = $this->makeProduct(['name_en' => 'Unassigned Scent', 'perfume_gender' => null]);

        $this->getJson(route('catalog.home_perfumes', ['gender' => 'men', 'per_page' => 12]))
            ->assertOk()
            ->assertJsonFragment(['gender' => 'men'])
            ->assertSee('Strict Men Scent')
            ->assertDontSee('Strict Women Scent')
            ->assertDontSee('Strict Unisex Scent')
            ->assertDontSee('Unassigned Scent');

        $this->getJson(route('catalog.home_perfumes', ['gender' => 'unisex', 'per_page' => 6]))
            ->assertOk()
            ->assertJsonFragment(['gender' => 'unisex', 'per_page' => 6])
            ->assertSee('Strict Unisex Scent')
            ->assertDontSee('Strict Men Scent')
            ->assertDontSee('Strict Women Scent');

        // Unassigned perfume still appears in ordinary catalog route
        $this->get(route('catalog.perfumes'))
            ->assertOk()
            ->assertSee('Unassigned Scent');
    }

    public function test_f10_shop_by_price_cumulative_strict_thresholds_and_admin_settings(): void
    {
        $owner = $this->makeOwner();
        $priceService = app(HomePriceFilterService::class);
        $filters = $priceService->activeFilters();
        $under150 = $filters->firstWhere('threshold_agorot', 15000);
        $under250 = $filters->firstWhere('threshold_agorot', 25000);

        $p149 = $this->makeProduct([
            'name_en' => 'Price 149.99 Item',
            'variants' => [[
                'sku' => 'P149',
                'label_ar' => '50 مل',
                'label_en' => '50 ml',
                'label_he' => '50 מ"ל',
                'retail_price' => '149.99',
                'wholesale_price' => '100.00',
                'is_active' => true,
            ]],
        ]);
        $p150 = $this->makeProduct([
            'name_en' => 'Price 150.00 Item',
            'variants' => [[
                'sku' => 'P150',
                'label_ar' => '50 مل',
                'label_en' => '50 ml',
                'label_he' => '50 מ"ל',
                'retail_price' => '150.00',
                'wholesale_price' => '100.00',
                'is_active' => true,
            ]],
        ]);

        // Under 150: 149.99 included, 150.00 excluded
        $this->getJson(route('catalog.home_price_products', ['filter_id' => $under150->id, 'per_page' => 12]))
            ->assertOk()
            ->assertSee('Price 149.99 Item')
            ->assertDontSee('Price 150.00 Item');

        // Under 250: both 149.99 and 150.00 included
        $this->getJson(route('catalog.home_price_products', ['filter_id' => $under250->id, 'per_page' => 12]))
            ->assertOk()
            ->assertSee('Price 149.99 Item')
            ->assertSee('Price 150.00 Item');

        // Admin can add a 4th filter, but 5th is rejected
        $config = $priceService->ensureDefaults();
        $this->actingAs($owner)
            ->postJson(route('admin.price-filters.store'), [
                'threshold' => '500',
                'is_active' => '1',
                'version' => $config->version,
            ])
            ->assertCreated();

        $config->refresh();
        $this->actingAs($owner)
            ->postJson(route('admin.price-filters.store'), [
                'threshold' => '700',
                'is_active' => '1',
                'version' => $config->version,
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('home_price_filters', 4);
    }
}
