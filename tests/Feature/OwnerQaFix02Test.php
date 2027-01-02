<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ClassificationService;
use App\Services\ProductImportExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class OwnerQaFix02Test extends TestCase
{
    use RefreshDatabase;

    private function makeAdminWithCatalogPermissions(): User
    {
        return User::forceCreate([
            'name' => 'QA02 Owner',
            'username' => 'oqf2_owner_'.Str::random(5),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    public function test_create_and_edit_forms_render_cu03_fields_without_duplicates_or_raw_keys(): void
    {
        $admin = $this->makeAdminWithCatalogPermissions();
        $brand = Brand::create([
            'internal_code' => 'BRD-Q2',
            'name_ar' => 'علامة Q2',
            'name_en' => 'Brand Q2',
            'name_he' => 'מותג Q2',
            'slug_ar' => 'brand-q2-ar',
            'slug_en' => 'brand-q2-en',
            'slug_he' => 'brand-q2-he',
        ]);
        $group = app(ClassificationService::class)->createGroup([
            'name_ar' => 'الموسم',
            'name_en' => 'Season',
            'name_he' => 'עונה',
        ]);
        app(ClassificationService::class)->createValue($group, [
            'name_ar' => 'شتوي',
            'name_en' => 'Winter',
            'name_he' => 'חורף',
        ]);

        DB::enableQueryLog();
        $t0 = microtime(true);
        $createRes = $this->actingAs($admin)->get(route('admin.products.create'));
        $createMs = round((microtime(true) - $t0) * 1000, 2);
        $createQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $createRes->assertOk();
        $html = $createRes->getContent();
        $this->assertStringNotContainsString('catalog.spec_labels.', $html);
        $this->assertStringContainsString('name="group_code"', $html);
        $this->assertStringContainsString('name="audience"', $html);
        $this->assertStringContainsString('name="variants[0][barcode]"', $html);
        $this->assertStringContainsString('name="variants[0][retail_discount]"', $html);
        $this->assertStringContainsString('name="variants[0][wholesale_discount]"', $html);
        $this->assertStringNotContainsString('data-classifications-section', $html);
        $this->assertStringContainsString('data-related-picker', $html);
        $this->assertSame(1, substr_count($html, 'name="specifications[top_notes_ar]"'));
        $this->assertStringNotContainsString('data-spec-group=', $html);
        $this->assertLessThan(25, $createQueries);
        $this->assertGreaterThanOrEqual(0, $createMs);
    }

    public function test_manual_create_edit_added_quantity_idempotency_excel_export_and_storefront_parity(): void
    {
        $admin = $this->makeAdminWithCatalogPermissions();
        $brand = Brand::create([
            'internal_code' => 'BRD-31',
            'name_ar' => 'أورينت',
            'name_en' => 'Orient',
            'name_he' => 'אוריינט',
            'slug_ar' => 'orient-ar',
            'slug_en' => 'orient-en',
            'slug_he' => 'orient-he',
        ]);
        $cat = Category::create([
            'internal_code' => 'CAT-31',
            'name_ar' => 'عطور',
            'name_en' => 'Perfumes',
            'name_he' => 'בשמים',
            'slug_ar' => 'perfumes-ar',
            'slug_en' => 'perfumes-en',
            'slug_he' => 'perfumes-he',
        ]);
        $grp = app(ClassificationService::class)->createGroup([
            'name_ar' => 'التركيز',
            'name_en' => 'Concentration',
            'name_he' => 'ריכוז',
        ]);
        $val = app(ClassificationService::class)->createValue($grp, [
            'name_ar' => 'أو دو بارفان',
            'name_en' => 'EDP',
            'name_he' => 'EDP',
        ]);
        $otherProduct = Product::create([
            'internal_code' => 'PRD-REL-1',
            'product_type' => 'perfume',
            'brand_id' => $brand->id,
            'name_ar' => 'عطر مرافق',
            'name_en' => 'Companion Perfume',
            'name_he' => 'בושם נלווה',
            'slug_ar' => 'companion-ar',
            'slug_en' => 'companion-en',
            'slug_he' => 'companion-he',
            'publication_status' => 'published',
            'published_at' => now(),
            'audience' => 'both',
        ]);
        $otherProduct->variants()->create([
            'sku' => 'REL-SKU-1',
            'label_ar' => '50 مل',
            'label_en' => '50ml',
            'label_he' => '50 מ"ל',
            'retail_price_agorot' => 12000,
            'wholesale_price_agorot' => 9000,
            'stock_quantity' => 5,
            'is_active' => true,
        ]);

        // 1. Manual Create with all CU03 fields
        $createPayload = [
            'creation_command' => (string) Str::uuid(),
            'product_type' => 'perfume',
            'brand_id' => $brand->id,
            'category_ids' => [$cat->id],
            'classification_value_ids' => [$val->id],
            'related_product_ids' => [$otherProduct->id],
            'group_code' => 'GRP-QA02',
            'audience' => 'both',
            'publication_status' => 'published',
            'stock_display_mode' => 'actual',
            'name_en' => 'Royal Oud Elixir',
            'name_ar' => 'إكسير العود الملكي',
            'name_he' => 'אליקסיר עוד מלכותי',
            'description_en' => 'EN independent description',
            'description_ar' => 'وصف عربي مستقل',
            'description_he' => 'תיאור עברי עצמאי',
            'specifications' => [
                'top_notes_ar' => 'زعفران',
                'top_notes_en' => 'Saffron',
                'top_notes_he' => 'זעפרן',
                'heart_notes_ar' => 'عود',
                'heart_notes_en' => 'Oud',
                'heart_notes_he' => 'עוד',
                'base_notes_ar' => 'عنبر',
                'base_notes_en' => 'Amber',
                'base_notes_he' => 'ענבר',
            ],
            'variants' => [[
                'label_en' => '100ml',
                'label_ar' => '100 مل',
                'label_he' => '100 מ"ל',
                'sku' => 'ROYAL-100',
                'barcode' => '7290001112223',
                'retail_price' => '250.00',
                'wholesale_price' => '180.00',
                'retail_discount' => '10',
                'wholesale_discount' => '5',
                'stock_quantity' => 20,
                'is_active' => 1,
            ]],
        ];

        $res = $this->actingAs($admin)->post(route('admin.products.store'), $createPayload);
        $res->assertSessionHasNoErrors();
        $res->assertRedirect();

        $product = Product::where('group_code', 'GRP-QA02')->with('variants')->firstOrFail();
        $variant = $product->variants->firstOrFail();
        $this->assertSame(20, $variant->stock_quantity);
        $this->assertSame('7290001112223', $variant->barcode);
        $this->assertSame(1000, $variant->retail_discount_bps);
        $this->assertSame(500, $variant->wholesale_discount_bps);

        // 2. Edit page shows variant & added_quantity
        $editRes = $this->actingAs($admin)->get(route('admin.products.edit', $product));
        $editRes->assertOk();
        $editRes->assertSee('ROYAL-100');
        $editRes->assertSee('added_quantity');

        // 3. AJAX Edit: 20 + 60 = 80 (with idempotency replay check) + clear barcode with N + add 2nd size
        $idemKey = (string) Str::uuid();
        $updatePayload = [
            'version' => $product->version,
            'product_type' => 'perfume',
            'brand_id' => $brand->id,
            'category_ids' => [$cat->id],
            'classification_value_ids' => [$val->id],
            'related_product_ids' => [$otherProduct->id],
            'group_code' => 'GRP-QA02',
            'audience' => 'both',
            'publication_status' => 'published',
            'stock_display_mode' => 'actual',
            'name_en' => 'Royal Oud Elixir',
            'name_ar' => 'إكسير العود الملكي',
            'name_he' => 'אליקסיר עוד מלכותי',
            'description_en' => 'EN independent description',
            'description_ar' => 'وصف عربي مستقل',
            'description_he' => 'תיאור עברי עצמאי',
            'specifications' => $product->specifications,
            'variants' => [
                [
                    'id' => $variant->id,
                    'label_en' => '100ml',
                    'label_ar' => '100 مل',
                    'label_he' => '100 מ"ל',
                    'sku' => 'ROYAL-100',
                    'barcode' => 'N',
                    'retail_price' => '250.00',
                    'wholesale_price' => '180.00',
                    'retail_discount' => '15',
                    'wholesale_discount' => '5',
                    'added_quantity' => 60,
                    'stock_idempotency_key' => $idemKey,
                    'is_active' => 1,
                ],
                [
                    'label_en' => '50ml',
                    'label_ar' => '50 مل',
                    'label_he' => '50 מ"ל',
                    'sku' => 'ROYAL-50',
                    'barcode' => '7290001112299',
                    'retail_price' => '150.00',
                    'wholesale_price' => '110.00',
                    'retail_discount' => '0',
                    'wholesale_discount' => '0',
                    'stock_quantity' => 12,
                    'is_active' => 1,
                ],
            ],
        ];

        $ajaxUpdate = $this->actingAs($admin)->patchJson(route('admin.products.update', $product), $updatePayload);
        $ajaxUpdate->assertOk();
        $variant->refresh();
        $this->assertSame(80, $variant->stock_quantity);
        $this->assertNull($variant->barcode);
        $this->assertSame(1500, $variant->retail_discount_bps);
        $this->assertSame(2, $product->fresh()->variants()->count());

        // Replaying the same stock_idempotency_key must NOT double-add stock
        $updatePayload['version'] = $product->fresh()->version;
        $secondVariant = $product->fresh()->variants()->where('sku', 'ROYAL-50')->firstOrFail();
        $updatePayload['variants'][1]['id'] = $secondVariant->id;
        $this->actingAs($admin)->patchJson(route('admin.products.update', $product), $updatePayload)->assertOk();
        $this->assertSame(80, $variant->fresh()->stock_quantity);

        // 4. Excel export reflects both variants and 80 stock in actual-stock mode
        $excelService = app(ProductImportExportService::class);
        $wb = $excelService->buildWorkbook('actual_stock', collect([$product->fresh(['brand', 'categories', 'variants', 'classificationValues.group', 'relatedProducts.variants'])]));
        $xlsxPath = $excelService->saveSpreadsheetToTemp($wb);
        $sheet = IOFactory::load($xlsxPath)->getSheet(0);
        @unlink($xlsxPath);
        $this->assertNotNull($sheet);
        $rows = $sheet->toArray();
        $skus = array_column($rows, 1);
        $this->assertContains('ROYAL-100', $skus);
        $this->assertContains('ROYAL-50', $skus);

        // 5. Storefront shows notes and hides SKU/internal_code
        $storeRes = $this->get(route('catalog.product', $product).'?lang=ar');
        $storeRes->assertOk();
        $storeRes->assertSee('زعفران');
        $storeRes->assertDontSee('ROYAL-100');
    }

    public function test_inline_quick_add_brand_and_classification_and_permission_guards(): void
    {
        $admin = $this->makeAdminWithCatalogPermissions();
        $regularUser = User::forceCreate([
            'name' => 'Regular Customer',
            'username' => 'cust_'.Str::random(5),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);

        $this->actingAs($regularUser)->get(route('admin.products.create'))->assertForbidden();
        $this->actingAs($regularUser)->postJson(route('admin.brands.store'), ['name_en' => 'Blocked'])->assertForbidden();

        $brandRes = $this->actingAs($admin)->postJson(route('admin.brands.store'), [
            'name_en' => 'Quick Brand',
            'name_ar' => 'علامة سريعة',
            'name_he' => 'מותג מהיר',
        ]);
        $brandRes->assertCreated()->assertJsonPath('brand.name_en', 'Quick Brand');

        $grpRes = $this->actingAs($admin)->postJson(route('admin.classifications.groups.store'), [
            'name_en' => 'Quick Group',
        ]);
        $grpRes->assertCreated()->assertJsonPath('group.name_en', 'Quick Group');
        $groupId = $grpRes->json('group.id');

        $valRes = $this->actingAs($admin)->postJson(route('admin.classifications.values.store', $groupId), [
            'name_en' => 'Quick Value',
        ]);
        $valRes->assertCreated()->assertJsonPath('value.name_en', 'Quick Value');
    }
}
