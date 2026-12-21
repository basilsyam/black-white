<?php

namespace Tests\Feature;

use App\Services\CatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_and_canonical_use_the_configured_domain(): void
    {
        config(['app.url' => 'https://store.example.test']);

        $this->get('/?lang=en')->assertOk()
            ->assertSee('rel="canonical" href="https://store.example.test/?lang=en"', false)
            ->assertSee('https://bw-boutique.com/');
        $this->get('/login')->assertOk()->assertSee('noindex, nofollow');
        $this->get('/robots.txt')->assertOk()->assertSee('https://store.example.test/sitemap.xml');
        $xml = $this->get('/sitemap.xml')->assertOk()->streamedContent();
        $this->assertStringContainsString('https://store.example.test/catalog?lang=he', $xml);
        $this->assertStringNotContainsString('/checkout', $xml);
        $this->assertStringNotContainsString('/admin', $xml);
    }

    public function test_structured_data_retail_offer_and_slug_redirect(): void
    {
        config(['app.url' => 'https://store.example.test']);
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "SEO-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => 'Dior Sauvage',
            'name_en' => 'Dior Sauvage',
            'name_he' => 'Dior Sauvage',
            'slug_ar' => "seo-ar-{$suffix}",
            'slug_en' => "seo-en-{$suffix}",
            'slug_he' => "seo-he-{$suffix}",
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

        $this->get("/catalog/products/{$product->id}?lang=en")
            ->assertOk()
            ->assertSee('"@type":"Product"', false)
            ->assertSee('"@type":"Offer"', false)
            ->assertSee('"price":"100.00"', false)
            ->assertDontSee('"price":"70.00"', false)
            ->assertSee('<bdi dir="auto">Dior Sauvage</bdi>', false);

        $this->get("/catalog/products/slug/seo-en-{$suffix}")
            ->assertRedirect("/catalog/products/{$product->id}");
    }
}
