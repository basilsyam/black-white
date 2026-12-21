<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class F05PreviewSeeder extends Seeder
{
    public function run(): void
    {
        $database = (string) config('database.connections.sqlite.database');
        if (! app()->environment('local') || config('database.default') !== 'sqlite' || basename(str_replace('\\', '/', $database)) !== 'f05-preview.sqlite') {
            throw new RuntimeException('F05 preview seeding is restricted to the isolated local f05-preview.sqlite database.');
        }

        DB::transaction(function () {
            foreach (['Aurora', 'Noura', 'Velvet'] as $index => $name) {
                $slug = 'preview-brand-'.($index + 1);
                $brands[] = Brand::firstOrCreate(['internal_code' => strtoupper($slug)], [
                    'name_ar' => 'تجريبي '.$name, 'name_en' => 'Demo '.$name, 'name_he' => 'דוגמה '.$name,
                    'slug_ar' => $slug.'-ar', 'slug_en' => $slug.'-en', 'slug_he' => $slug.'-he', 'is_visible' => true,
                ]);
            }
            foreach (['perfume', 'bakhoor', 'gift_box'] as $typeIndex => $type) {
                $slug = 'preview-category-'.$type;
                $category = Category::firstOrCreate(['internal_code' => strtoupper($slug)], [
                    'name_ar' => ['عطور تجريبية', 'بخور تجريبي', 'هدايا تجريبية'][$typeIndex],
                    'name_en' => ['Demo perfumes', 'Demo bakhoor', 'Demo gifts'][$typeIndex],
                    'name_he' => ['בשמים לדוגמה', 'קטורת לדוגמה', 'מתנות לדוגמה'][$typeIndex],
                    'slug_ar' => $slug.'-ar', 'slug_en' => $slug.'-en', 'slug_he' => $slug.'-he', 'is_visible' => true,
                ]);
                for ($i = 1; $i <= 9; $i++) {
                    $code = "PREVIEW-{$type}-{$i}";
                    $product = Product::firstOrCreate(['internal_code' => $code], [
                        'brand_id' => $brands[($i - 1) % 3]->id, 'product_type' => $type,
                        'name_ar' => ['عطر تجريبي', 'بخور تجريبي', 'هدية تجريبية'][$typeIndex]." {$i}",
                        'name_en' => ['Demo perfume', 'Demo bakhoor', 'Demo gift'][$typeIndex]." {$i}",
                        'name_he' => ['בושם לדוגמה', 'קטורת לדוגמה', 'מתנה לדוגמה'][$typeIndex]." {$i}",
                        'slug_ar' => $code.'-ar', 'slug_en' => $code.'-en', 'slug_he' => $code.'-he',
                        'publication_status' => 'published', 'published_at' => now(), 'allow_sold_out_page' => true,
                    ]);
                    $product->categories()->syncWithoutDetaching([$category->id]);
                    $product->variants()->firstOrCreate(['sku' => $code.'-SKU'], [
                        'label_ar' => $type === 'gift_box' ? 'علبة' : '100 مل', 'label_en' => $type === 'gift_box' ? 'Box' : '100 ml',
                        'label_he' => $type === 'gift_box' ? 'מארז' : '100 מ״ל',
                        'retail_price_agorot' => 5000 + $i * 1500, 'wholesale_price_agorot' => 4000 + $i * 1000,
                        'stock_quantity' => $i === 9 ? 0 : 10, 'is_active' => true,
                    ]);
                }
            }
        });
    }
}
