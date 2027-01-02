<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Cu03ExcelContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class Fix025ExcelExportAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_writes_four_extra_categories_two_manual_sections_and_group_code_for_all_variants(): void
    {
        $owner = User::forceCreate([
            'name' => 'FIX025 Owner',
            'username' => 'fix025-owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        $brand = Brand::create([
            'name_ar' => 'ديور', 'name_en' => 'Dior', 'name_he' => 'דיור',
            'slug_ar' => 'dior-ar', 'slug_en' => 'dior', 'slug_he' => 'dior-he',
            'internal_code' => 'BRD-DIOR', 'is_visible' => true, 'sort_order' => 1,
        ]);

        $mainCat = Category::create([
            'name_ar' => 'عطور', 'name_en' => 'Perfumes', 'name_he' => 'בשמים',
            'slug_ar' => 'perfumes-ar', 'slug_en' => 'perfumes-cat', 'slug_he' => 'perfumes-he',
            'internal_code' => 'CAT-MAIN', 'is_visible' => true, 'sort_order' => 1,
        ]);
        $extraCats = [];
        for ($i = 1; $i <= 4; $i++) {
            $extraCats[] = Category::create([
                'parent_id' => $mainCat->id,
                'name_ar' => "فرعي {$i}", 'name_en' => "Sub {$i}", 'name_he' => "משנה {$i}",
                'slug_ar' => "sub-{$i}-ar", 'slug_en' => "sub-{$i}", 'slug_he' => "sub-{$i}-he",
                'internal_code' => "CAT-SUB-{$i}", 'is_visible' => true, 'sort_order' => $i + 1,
            ]);
        }

        $secManual = HomepageSection::create([
            'name_ar' => 'عطور مميزة', 'name_en' => 'Featured Perfumes', 'name_he' => 'בשמים נבחרים',
            'source' => 'manual', 'banner_mode' => 'title', 'is_active' => true, 'sort_order' => 1,
        ]);
        $secMixed = HomepageSection::create([
            'name_ar' => 'مختارة ومختلطة', 'name_en' => 'Selected Mixed', 'name_he' => 'נבחרים מעורבים',
            'source' => 'mixed', 'banner_mode' => 'title', 'is_active' => true, 'sort_order' => 2,
        ]);
        foreach ([$secManual, $secMixed] as $sec) {
            DB::table('homepage_section_names')->insert([
                'section_id' => $sec->id,
                'normalized' => mb_strtolower($sec->name_en),
            ]);
        }

        $product = Product::create([
            'brand_id' => $brand->id,
            'product_type' => 'perfume',
            'audience' => 'retail',
            'publication_status' => 'published',
            'internal_code' => 'PRD-TEST-MULTI',
            'group_code' => 'GRP-FIX025',
            'slug_ar' => 'fix025-product-ar', 'slug_en' => 'fix025-product', 'slug_he' => 'fix025-product-he',
            'name_ar' => 'عطر اختبار', 'name_en' => 'Test Perfume', 'name_he' => 'בושם בדיקה',
            'is_visible' => true, 'sort_order' => 1,
        ]);

        $product->categories()->sync(array_merge([$mainCat->id], array_map(fn ($c) => $c->id, $extraCats)));
        $secManual->products()->attach($product->id, ['sort_order' => 1]);
        $secMixed->products()->attach($product->id, ['sort_order' => 1]);

        ProductVariant::create([
            'product_id' => $product->id, 'sku' => 'FIX025-50ML',
            'label_ar' => '50 مل', 'label_en' => '50ml', 'label_he' => '50 מ"ל',
            'retail_price_agorot' => 15000, 'stock_quantity' => 5, 'is_active' => true, 'sort_order' => 1,
        ]);
        ProductVariant::create([
            'product_id' => $product->id, 'sku' => 'FIX025-100ML',
            'label_ar' => '100 مل', 'label_en' => '100ml', 'label_he' => '100 מ"ל',
            'retail_price_agorot' => 25000, 'stock_quantity' => 8, 'is_active' => true, 'sort_order' => 2,
        ]);

        $plainProduct = Product::create([
            'brand_id' => $brand->id,
            'product_type' => 'perfume',
            'audience' => 'retail',
            'publication_status' => 'published',
            'internal_code' => 'PRD-TEST-PLAIN',
            'slug_ar' => 'fix025-plain-ar', 'slug_en' => 'fix025-plain', 'slug_he' => 'fix025-plain-he',
            'name_ar' => 'عطر بدون روابط', 'name_en' => 'Plain Perfume', 'name_he' => 'בושם רגיל',
            'is_visible' => true, 'sort_order' => 2,
        ]);
        ProductVariant::create([
            'product_id' => $plainProduct->id, 'sku' => 'FIX025-PLAIN',
            'label_ar' => '50 مل', 'label_en' => '50ml', 'label_he' => '50 מ"ל',
            'retail_price_agorot' => 10000, 'stock_quantity' => 3, 'is_active' => true, 'sort_order' => 1,
        ]);

        $response = $this->actingAs($owner)->post(route('admin.products.import-export.export'), [
            'mode' => 'zero_stock',
        ]);
        $response->assertOk();

        $file = $response->baseResponse->getFile()->getPathname();
        $spreadsheet = IOFactory::load($file);
        $sheet = $spreadsheet->getSheetByName(Cu03ExcelContract::SHEET_PRODUCTS);
        $this->assertNotNull($sheet);

        // Row 2 & 3 = two variants of $product
        foreach ([2, 3] as $row) {
            $this->assertSame('GRP-FIX025', (string) $sheet->getCell("A{$row}")->getValue());
            $this->assertSame('0', (string) $sheet->getCell("L{$row}")->getValue());
            $this->assertSame('Perfumes : Sub 1', (string) $sheet->getCell("O{$row}")->getValue());
            $this->assertSame('Perfumes : Sub 2', (string) $sheet->getCell("P{$row}")->getValue());
            $this->assertSame('Perfumes : Sub 3', (string) $sheet->getCell("Q{$row}")->getValue());
            $this->assertSame('Perfumes : Sub 4', (string) $sheet->getCell("R{$row}")->getValue());
            $this->assertSame('Featured Perfumes | Selected Mixed', (string) $sheet->getCell("AF{$row}")->getValue());
        }

        // Row 4 = plainProduct with no categories/sections
        $this->assertSame('', (string) $sheet->getCell('O4')->getValue());
        $this->assertSame('', (string) $sheet->getCell('AF4')->getValue());

        // Sheet 4 (References) has no Dynamic Classifications and includes manual sections
        $refs = $spreadsheet->getSheetByName(Cu03ExcelContract::SHEET_REFERENCES);
        $this->assertNotNull($refs);
        $this->assertNotSame('Classifications (Group: Value)', (string) $refs->getCell('D1')->getValue());
        $this->assertSame('Manual Home Sections (EN)', (string) $refs->getCell('G1')->getValue());
        $this->assertSame('Featured Perfumes', (string) $refs->getCell('G2')->getValue());
        $this->assertSame('Selected Mixed', (string) $refs->getCell('G3')->getValue());
    }
}
