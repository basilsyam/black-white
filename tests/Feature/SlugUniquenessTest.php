<?php

namespace Tests\Feature;

use App\Support\CatalogInputNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SlugUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_creation_and_editing_slugs_in_each_catalog_table(): void
    {
        foreach (['brands', 'categories', 'products'] as $table) {
            $data = CatalogInputNormalizer::normalizeLocalizedRecord(['name_en' => 'Same Name'], $table, 'TEST');
            if ($table === 'products') {
                $data['product_type'] = 'perfume';
            }
            $id = DB::table($table)->insertGetId($data);
            $duplicate = CatalogInputNormalizer::normalizeLocalizedRecord(['name_en' => 'Same Name'], $table, 'TEST');
            $edit = CatalogInputNormalizer::normalizeLocalizedRecord($data, $table, 'TEST', $id);
            foreach (['en', 'ar', 'he'] as $locale) {
                $this->assertSame('same-name-2', $duplicate['slug_'.$locale]);
                $this->assertSame('same-name', $edit['slug_'.$locale]);
            }
            if ($table === 'products') {
                $duplicate['product_type'] = 'perfume';
            }
            $secondId = DB::table($table)->insertGetId($duplicate);
            $editConflict = CatalogInputNormalizer::normalizeLocalizedRecord($data, $table, 'TEST', $secondId);
            $this->assertSame('same-name-2', $editConflict['slug_en']);
        }
    }
}
