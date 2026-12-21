<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class F05CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_products_navigation_and_type_filter_work_in_each_locale(): void
    {
        foreach (['ar' => 'كل المنتجات', 'en' => 'All Products', 'he' => 'כל המוצרים'] as $locale => $label) {
            $this->get('/catalog?lang='.$locale)
                ->assertOk()
                ->assertSee($label)
                ->assertSee('name="type"', false)
                ->assertSee('href="'.route('catalog.index').'"', false);

            $this->get('/?lang='.$locale)
                ->assertOk()
                ->assertSee($label);
        }
    }

    public function test_multibrand_filters_and_partial_response_use_published_products(): void
    {
        foreach (['A', 'B', 'C'] as $name) {
            $brand = Brand::create(['internal_code' => $name, 'name_ar' => $name, 'name_en' => $name, 'name_he' => $name, 'slug_ar' => $name.'-ar', 'slug_en' => $name.'-en', 'slug_he' => $name.'-he', 'is_visible' => true]);
            $product = Product::create(['internal_code' => 'P'.$name, 'brand_id' => $brand->id, 'product_type' => 'perfume', 'name_ar' => 'Perfume '.$name, 'name_en' => 'Perfume '.$name, 'name_he' => 'Perfume '.$name, 'slug_ar' => 'p'.$name.'-ar', 'slug_en' => 'p'.$name.'-en', 'slug_he' => 'p'.$name.'-he', 'publication_status' => 'published', 'published_at' => now()]);
            $product->variants()->create(['sku' => 'SKU'.$name, 'label_ar' => '100', 'label_en' => '100', 'label_he' => '100', 'retail_price_agorot' => 10000, 'wholesale_price_agorot' => 5000, 'stock_quantity' => 2, 'is_active' => true]);
        }
        $this->withHeader('X-Catalog-Partial', '1')->get('/catalog?brands[]=1&brands[]=2&lang=en')->assertOk()->assertSee('Perfume A')->assertSee('Perfume B')->assertDontSee('Perfume C')->assertDontSee('50.00');
        $this->get('/catalog?min_price=1e2')->assertSessionHasErrors('min_price');
    }

    public function test_price_bounds_apply_to_the_same_variant(): void
    {
        $product = Product::create(['internal_code' => 'P', 'product_type' => 'perfume', 'name_ar' => 'P', 'name_en' => 'P', 'name_he' => 'P', 'slug_ar' => 'p-ar', 'slug_en' => 'p-en', 'slug_he' => 'p-he', 'publication_status' => 'published', 'published_at' => now()]);
        foreach ([1000, 30000] as $price) {
            $product->variants()->create(['sku' => 'SKU'.$price, 'label_ar' => '100', 'label_en' => '100', 'label_he' => '100', 'retail_price_agorot' => $price, 'wholesale_price_agorot' => $price, 'stock_quantity' => 1, 'is_active' => true]);
        }
        $this->withHeader('X-Catalog-Partial', '1')->get('/catalog?min_price=100&max_price=200')->assertOk()->assertDontSee('data-product-card');
    }
}
