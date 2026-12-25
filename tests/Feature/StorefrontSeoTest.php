<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_canonical_info_locales_and_robots_use_configured_domain(): void
    {
        config(['app.url' => 'https://store.example.test']);

        $home = $this->get('/?lang=en')->assertOk()
            ->assertSee('rel="canonical" href="https://store.example.test/?lang=en"', false)
            ->assertSee('<meta name="robots" content="index, follow">', false)
            ->assertSee('<meta name="description" content="', false)
            ->assertSee('<meta property="og:image" content="https://store.example.test/pwa-512.png">', false)
            ->assertSee('https://bw-boutique.com/');

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $home->getContent(), $homeLd);
        $this->assertNotEmpty($homeLd);
        $decodedHome = json_decode($homeLd[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('https://schema.org', $decodedHome['@context']);
        $this->assertSame('Organization', $decodedHome['@graph'][0]['@type']);
        $this->assertSame('WebSite', $decodedHome['@graph'][1]['@type']);

        // Info pages honor ?lang= and emit reciprocal hreflang links.
        $this->get('/info/about?lang=en')->assertOk()
            ->assertSee('lang="en" dir="ltr"', false)
            ->assertSee('rel="canonical" href="https://store.example.test/info/about?lang=en"', false)
            ->assertSee('hreflang="ar" href="https://store.example.test/info/about?lang=ar"', false)
            ->assertSee('hreflang="he" href="https://store.example.test/info/about?lang=he"', false)
            ->assertSee('About us');

        // Private and checkout pages emit noindex, nofollow.
        foreach (['/login', '/cart', '/checkout', '/orders/track'] as $privatePath) {
            $this->get($privatePath)->assertOk()->assertSee('noindex, nofollow');
        }

        // Duplicate filters and internal search emit noindex, follow without hreflang bloat.
        $this->get('/catalog?q=oud&lang=en')->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('rel="alternate" hreflang=', false);
        $this->get('/catalog?min_price=10&max_price=500&lang=en')->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);

        // Admin views also emit noindex, nofollow.
        $owner = User::forceCreate([
            'name' => 'SEO Owner',
            'username' => 'seo_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $this->actingAs($owner)->get('/admin/dashboard')->assertOk()->assertSee('noindex, nofollow');

        $this->get('/robots.txt')->assertOk()
            ->assertSee('https://store.example.test/sitemap.xml')
            ->assertSee('Disallow: /search')
            ->assertSee('Disallow: /checkout');
    }

    public function test_sitemap_xml_validates_and_excludes_draft_archived_and_private_urls(): void
    {
        config(['app.url' => 'https://store.example.test']);
        $owner = User::forceCreate([
            'name' => 'Catalog Owner',
            'username' => 'seo_cat_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        $brand = Brand::create([
            'internal_code' => 'SEO-BRAND',
            'name_ar' => 'علامة أصلية',
            'name_en' => 'Signature Brand',
            'name_he' => 'מותג מקורי',
            'slug_ar' => 'sig-ar',
            'slug_en' => 'sig-en',
            'slug_he' => 'sig-he',
            'seo_title_en' => 'Signature Brand Perfumes',
            'seo_description_en' => 'Authentic curated fragrances by Signature Brand.',
            'is_visible' => true,
        ]);
        $hiddenBrand = Brand::create([
            'internal_code' => 'SEO-HIDDEN-B',
            'name_ar' => 'مخفي',
            'name_en' => 'Hidden Brand',
            'name_he' => 'נסתר',
            'slug_ar' => 'hid-b-ar',
            'slug_en' => 'hid-b-en',
            'slug_he' => 'hid-b-he',
            'is_visible' => false,
        ]);
        $category = Category::create([
            'internal_code' => 'SEO-CAT',
            'name_ar' => 'عود فاخر',
            'name_en' => 'Luxury Oud',
            'name_he' => 'עוד יוקרתי',
            'slug_ar' => 'oud-cat-ar',
            'slug_en' => 'oud-cat-en',
            'slug_he' => 'oud-cat-he',
            'is_visible' => true,
        ]);

        $catalog = app(CatalogService::class);
        $published = $catalog->createProduct([
            'internal_code' => 'SEO-PUB-1',
            'brand_id' => $brand->id,
            'category_ids' => [$category->id],
            'product_type' => 'perfume',
            'name_ar' => 'عطر منشور',
            'name_en' => 'Published Scent',
            'name_he' => 'בושם מפורסם',
            'slug_ar' => 'pub-ar',
            'slug_en' => 'pub-en',
            'slug_he' => 'pub-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'allow_sold_out_page' => true,
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => 'SEO-PUB-SKU',
                'label_ar' => '100 ml',
                'label_en' => '100 ml',
                'label_he' => '100 ml',
                'retail_price' => '220.00',
                'wholesale_price' => '150.00',
                'is_active' => true,
            ]],
        ]);
        app(InventoryService::class)->adjust($owner, $published->variants->first(), 'addition', 5, 'Stock');

        $draft = $catalog->createProduct([
            'internal_code' => 'SEO-DRAFT-1',
            'product_type' => 'perfume',
            'name_ar' => 'مسودة',
            'name_en' => 'Draft Scent',
            'name_he' => 'טיוטה',
            'slug_ar' => 'draft-slug-ar',
            'slug_en' => 'draft-slug-en',
            'slug_he' => 'draft-slug-he',
            'publication_status' => 'draft',
            'allow_sold_out_page' => true,
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => 'SEO-DRAFT-SKU',
                'label_ar' => '50 ml',
                'label_en' => '50 ml',
                'label_he' => '50 ml',
                'retail_price' => '100.00',
                'wholesale_price' => '60.00',
                'is_active' => true,
            ]],
        ]);

        $archived = $catalog->createProduct([
            'internal_code' => 'SEO-ARCH-1',
            'product_type' => 'bakhoor',
            'name_ar' => 'مؤرشف',
            'name_en' => 'Archived Incense',
            'name_he' => 'בארכיון',
            'slug_ar' => 'arch-slug-ar',
            'slug_en' => 'arch-slug-en',
            'slug_he' => 'arch-slug-he',
            'publication_status' => 'published',
            'published_at' => now()->subDay(),
            'allow_sold_out_page' => true,
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => 'SEO-ARCH-SKU',
                'label_ar' => '50 g',
                'label_en' => '50 g',
                'label_he' => '50 גרם',
                'retail_price' => '90.00',
                'wholesale_price' => '50.00',
                'is_active' => true,
            ]],
        ]);
        $archived->delete();

        $xml = $this->get('/sitemap.xml')->assertOk()->streamedContent();
        $doc = new \DOMDocument;
        $this->assertTrue($doc->loadXML($xml), 'Generated sitemap.xml is not valid XML.');

        $this->assertStringContainsString("https://store.example.test/catalog/products/{$published->id}?lang=ar", $xml);
        $this->assertStringContainsString("https://store.example.test/catalog/products/{$published->id}?lang=en", $xml);
        $this->assertStringContainsString("https://store.example.test/catalog/products/{$published->id}?lang=he", $xml);
        $this->assertStringContainsString("https://store.example.test/catalog?brands%5B0%5D={$brand->id}&amp;lang=en", $xml);
        $this->assertStringContainsString("https://store.example.test/catalog?category_id={$category->id}&amp;lang=he", $xml);
        $this->assertStringNotContainsString('/catalog/brands?', $xml);
        $this->assertStringNotContainsString("/catalog/brands/{$brand->id}", $xml);
        $this->assertStringNotContainsString("brands%5B0%5D={$hiddenBrand->id}", $xml);
        $this->assertStringNotContainsString("/catalog/products/{$draft->id}", $xml);
        $this->assertStringNotContainsString("/catalog/products/{$archived->id}", $xml);
        $this->assertStringNotContainsString('/checkout', $xml);
        $this->assertStringNotContainsString('/cart', $xml);
        $this->assertStringNotContainsString('/admin', $xml);

        // Single-brand & brand redirect check
        $this->get("/catalog/brands/{$brand->id}?lang=en")
            ->assertStatus(301)
            ->assertRedirect("/catalog?brands%5B0%5D={$brand->id}&lang=en");
        $this->get("/catalog?brands[]={$brand->id}&lang=en")
            ->assertOk()
            ->assertSee('<title>Signature Brand Perfumes |', false)
            ->assertSee('Authentic curated fragrances by Signature Brand.');

        // Unpublished/archived slugs must return 404 (not redirect).
        $this->get('/catalog/products/slug/draft-slug-en')->assertNotFound();
        $this->get('/catalog/products/slug/arch-slug-en')->assertNotFound();
    }

    public function test_structured_data_retail_offer_wholesale_isolation_social_meta_and_slug_redirect(): void
    {
        config(['app.url' => 'https://store.example.test']);
        $suffix = uniqid();
        $owner = User::forceCreate([
            'name' => 'Media Owner',
            'username' => 'seo_media_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "SEO-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => 'Dior Sauvage',
            'name_en' => 'Dior Sauvage',
            'name_he' => 'Dior Sauvage',
            'slug_ar' => "seo-ar-{$suffix}",
            'slug_en' => "seo-en-{$suffix}",
            'slug_he' => "seo-he-{$suffix}",
            'description_en' => 'Fresh aromatic fragrance bottle.',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "SEO-SKU-{$suffix}",
                'label_ar' => '100 ml',
                'label_en' => '100 ml',
                'label_he' => '100 ml',
                'retail_price' => '100.00',
                'wholesale_price' => '70.00',
                'is_active' => true,
            ]],
        ]);
        app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', 4, 'Stock');

        $asset = MediaAsset::create([
            'disk' => 'public',
            'original_filename' => 'sauvage.webp',
            'mime_type' => 'image/webp',
            'size_bytes' => 20480,
            'width' => 1400,
            'height' => 1400,
            'variants' => [
                'card' => ['path' => 'products/sauvage-card.webp', 'width' => 400, 'height' => 400],
                'detail' => ['path' => 'products/sauvage-detail.webp', 'width' => 800, 'height' => 800],
                'gallery' => ['path' => 'products/sauvage-gallery.webp', 'width' => 1400, 'height' => 1400],
            ],
            'checksum' => hash('sha256', 'sauvage-webp'),
            'uploaded_by' => $owner->id,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'media_asset_id' => $asset->id,
            'path' => 'products/sauvage-detail.webp',
            'width' => 800,
            'height' => 800,
            'alt_en' => 'Dior Sauvage bottle',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        // Guest sees absolute OG tags, dimensions, and retail JSON-LD offer.
        $guestPage = $this->get("/catalog/products/{$product->id}?lang=en")
            ->assertOk()
            ->assertSee('property="og:type" content="product"', false)
            ->assertSee('property="og:image" content="https://store.example.test/storage/products/sauvage-gallery.webp"', false)
            ->assertSee('property="og:image:width" content="1400"', false)
            ->assertSee('property="og:image:height" content="1400"', false)
            ->assertSee('name="twitter:card" content="summary_large_image"', false)
            ->assertSee('data-share-url="https://store.example.test/catalog/products/'.$product->id.'?lang=en"', false)
            ->assertSee('"@type":"Product"', false)
            ->assertSee('"@type":"Offer"', false)
            ->assertSee('"price":"100.00"', false)
            ->assertDontSee('"price":"70.00"', false)
            ->assertSee('<bdi dir="auto">Dior Sauvage</bdi>', false);

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $guestPage->getContent(), $guestLd);
        $decodedProduct = json_decode($guestLd[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('https://store.example.test/storage/products/sauvage-gallery.webp', $decodedProduct['image']);
        $this->assertSame('https://schema.org/InStock', $decodedProduct['offers']['availability']);
        $this->assertSame("SEO-SKU-{$suffix}", $decodedProduct['sku']);
        $this->assertArrayNotHasKey('aggregateRating', $decodedProduct);

        // Even when an approved wholesale merchant visits the product page, JSON-LD keeps retail pricing only!
        $merchant = User::forceCreate([
            'name' => 'Approved Merchant',
            'username' => 'seo_merch_'.uniqid(),
            'phone' => '+970599887766',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => 'approved',
            'active' => true,
        ]);
        $merchantPage = $this->actingAs($merchant)->get("/catalog/products/{$product->id}?lang=en")->assertOk();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $merchantPage->getContent(), $merchantLd);
        $decodedMerchantLd = json_decode($merchantLd[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('100.00', $decodedMerchantLd['offers']['price']);
        $this->assertStringNotContainsString('70.00', $merchantLd[1]);

        // Reciprocal hreflang omits unavailable locale names.
        $partialProduct = Product::forceCreate([
            'internal_code' => "PARTIAL-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => 'عطر عربي فقط',
            'name_en' => 'Arabic And English',
            'name_he' => '',
            'slug_ar' => "part-ar-{$suffix}",
            'slug_en' => "part-en-{$suffix}",
            'slug_he' => "part-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'allow_sold_out_page' => true,
            'stock_display_mode' => 'available_label',
        ]);
        $this->get("/catalog/products/{$partialProduct->id}?lang=ar")
            ->assertOk()
            ->assertSee('hreflang="ar"', false)
            ->assertSee('hreflang="en"', false)
            ->assertDontSee('hreflang="he"', false);

        $this->get("/catalog/products/slug/seo-en-{$suffix}")
            ->assertRedirect("/catalog/products/{$product->id}");
    }
}
