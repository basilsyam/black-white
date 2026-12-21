<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaBannersSearchTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_mbs_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_mbs_'.uniqid(),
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
            'username' => 'merch_mbs_'.uniqid(),
            'phone' => '+970599000002',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => $status,
            'active' => $active,
        ]);
    }

    private function makeProduct(array $overrides = []): Product
    {
        $suffix = uniqid();

        return app(CatalogService::class)->createProduct(array_merge([
            'internal_code' => "MBS-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عود ملكي {$suffix}",
            'name_en' => "Royal Oud {$suffix}",
            'name_he' => "עוד מלכותי {$suffix}",
            'slug_ar' => "oud-ar-{$suffix}",
            'slug_en' => "oud-en-{$suffix}",
            'slug_he' => "oud-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "MBS-SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => '250.00',
                    'wholesale_price' => '175.00',
                    'is_active' => true,
                ],
            ],
        ], $overrides));
    }

    private function fakePngUpload(string $name = 'photo.png', int $width = 1600, int $height = 1200): UploadedFile
    {
        $img = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($img, 120, 80, 40);
        imagefilledrectangle($img, 0, 0, $width, $height, $color);
        $tmp = tempnam(sys_get_temp_dir(), 'img');
        imagepng($img, $tmp);
        imagedestroy($img);

        return new UploadedFile($tmp, $name, 'image/png', null, true);
    }

    public function test_product_multiple_images_optimization_ordering_primary_replace_and_shared_reference_protection(): void
    {
        Storage::fake('public');
        $owner = $this->makeOwner();
        $product = $this->makeProduct();

        // Reject unsafe SVG upload
        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg><script>alert(1)</script></svg>');
        $this->actingAs($owner)->post("/admin/products/{$product->id}/images", [
            'images' => [$svg],
        ])->assertSessionHasErrors('images.0');

        // Upload 2 valid images
        $this->actingAs($owner)->post("/admin/products/{$product->id}/images", [
            'images' => [$this->fakePngUpload('a.png', 1600, 1200), $this->fakePngUpload('b.png', 600, 600)],
            'alt_ar' => 'صورة عطر',
            'alt_en' => 'Perfume photo',
        ])->assertRedirect();

        $images = $product->images()->orderBy('sort_order')->get();
        $this->assertCount(2, $images);
        $this->assertTrue($images[0]->is_primary);
        $this->assertFalse($images[1]->is_primary);

        // Verify responsive variants and no upscaling on 600px image
        $asset1 = $images[0]->mediaAsset;
        $asset2 = $images[1]->mediaAsset;
        $this->assertSame(400, $asset1->variants['card']['width']);
        $this->assertSame(800, $asset1->variants['detail']['width']);
        $this->assertSame(1400, $asset1->variants['gallery']['width']);
        $this->assertSame(600, $asset2->variants['gallery']['width']);
        Storage::disk('public')->assertExists($asset1->variants['card']['path']);
        $this->assertSame('/storage/'.$asset1->variants['card']['path'], $asset1->url('card'));

        // Set second image as primary & reorder
        $this->actingAs($owner)->patch("/admin/products/{$product->id}/images/{$images[1]->id}/primary")->assertRedirect();
        $this->assertTrue($images[1]->fresh()->is_primary);
        $this->assertFalse($images[0]->fresh()->is_primary);

        $this->actingAs($owner)->patch("/admin/products/{$product->id}/images/reorder", [
            'order' => [$images[1]->id, $images[0]->id],
        ])->assertRedirect();
        $this->assertSame(0, $images[1]->fresh()->sort_order);

        // Duplicate product shares media_asset_id; deleting copy image must keep original file
        $copy = app(CatalogService::class)->duplicateProduct($product);
        $copyImage = $copy->images()->where('media_asset_id', $images[0]->media_asset_id)->firstOrFail();
        $sharedAssetId = $copyImage->media_asset_id;

        $this->actingAs($owner)->delete("/admin/images/{$copyImage->id}")->assertRedirect();
        $this->assertNotNull(MediaAsset::find($sharedAssetId));
        Storage::disk('public')->assertExists(MediaAsset::find($sharedAssetId)->variants['card']['path']);

        // Replace image on original product (now unreferenced by copy)
        $oldAssetId = $images[0]->media_asset_id;
        $this->actingAs($owner)->post("/admin/images/{$images[0]->id}/replace", [
            'image' => $this->fakePngUpload('replacement.png', 1000, 1000),
        ])->assertRedirect();
        $this->assertNotSame($oldAssetId, $images[0]->fresh()->media_asset_id);
        $this->assertNull(MediaAsset::find($oldAssetId));
    }

    public function test_unauthorized_media_banner_and_suggestion_requests_return_403(): void
    {
        $unprivileged = $this->makeEmployee(['orders.view']);
        $product = $this->makeProduct();

        $this->actingAs($unprivileged)->post("/admin/products/{$product->id}/images", [
            'images' => [$this->fakePngUpload()],
        ])->assertForbidden();

        $this->actingAs($unprivileged)->get('/admin/banners')->assertForbidden();
        $this->actingAs($unprivileged)->get('/admin/search-suggestions')->assertForbidden();
    }

    public function test_banner_crud_scheduling_safe_url_and_empty_banner_area(): void
    {
        Storage::fake('public');
        $owner = $this->makeOwner();

        // The existing video hero remains visible without an extra fallback section.
        $this->get('/')->assertOk()->assertSee('f01-hero-title')->assertDontSee('hero-fallback');

        // Reject unsafe javascript: URL
        $this->actingAs($owner)->post('/admin/banners', [
            'desktop_image' => $this->fakePngUpload('desk.png', 1600, 600),
            'destination_type' => 'url',
            'destination_value' => 'javascript:alert(1)',
            'is_active' => '1',
        ])->assertSessionHasErrors('destination_value');

        // Create active scheduled banner and future inactive banner
        $this->actingAs($owner)->post('/admin/banners', [
            'desktop_image' => $this->fakePngUpload('desk1.png', 1600, 600),
            'mobile_image' => $this->fakePngUpload('mob1.png', 800, 600),
            'title_ar' => 'بانر نشط',
            'title_en' => 'Active Banner',
            'title_he' => 'באנר פעיל',
            'destination_type' => 'collection',
            'destination_value' => 'perfumes',
            'is_active' => '1',
            'starts_at' => now()->subHour()->toDateTimeString(),
            'ends_at' => now()->addHour()->toDateTimeString(),
        ])->assertRedirect();

        $this->actingAs($owner)->post('/admin/banners', [
            'desktop_image' => $this->fakePngUpload('desk2.png', 1600, 600),
            'title_ar' => 'بانر مستقبلي',
            'destination_type' => 'none',
            'is_active' => '1',
            'starts_at' => now()->addDay()->toDateTimeString(),
        ])->assertRedirect();

        $this->post('/locale', ['locale' => 'ar']);
        $home = $this->get('/');
        $home->assertOk()->assertSee('بانر نشط')->assertDontSee('بانر مستقبلي');
        $this->assertSame(1, Banner::currentlyActive()->count());
    }

    public function test_manual_search_suggestions_localized_search_and_wholesale_isolation(): void
    {
        $owner = $this->makeOwner();
        $published = $this->makeProduct(['name_ar' => 'عود فاخر', 'name_en' => 'Luxury Oud']);
        $draft = $this->makeProduct(['name_ar' => 'عود مسودة', 'name_en' => 'Draft Oud', 'publication_status' => 'draft']);
        app(InventoryService::class)->adjust($owner, $published->variants->first(), 'addition', 5, 'Stock');

        $this->actingAs($owner)->post('/admin/search-suggestions', [
            'term_ar' => 'عود',
            'term_en' => 'Oud',
            'term_he' => 'עוד',
            'target_type' => 'keyword',
            'is_active' => '1',
        ])->assertRedirect();

        $this->actingAs($owner)->post('/admin/search-suggestions', [
            'term_ar' => 'منتج مخفي',
            'term_en' => 'Hidden',
            'term_he' => 'מוסתר',
            'target_type' => 'product',
            'target_id' => $draft->id,
            'is_active' => '1',
        ])->assertRedirect();

        auth()->logout();
        $this->post('/locale', ['locale' => 'ar']);

        $suggestionsRes = $this->getJson('/search/suggestions')->assertOk();
        $this->assertCount(1, $suggestionsRes->json('suggestions'));
        $this->assertSame('عود', $suggestionsRes->json('suggestions.0.term'));

        // Arabic normalization (أود / عود) & guest retail isolation
        $guestSearch = $this->getJson('/search/autocomplete?q=عود')->assertOk();
        $guestSearch->assertJsonPath('audience', 'retail')
            ->assertJsonPath('results.products.0.id', $published->id)
            ->assertJsonPath('results.products.0.price', '250.00');
        $this->assertStringNotContainsString('175.00', $guestSearch->getContent());
        $this->assertStringNotContainsString('Draft Oud', $guestSearch->getContent());

        // Approved active merchant sees wholesale price in autocomplete
        $merchant = $this->makeMerchant('approved', true);
        $this->actingAs($merchant)->getJson('/search/autocomplete?q=عود')
            ->assertOk()
            ->assertJsonPath('audience', 'wholesale')
            ->assertJsonPath('results.products.0.price', '175.00');

        // Price filter uses authorized audience price
        $this->actingAs($merchant)->getJson('/catalog?max_price=200')
            ->assertOk()
            ->assertJsonCount(1, 'products.data');

        auth()->logout();
        $this->getJson('/catalog?max_price=200')
            ->assertOk()
            ->assertJsonCount(0, 'products.data');
    }
}
