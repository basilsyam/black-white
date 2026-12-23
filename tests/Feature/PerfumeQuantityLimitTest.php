<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PerfumeQuantityLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_retail_cap_aggregates_split_lines_per_variant_but_not_sizes_or_boxes(): void
    {
        $perfume = Product::create(['internal_code' => 'LIMIT-P', 'product_type' => 'perfume', 'name_ar' => 'عطر', 'name_en' => 'Perfume', 'name_he' => 'בושם', 'slug_ar' => 'limit-ar', 'slug_en' => 'limit-en', 'slug_he' => 'limit-he', 'publication_status' => 'published', 'published_at' => now()]);
        $sizes = [];
        foreach ([50, 100] as $size) {
            $sizes[] = $perfume->variants()->create(['sku' => 'LIMIT-'.$size, 'label_ar' => (string) $size, 'label_en' => (string) $size, 'label_he' => (string) $size, 'retail_price_agorot' => 10000, 'wholesale_price_agorot' => 8000, 'stock_quantity' => 10, 'is_active' => true]);
        }
        $orders = app(OrderService::class);
        $allowed = $orders->quote([['variant_id' => $sizes[0]->id, 'quantity' => 2], ['variant_id' => $sizes[1]->id, 'quantity' => 2]], [], null, 'west_bank');
        $this->assertCount(2, $allowed['lines']);

        $this->expectException(ValidationException::class);
        $orders->quote([['variant_id' => $sizes[0]->id, 'quantity' => 2], ['variant_id' => $sizes[0]->id, 'quantity' => 1]], [], null, 'west_bank');
    }

    public function test_only_approved_merchant_is_exempt_from_perfume_limit(): void
    {
        $product = Product::create(['internal_code' => 'LIMIT-M', 'product_type' => 'perfume', 'name_ar' => 'عطر', 'name_en' => 'Perfume', 'name_he' => 'בושם', 'slug_ar' => 'limitm-ar', 'slug_en' => 'limitm-en', 'slug_he' => 'limitm-he', 'publication_status' => 'published', 'published_at' => now()]);
        $variant = $product->variants()->create(['sku' => 'LIMIT-M-V', 'label_ar' => '100', 'label_en' => '100', 'label_he' => '100', 'retail_price_agorot' => 10000, 'wholesale_price_agorot' => 8000, 'stock_quantity' => 10, 'is_active' => true]);
        $merchant = User::forceCreate(['name' => 'Merchant', 'username' => 'limit_merchant', 'password' => bcrypt('SecretPass123!'), 'account_type' => 'merchant', 'merchant_status' => 'pending', 'active' => true]);
        $orders = app(OrderService::class);
        $lines = [['variant_id' => $variant->id, 'quantity' => 3]];
        try {
            $orders->quote($lines, [], $merchant, 'west_bank');
            $this->fail('Pending merchants must use the retail cap.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $merchant->forceFill(['merchant_status' => 'approved'])->save();
        $this->assertCount(1, $orders->quote($lines, [], $merchant->fresh(), 'west_bank')['lines']);
    }
}
