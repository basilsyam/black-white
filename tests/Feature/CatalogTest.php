<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_save_keeps_editor_ready_and_list_shows_hebrew(): void
    {
        $this->actingAs($this->makeOwner());
        $this->post(route('admin.brands.store'), [
            'name_en' => 'Dior', 'name_ar' => 'ديور', 'name_he' => 'דיור',
            'sort_order' => 0, 'is_visible' => 1,
        ])->assertRedirect(route('admin.brands.create'));

        $this->get(route('admin.brands.create'))
            ->assertOk()->assertSee(route('admin.brands.index'), false)
            ->assertDontSee('name="internal_code"', false);
        $this->get(route('admin.brands.index'))->assertOk()->assertSee('דיור');
        $this->assertSame(0, Brand::firstOrFail()->sort_order);
    }

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner1',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_'.uniqid(),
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
            'username' => 'merch_'.uniqid(),
            'phone' => '+970599000001',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => $status,
            'active' => $active,
        ]);
    }

    private function productPayload(array $overrides = []): array
    {
        $suffix = uniqid();

        return array_merge([
            'internal_code' => "P-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Perfume {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "perfume-ar-{$suffix}",
            'slug_en' => "perfume-en-{$suffix}",
            'slug_he' => "perfume-he-{$suffix}",
            'description_ar' => 'وصف عربي',
            'description_en' => 'English description',
            'description_he' => 'תיאור בעברית',
            'specifications' => [
                'volume' => '100 ml',
                'concentration' => 'EDP',
                'top_notes' => '',
            ],
            'stock_display_mode' => 'available_label',
            'allow_sold_out_page' => true,
            'variants' => [
                [
                    'sku' => "SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => '199.90',
                    'wholesale_price' => '140.50',
                    'is_active' => '1',
                ],
            ],
        ], $overrides);
    }

    public function test_employee_authorization_enforces_catalog_permissions(): void
    {
        $unprivileged = $this->makeEmployee(['orders.view']);
        $this->actingAs($unprivileged)->get('/admin/products')->assertForbidden();
        $this->actingAs($unprivileged)->get('/admin/brands')->assertForbidden();
        $this->actingAs($unprivileged)->get('/admin/categories')->assertForbidden();

        $catalogManager = $this->makeEmployee(['catalog.manage_products', 'catalog.manage_brands', 'catalog.manage_categories']);
        $this->actingAs($catalogManager)->get('/admin/products')->assertOk();
        $this->actingAs($catalogManager)->get('/admin/brands')->assertOk();
        $this->actingAs($catalogManager)->get('/admin/categories')->assertOk();
    }

    public function test_home_featured_perfumes_respect_publication_and_audience(): void
    {
        $catalog = app(CatalogService::class);
        $catalog->createProduct($this->productPayload([
            'name_en' => 'Featured published perfume',
            'publication_status' => 'published',
            'is_featured_home' => true,
        ]));
        $catalog->createProduct($this->productPayload([
            'name_en' => 'Hidden draft perfume',
            'publication_status' => 'draft',
            'is_featured_home' => true,
        ]));
        $catalog->createProduct($this->productPayload([
            'name_en' => 'Non-featured perfume',
            'publication_status' => 'published',
            'is_featured_home' => false,
        ]));

        $this->get('/?lang=en')->assertOk()
            ->assertSee('Featured published perfume')
            ->assertDontSee('Hidden draft perfume')
            ->assertDontSee('Non-featured perfume')
            ->assertSee('199.90')
            ->assertDontSee('140.50');
    }

    public function test_featured_sections_use_matching_published_product_types(): void
    {
        $catalog = app(CatalogService::class);
        foreach (['perfume' => 'Featured Perfume Test', 'bakhoor' => 'Featured Bakhoor Test', 'gift_box' => 'Featured Gift Test'] as $type => $name) {
            $catalog->createProduct($this->productPayload([
                'name_en' => $name,
                'product_type' => $type,
                'perfume_gender' => $type === 'perfume' ? 'men' : null,
                'publication_status' => 'published',
                'is_featured_home' => true,
            ]));
        }
        $this->get('/?lang=en')->assertOk()
            ->assertSeeInOrder(['Selected perfumes', 'Featured Perfume Test', 'Selected gift boxes', 'Featured Gift Test', 'Selected bakhoor', 'Featured Bakhoor Test'])
            ->assertDontSee('140.50');
    }

    public function test_brand_and_category_auto_fill_blank_locales_slugs_and_internal_codes(): void
    {
        $owner = $this->makeOwner();

        $this->actingAs($owner)->post('/admin/brands', [
            'name_en' => 'Dior',
            'name_ar' => 'ديور',
            'is_visible' => '1',
        ])->assertRedirect();

        $dior = Brand::where('name_en', 'Dior')->firstOrFail();
        $this->assertSame('ديور', $dior->name_ar);
        $this->assertSame('Dior', $dior->name_he);
        $this->assertSame('BR-DIOR', $dior->internal_code);
        $this->assertSame('dior', $dior->slug_en);
        $this->assertSame('dior', $dior->slug_ar);
        $this->assertSame('dior', $dior->slug_he);

        $this->actingAs($owner)->post('/admin/categories', [
            'name_ar' => 'عطور شرقية',
            'is_visible' => '1',
        ])->assertRedirect();

        $cat = Category::where('name_ar', 'عطور شرقية')->firstOrFail();
        $this->assertSame('عطور شرقية', $cat->name_en);
        $this->assertNotEmpty($cat->internal_code);
        $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $cat->slug_en);
        $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $cat->slug_ar);
        $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $cat->slug_he);
    }

    public function test_brand_and_category_crud_archive_and_restore(): void
    {
        $owner = $this->makeOwner();

        $this->actingAs($owner)->post('/admin/brands', [
            'internal_code' => 'BR-01',
            'name_ar' => 'ماركة 1',
            'name_en' => 'Brand 1',
            'name_he' => 'מותג 1',
            'slug_ar' => 'brand-ar-1',
            'slug_en' => 'brand-en-1',
            'slug_he' => 'brand-he-1',
            'is_visible' => '1',
        ])->assertRedirect();

        $brand = Brand::where('internal_code', 'BR-01')->firstOrFail();

        $this->actingAs($owner)->post('/admin/categories', [
            'internal_code' => 'CAT-MEN',
            'name_ar' => 'رجالي',
            'name_en' => 'Men',
            'name_he' => 'גברים',
            'slug_ar' => 'men-ar',
            'slug_en' => 'men-en',
            'slug_he' => 'men-he',
            'is_visible' => '1',
        ])->assertRedirect();

        $category = Category::where('internal_code', 'CAT-MEN')->firstOrFail();

        $this->actingAs($owner)->post("/admin/brands/{$brand->id}/archive")->assertRedirect();
        $this->assertSoftDeleted('brands', ['id' => $brand->id]);

        $this->actingAs($owner)->post("/admin/brands/{$brand->id}/restore")->assertRedirect();
        $this->assertNotSoftDeleted('brands', ['id' => $brand->id]);

        $this->actingAs($owner)->post("/admin/categories/{$category->id}/archive")->assertRedirect();
        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    public function test_product_crud_localization_and_retail_wholesale_isolation(): void
    {
        $owner = $this->makeOwner();
        $payload = $this->productPayload(['seo_title_he' => 'כותרת מוצר', 'seo_description_he' => 'תיאור מוצר']);

        $this->actingAs($owner)->post('/admin/products', $payload)->assertRedirect();
        $product = Product::where('internal_code', $payload['internal_code'])->firstOrFail();
        $variant = $product->variants()->firstOrFail();

        $this->assertSame(19990, $variant->retail_price_agorot);
        $this->assertSame(14050, $variant->wholesale_price_agorot);
        $this->assertArrayNotHasKey('top_notes', $product->visibleSpecifications());

        // Unpublished product is hidden from storefront
        $this->get("/catalog/products/{$product->id}")->assertNotFound();

        // Publish product
        $this->actingAs($owner)->patch("/admin/products/{$product->id}/publish", [
            'publication_status' => 'published',
        ])->assertRedirect();

        // Guest sees retail price only, never wholesale
        auth()->logout();
        $guestResponse = $this->getJson("/catalog/products/{$product->id}");
        $guestResponse->assertOk()
            ->assertJsonPath('audience', 'retail')
            ->assertJsonPath('product.variants.0.price', '199.90');
        $this->assertStringNotContainsString('140.50', $guestResponse->getContent());
        $this->assertStringNotContainsString('wholesale_price', $guestResponse->getContent());

        // Pending, rejected, and disabled merchants also see retail only
        foreach ([['pending', true], ['rejected', true], ['approved', false]] as [$status, $active]) {
            $merchant = $this->makeMerchant($status, $active);
            $res = $this->actingAs($merchant)->getJson("/catalog/products/{$product->id}");
            $res->assertOk()->assertJsonPath('audience', 'retail')->assertJsonPath('product.variants.0.price', '199.90');
            $this->assertStringNotContainsString('140.50', $res->getContent());
        }

        // Active approved merchant sees wholesale price
        $approved = $this->makeMerchant('approved', true);
        $this->actingAs($approved)->getJson("/catalog/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('audience', 'wholesale')
            ->assertJsonPath('product.variants.0.price', '140.50');

        $page = $this->get("/catalog/products/{$product->id}?lang=he")->assertOk()
            ->assertSee('lang="he" dir="rtl"', false)
            ->assertSee('hreflang="en"', false)
            ->assertSee('content="כותרת מוצר"', false)
            ->assertSee('name="description" content="תיאור מוצר"', false);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $match);
        $this->assertSame('199.90', json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['offers']['price']);

        // Storefront localization switches displayed content
        $this->post('/locale', ['locale' => 'en']);
        $this->getJson("/catalog/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('product.name', $payload['name_en']);
    }

    public function test_product_duplication_creates_draft_with_zero_stock_and_new_identifiers(): void
    {
        $owner = $this->makeOwner();
        $catalog = app(CatalogService::class);
        $inventory = app(InventoryService::class);

        $product = $catalog->createProduct($this->productPayload());
        $variant = $product->variants->first();
        $inventory->adjust($owner, $variant, 'addition', 15, 'Initial stock');

        $copy = $catalog->duplicateProduct($product);

        $this->assertSame('draft', $copy->publication_status);
        $this->assertNotSame($product->internal_code, $copy->internal_code);
        $this->assertNotSame($variant->sku, $copy->variants->first()->sku);
        $this->assertSame(0, $copy->variants->first()->stock_quantity);
        $this->assertSame(0, $copy->variants->first()->movements()->count());
    }

    public function test_sold_out_coming_soon_and_new_arrival_expiration_states(): void
    {
        $owner = $this->makeOwner();
        $catalog = app(CatalogService::class);
        $inventory = app(InventoryService::class);

        $soldOut = $catalog->createProduct($this->productPayload([
            'publication_status' => 'published',
            'published_at' => now()->subDay(),
            'hide_when_sold_out' => true,
            'allow_sold_out_page' => true,
        ]));

        $similar = $catalog->createProduct($this->productPayload([
            'publication_status' => 'published',
            'published_at' => now()->subDay(),
        ]));
        $inventory->adjust($owner, $similar->variants->first(), 'addition', 5, 'Stock');

        // Sold out product hidden from listing, but page accessible with recommendations
        $listing = $this->getJson('/catalog');
        $listing->assertOk();
        $ids = collect($listing->json('products.data'))->pluck('id')->all();
        $this->assertNotContains($soldOut->id, $ids);
        $this->assertContains($similar->id, $ids);

        $this->getJson("/catalog/products/{$soldOut->id}")
            ->assertOk()
            ->assertJsonPath('product.availability', 'sold_out')
            ->assertJsonPath('recommendations.0.id', $similar->id);

        // Coming soon transitions to available when stock is added
        $comingSoon = $catalog->createProduct($this->productPayload([
            'publication_status' => 'published',
            'published_at' => now()->subDay(),
            'is_coming_soon' => true,
        ]));
        $this->assertSame('coming_soon', $comingSoon->availabilityState());
        $inventory->adjust($owner, $comingSoon->variants->first(), 'addition', 3, 'Arrived');
        $this->assertSame('available', $comingSoon->fresh()->availabilityState());

        // New arrival expiration removes NEW badge
        $expiredNew = $catalog->createProduct($this->productPayload([
            'publication_status' => 'published',
            'published_at' => now()->subDay(),
            'is_new_arrival' => true,
            'new_arrival_until' => now()->subMinute(),
        ]));
        $this->assertFalse($expiredNew->isNewArrivalActive());
    }

    public function test_availability_state_uses_loaded_active_variants_without_a_query(): void
    {
        $owner = $this->makeOwner();
        $product = app(CatalogService::class)->createProduct($this->productPayload());
        app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', 3, 'Initial stock');

        $product->load('activeVariants');
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->assertSame('available', $product->availabilityState());
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_stale_product_update_returns_409_conflict(): void
    {
        $owner = $this->makeOwner();
        $catalog = app(CatalogService::class);
        $product = $catalog->createProduct($this->productPayload());

        $this->actingAs($owner)->patch("/admin/products/{$product->id}", [
            'internal_code' => $product->internal_code,
            'product_type' => $product->product_type,
            'name_ar' => $product->name_ar,
            'name_en' => 'Updated Name',
            'name_he' => $product->name_he,
            'slug_ar' => $product->slug_ar,
            'slug_en' => $product->slug_en,
            'slug_he' => $product->slug_he,
            'stock_display_mode' => 'available_label',
            'version' => 999,
        ])->assertStatus(409);
    }
}
