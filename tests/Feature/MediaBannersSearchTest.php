<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\SearchSuggestion;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function test_create_replay_and_retry_after_invalid_upload_use_one_product(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);
        $this->actingAs($this->makeOwner());
        $payload = [
            'creation_command' => (string) Str::uuid(),
            'name_en' => 'Retry image',
            'product_type' => 'perfume',
            'stock_display_mode' => 'available_label',
            'variants' => [
                ['label_en' => '50 ml', 'retail_price' => '100', 'wholesale_price' => '80', 'stock_quantity' => 5],
                ['label_en' => '100 ml', 'retail_price' => '180', 'wholesale_price' => '150', 'stock_quantity' => 7],
            ],
        ];
        $id = $this->postJson('/admin/products', $payload)->assertCreated()->json('product.id');
        $url = "/admin/products/{$id}/images";
        $this->post($url, ['images' => [UploadedFile::fake()->createWithContent('bad.jpg', 'bad')]],
            ['Accept' => 'application/json'])->assertUnprocessable();
        $this->postJson('/admin/products', $payload)->assertCreated()->assertJsonPath('product.id', $id);
        $this->post($url, ['images' => [$this->fakePngUpload('retry.png', 320, 200)]],
            ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(1, 'images');
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 2);
        $this->assertSame(1, Product::findOrFail($id)->images()->count());
        $this->postJson('/admin/products', array_replace($payload, ['name_en' => 'Other']))->assertConflict();
    }

    public function test_failed_second_image_leaves_no_partial_batch_or_files(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);
        $product = $this->makeProduct();
        $this->actingAs($this->makeOwner())->post("/admin/products/{$product->id}/images", [
            'images' => [
                $this->fakePngUpload('small.png', 320, 200),
                $this->fakePngUpload('wide.png', 5001, 10),
            ],
        ])->assertSessionHasErrors();

        $this->assertSame(0, $product->images()->count());
        $this->assertSame([], Storage::disk('public')->allFiles("products/{$product->id}"));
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

        // The rendered admin page must expose exactly one primary image and no raw Blade syntax.
        $page = $this->get("/admin/products/{$product->id}")->assertOk();
        $page->assertDontSee('@hidden', false)->assertDontSee('-&gt;is_primary', false);
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $visibleBadges = $xpath->query('//ul[@data-admin-media-order]//*[@data-primary-badge and not(@hidden)]');
        $visibleActions = $xpath->query('//ul[@data-admin-media-order]//form[@data-media-primary-form and not(@hidden)]');
        $this->assertCount(1, $visibleBadges);
        $this->assertCount(1, $visibleActions);
        $this->assertSame((string) $images[0]->id, $xpath->evaluate('string(ancestor::li/@data-image-id)', $visibleBadges->item(0)));
        $this->assertSame((string) $images[1]->id, $xpath->evaluate('string(ancestor::li/@data-image-id)', $visibleActions->item(0)));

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

    public function test_image_upload_idempotency_prevents_duplicates_and_rejects_conflicting_payload(): void
    {
        Storage::fake('public');
        $owner = $this->makeOwner();
        $unauthorized = $this->makeEmployee(['orders.view']);
        $product = $this->makeProduct();
        $command = (string) Str::uuid();
        $file = $this->fakePngUpload('same.png', 320, 240);

        $this->actingAs($unauthorized)->postJson("/admin/products/{$product->id}/images", [
            'upload_command' => $command,
            'images' => [$file],
        ])->assertForbidden();

        $first = $this->actingAs($owner)->postJson("/admin/products/{$product->id}/images", [
            'upload_command' => $command,
            'images' => [$file],
            'alt_en' => 'Bottle Front',
        ])->assertCreated();
        $firstImageId = $first->json('images.0.id');

        // Replay with identical command key and file returns same image without duplicating
        $second = $this->actingAs($owner)->postJson("/admin/products/{$product->id}/images", [
            'upload_command' => $command,
            'images' => [$file],
            'alt_en' => 'Bottle Front',
        ])->assertCreated();
        $this->assertSame($firstImageId, $second->json('images.0.id'));
        $this->assertSame(1, $product->images()->count());

        // Reusing same command key with different alt/payload returns 409 Conflict
        $this->actingAs($owner)->postJson("/admin/products/{$product->id}/images", [
            'upload_command' => $command,
            'images' => [$file],
            'alt_en' => 'Different Alt',
        ])->assertStatus(409);
        $this->assertSame(1, $product->images()->count());

        // Intentional new independent upload with a new command key succeeds
        $newCommand = (string) Str::uuid();
        $this->actingAs($owner)->postJson("/admin/products/{$product->id}/images", [
            'upload_command' => $newCommand,
            'images' => [$file],
            'alt_en' => 'Bottle Front',
        ])->assertCreated();
        $this->assertSame(2, $product->images()->count());
    }

    public function test_unauthorized_media_banner_and_suggestion_requests_return_403(): void
    {
        $unprivileged = $this->makeEmployee(['orders.view']);
        $product = $this->makeProduct();

        $this->actingAs($unprivileged)->post("/admin/products/{$product->id}/images", [
            'images' => [$this->fakePngUpload()],
        ])->assertForbidden();

        $this->actingAs($unprivileged)->get('/admin/search-suggestions')->assertForbidden();
        $this->getJson('/admin/search-suggestions/targets?type=product&q=oud')->assertForbidden();
        $this->get('/')->assertOk()->assertSee('f01-hero-title')->assertDontSee('hero-fallback');
    }

    public function test_suggestion_target_picker_and_server_validation_use_visible_items_and_automatic_order(): void
    {
        $owner = $this->makeOwner();
        $visible = $this->makeProduct(['name_ar' => 'عطر تجريبي', 'name_en' => 'Sample Perfume', 'name_he' => 'בושם לדוגמה']);
        $draft = $this->makeProduct(['name_en' => 'Draft Perfume', 'publication_status' => 'draft']);
        $this->actingAs($owner);

        $this->getJson('/admin/search-suggestions/targets?type=product&q=Perfume')
            ->assertOk()
            ->assertJsonCount(1, 'targets')
            ->assertJsonPath('targets.0.id', $visible->id)
            ->assertJsonPath('targets.0.term_ar', 'عطر تجريبي');

        $terms = ['term_ar' => 'عطر تجريبي', 'term_en' => 'Sample Perfume', 'term_he' => 'בושם לדוגמה'];
        $this->postJson('/admin/search-suggestions', $terms + ['target_type' => 'product'])
            ->assertUnprocessable()->assertJsonValidationErrors('target_id');
        $this->postJson('/admin/search-suggestions', $terms + ['target_type' => 'product', 'target_id' => $draft->id])
            ->assertUnprocessable()->assertJsonValidationErrors('target_id');
        $this->postJson('/admin/search-suggestions', $terms + ['target_type' => 'product', 'target_id' => $visible->id])
            ->assertCreated()->assertJsonPath('suggestion.sort_order', 0);
        $this->postJson('/admin/search-suggestions', $terms + ['target_type' => 'keyword', 'target_id' => $draft->id])
            ->assertCreated()->assertJsonPath('suggestion.target_id', null)
            ->assertJsonPath('suggestion.sort_order', -1);
        $this->assertSame(2, SearchSuggestion::count());

        foreach (['ar', 'en', 'he'] as $locale) {
            $this->withSession(['locale' => $locale])->get('/admin/search-suggestions')
                ->assertOk()->assertSee(__('catalog.suggestions.types.product'));
        }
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
        ])->assertSessionHasErrors('target_id');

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
