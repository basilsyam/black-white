<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Fix029ProductImagesTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'FIX029 Owner',
            'username' => 'fix029-owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeProduct(string $sku = 'IMG-001'): Product
    {
        $product = Product::create([
            'product_type' => 'perfume',
            'audience' => 'retail',
            'publication_status' => 'draft',
            'internal_code' => 'PRD-'.Str::upper(Str::random(6)),
            'slug_ar' => 'img-ar-'.Str::random(5),
            'slug_en' => 'img-en-'.Str::random(5),
            'slug_he' => 'img-he-'.Str::random(5),
            'name_ar' => 'عطر صور',
            'name_en' => 'Image Perfume',
            'name_he' => 'בושם תמונה',
            'is_visible' => true,
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'label_ar' => '100 مل',
            'label_en' => '100ml',
            'label_he' => '100 מ"ל',
            'retail_price_agorot' => 15000,
            'stock_quantity' => 10,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return $product;
    }

    public function test_ajax_upload_primary_reorder_delete_and_missing_images_flow(): void
    {
        Storage::fake('public');
        $owner = $this->makeOwner();
        $product = $this->makeProduct('IMG-SKU-99');
        $otherProduct = $this->makeProduct('IMG-OTHER');

        // Product initially appears in missing-images & is searchable by SKU
        $this->actingAs($owner)->get(route('admin.products.missing-images', ['q' => 'IMG-SKU-99']))
            ->assertOk()
            ->assertSee('Image Perfume')
            ->assertSee('IMG-SKU-99');

        // Multi-image AJAX upload
        $cmd = (string) Str::uuid();
        $f1 = UploadedFile::fake()->image('one.png', 600, 600);
        $f2 = UploadedFile::fake()->image('two.png', 600, 600);

        $uploadRes = $this->actingAs($owner)->postJson(route('admin.products.images.store', $product), [
            'upload_command' => $cmd,
            'images' => [$f1, $f2],
        ])->assertCreated();

        $images = $uploadRes->json('images');
        $this->assertCount(2, $images);
        $this->assertTrue($images[0]['is_primary']);
        $this->assertFalse($images[1]['is_primary']);

        // Idempotent retry with same upload_command does not duplicate images
        $this->actingAs($owner)->postJson(route('admin.products.images.store', $product), [
            'upload_command' => $cmd,
            'images' => [$f1, $f2],
        ])->assertCreated();
        $this->assertSame(2, $product->images()->count());

        // Product disappears from missing-images after upload
        $this->actingAs($owner)->get(route('admin.products.missing-images', ['q' => 'IMG-SKU-99']))
            ->assertOk()
            ->assertDontSee('Image Perfume');

        // Set second image as primary
        $this->actingAs($owner)->patchJson(route('admin.products.images.primary', [$product, $images[1]['id']]))
            ->assertNoContent();
        $this->assertTrue((bool) ProductImage::find($images[1]['id'])->is_primary);

        // IDOR check: cannot set primary on image belonging to another product
        $this->actingAs($owner)->patchJson(route('admin.products.images.primary', [$otherProduct, $images[1]['id']]))
            ->assertNotFound();

        // Reorder images
        $this->actingAs($owner)->patchJson(route('admin.products.images.reorder', $product), [
            'order' => [$images[1]['id'], $images[0]['id']],
        ])->assertNoContent();
        $this->assertSame([$images[1]['id'], $images[0]['id']], $product->images()->orderBy('sort_order')->pluck('id')->all());

        // Deleting primary image auto-promotes remaining image
        $del1 = $this->actingAs($owner)->deleteJson(route('admin.images.destroy', $images[1]['id']))
            ->assertOk();
        $this->assertSame($images[0]['id'], $del1->json('primary_id'));
        $this->assertTrue((bool) ProductImage::find($images[0]['id'])->is_primary);

        // Deleting last image returns product to missing-images
        $this->actingAs($owner)->deleteJson(route('admin.images.destroy', $images[0]['id']))
            ->assertOk();
        $this->assertSame(0, $product->images()->count());
        $this->actingAs($owner)->get(route('admin.products.missing-images', ['q' => 'IMG-SKU-99']))
            ->assertOk()
            ->assertSee('IMG-SKU-99');

        // Stock, price, and publication status remain untouched
        $this->assertSame(10, $product->variants()->first()->stock_quantity);
        $this->assertSame('draft', $product->fresh()->publication_status);
    }

    public function test_rejects_pdf_and_enforces_media_permission(): void
    {
        $owner = $this->makeOwner();
        $staff = User::forceCreate([
            'name' => 'No Media Staff',
            'username' => 'no-media-staff',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view'],
        ]);
        $product = $this->makeProduct('IMG-SEC-1');

        $pdf = UploadedFile::fake()->create('malware.pdf', 100, 'application/pdf');
        $this->actingAs($owner)->postJson(route('admin.products.images.store', $product), [
            'images' => [$pdf],
        ])->assertUnprocessable();

        $img = UploadedFile::fake()->image('ok.png', 400, 400);
        $this->actingAs($staff)->postJson(route('admin.products.images.store', $product), [
            'images' => [$img],
        ])->assertForbidden();
    }
}
