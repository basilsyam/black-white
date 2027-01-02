<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\ClassificationService;
use App\Services\ProductImportExportService;
use App\Support\Cu03ExcelContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ClientUpdate03FullWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $limitedStaff;

    private Brand $brand;

    private Category $perfumesCat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::forceCreate([
            'name' => 'CU03 Owner',
            'username' => 'cu03_owner_full',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        $this->limitedStaff = User::forceCreate([
            'name' => 'Limited Sales',
            'username' => 'cu03_limited',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view'],
        ]);

        $this->brand = Brand::create([
            'internal_code' => 'BR-DIOR',
            'name_ar' => 'ديور',
            'name_en' => 'Dior',
            'name_he' => 'דיור',
            'slug_ar' => 'dior-ar',
            'slug_en' => 'dior-en',
            'slug_he' => 'dior-he',
            'is_visible' => true,
        ]);

        $this->perfumesCat = Category::create([
            'internal_code' => 'CAT-PERF',
            'name_ar' => 'عطور',
            'name_en' => 'Perfumes',
            'name_he' => 'בשמים',
            'slug_ar' => 'perfumes-ar',
            'slug_en' => 'perfumes-en',
            'slug_he' => 'perfumes-he',
            'is_visible' => true,
        ]);

        $cls = app(ClassificationService::class);
        $gender = $cls->createGroup([
            'code' => 'gender',
            'name_ar' => 'الجنس',
            'name_en' => 'Gender',
            'name_he' => 'מגדר',
            'aliases' => ['Sex', 'gender'],
        ]);
        $cls->createValue($gender, [
            'code' => 'male',
            'name_ar' => 'رجالي',
            'name_en' => 'Male',
            'name_he' => 'גברים',
            'aliases' => ['Men', 'رجالي', 'גברים'],
        ]);
    }

    public function test_classification_aliases_resolve_without_duplicates_and_suggest_typos(): void
    {
        $cls = app(ClassificationService::class);

        $r1 = $cls->resolvePair('الجنس: رجالي');
        $r2 = $cls->resolvePair('Sex: men');
        $r3 = $cls->resolvePair('מגדר: גברים');

        $this->assertTrue($r1['matched']);
        $this->assertTrue($r2['matched']);
        $this->assertTrue($r3['matched']);
        $this->assertSame($r1['value']->id, $r2['value']->id);
        $this->assertSame($r1['value']->id, $r3['value']->id);

        $typo = $cls->resolvePair('Gender: Mal');
        $this->assertFalse($typo['matched']);
        $this->assertSame('Male', $typo['suggestion']);
    }

    public function test_31_column_template_import_preview_correction_idempotent_approve_and_related(): void
    {
        $service = app(ProductImportExportService::class);

        // The current template retains the original columns and adds the two optional extensions.
        $templateWb = $service->buildWorkbook('template');
        $this->assertSame(
            [
                Cu03ExcelContract::SHEET_PRODUCTS,
                Cu03ExcelContract::SHEET_EXAMPLES,
                Cu03ExcelContract::SHEET_INSTRUCTIONS,
                Cu03ExcelContract::SHEET_REFERENCES,
            ],
            $templateWb->getSheetNames()
        );
        $this->assertCount(33, Cu03ExcelContract::orderedHeaders());
        $this->assertSame('home_sections', Cu03ExcelContract::COLUMN_KEYS[31]);
        $this->assertSame('product_type', Cu03ExcelContract::COLUMN_KEYS[32]);

        // 2. Build test upload XLSX with 3 rows (1 valid new w/ leading zeros, 1 valid same-batch related, 1 invalid N/N)
        $path = $this->makeTempXlsx([
            [
                'group_code' => 'GRP-001',
                'sku' => '001001',
                'product_type' => 'Perfume',
                'barcode' => '00729001',
                'name_ar' => 'سوفاج',
                'name_en' => 'Sauvage',
                'name_he' => 'סובאג',
                'brand' => 'Dior',
                'main_category' => 'Perfumes',
                'size' => '100 ml',
                'retail_price' => '350.00',
                'wholesale_price' => '240.00',
                'added_quantity' => '60',
                'retail_discount' => '10',
                'wholesale_discount' => '5',
                'classification_1' => 'الجنس: رجالي',
                'top_notes_ar' => 'برغموت',
                'top_notes_en' => 'Bergamot',
                'related_product_skus' => '002002',
            ],
            [
                'sku' => '002002',
                'product_type' => 'Perfume',
                'name_en' => 'Sauvage Companion',
                'brand' => 'Dior',
                'main_category' => 'Perfumes',
                'size' => '50 ml',
                'retail_price' => '200.00',
                'wholesale_price' => 'N',
                'added_quantity' => '10',
                'description_en' => 'English desc only',
            ],
            [
                'sku' => 'BAD-ROW-1',
                'product_type' => 'Perfume',
                'name_en' => 'Invalid Both N',
                'retail_price' => 'N',
                'wholesale_price' => 'N',
                'added_quantity' => '5',
            ],
        ]);

        $uploaded = new UploadedFile($path, 'cu03-test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        // Unauthorized staff cannot upload/export/approve
        $this->actingAs($this->limitedStaff)->get(route('admin.products.import-export.template'))->assertForbidden();

        // Owner uploads -> preview only (ZERO live products created yet!)
        $op = $service->stageUpload($this->owner, $uploaded);
        $this->assertSame(3, $op->total_rows);
        $this->assertSame(2, $op->valid_rows);
        $this->assertSame(1, $op->invalid_rows);
        $this->assertSame(0, Product::count());

        // Approve valid rows -> 2 created as drafts with exact leading zeros, stock=60 & 10, related linked
        $result = $service->approveValidRows($this->owner, $op);
        $this->assertSame(2, $result['approved']);
        $this->assertSame(0, $result['failed']);

        $v1 = ProductVariant::where('sku', '001001')->firstOrFail();
        $this->assertSame('00729001', $v1->barcode);
        $this->assertSame(60, $v1->stock_quantity);
        $this->assertSame(1000, $v1->retail_discount_bps);
        $this->assertSame('draft', $v1->product->publication_status);

        // Strict per-locale fragrance notes (NO fallback to English in Hebrew!)
        $this->assertSame('Bergamot', $v1->product->fragranceNotesForLocale('en')['top']);
        $this->assertSame('برغموت', $v1->product->fragranceNotesForLocale('ar')['top']);
        $this->assertNull($v1->product->fragranceNotesForLocale('he'));

        // Same-batch directional related product resolved!
        $v2 = ProductVariant::where('sku', '002002')->firstOrFail();
        $this->assertSame('retail', $v2->product->audience);
        $this->assertTrue($v1->product->relatedProducts->contains('id', $v2->product_id));

        // Idempotent retry of same operation NEVER doubles stock!
        $retry = $service->approveValidRows($this->owner, $op->fresh());
        $this->assertSame(0, $retry['approved']);
        $this->assertSame(60, $v1->fresh()->stock_quantity);

        // Inline fix the invalid row and approve it!
        $badRow = $op->rows()->where('status', 'invalid')->firstOrFail();
        $fixed = $service->correctRow($op, $badRow, ['retail_price' => '180.00']);
        $this->assertSame('valid', $fixed->status);
        $service->approveValidRows($this->owner, $op->fresh());
        $this->assertSame(5, ProductVariant::where('sku', 'BAD-ROW-1')->firstOrFail()->stock_quantity);
        $this->assertSame(60, $v1->fresh()->stock_quantity);

        // Export formula neutralization
        $this->assertSame("'=SUM(A1)", Cu03ExcelContract::sanitizeCellValue('=SUM(A1)'));

        // Manual related products take priority on storefront
        $v1->product->update(['publication_status' => 'published', 'published_at' => now()->subMinute()]);
        $v2->product->update(['publication_status' => 'published', 'published_at' => now()->subMinute()]);
        $similar = app(CatalogService::class)->similarProducts($v1->product->fresh(), 12, 'retail');
        $this->assertSame($v2->product_id, $similar->first()?->id);

        @unlink($path);
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function makeTempXlsx(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(Cu03ExcelContract::SHEET_PRODUCTS);

        foreach (Cu03ExcelContract::orderedHeaders() as $idx => $header) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit("{$col}1", $header, DataType::TYPE_STRING);
        }

        $r = 2;
        foreach ($rows as $assoc) {
            foreach (Cu03ExcelContract::COLUMN_KEYS as $cIdx => $key) {
                $col = Coordinate::stringFromColumnIndex($cIdx + 1);
                $sheet->setCellValueExplicit("{$col}{$r}", (string) ($assoc[$key] ?? ''), DataType::TYPE_STRING);
            }
            $r++;
        }

        $path = tempnam(sys_get_temp_dir(), 'cu03_t_').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}
