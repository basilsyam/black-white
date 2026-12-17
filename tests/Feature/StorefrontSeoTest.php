<?php

namespace Tests\Feature;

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
}
