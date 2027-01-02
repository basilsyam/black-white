<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ProductImportExportService;
use App\Support\Cu03ExcelContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Fix026ImportValidationAndGroupTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'FIX026 Owner',
            'username' => 'fix026-owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function buildXlsx(array $rows): UploadedFile
    {
        $wb = new Spreadsheet;
        $sheet = $wb->getActiveSheet();
        $sheet->setTitle(Cu03ExcelContract::SHEET_PRODUCTS);
        foreach (array_values(Cu03ExcelContract::HEADERS) as $cIdx => $header) {
            $col = Coordinate::stringFromColumnIndex($cIdx + 1);
            $sheet->setCellValueExplicit("{$col}1", $header, DataType::TYPE_STRING);
        }
        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 2;
            foreach ($row as $cIdx => $val) {
                $col = Coordinate::stringFromColumnIndex($cIdx + 1);
                $sheet->setCellValueExplicit("{$col}{$rowNum}", (string) $val, DataType::TYPE_STRING);
            }
        }
        $examples = $wb->createSheet();
        $examples->setTitle(Cu03ExcelContract::SHEET_EXAMPLES);
        $examples->setCellValue('A1', 'NEVER IMPORT');

        $path = tempnam(sys_get_temp_dir(), 'fix026_').'.xlsx';
        (new Xlsx($wb))->save($path);

        return new UploadedFile($path, 'BW-QA-Import-01.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_bw_qa_import_01_scenario_accepts_all_8_rows_with_colon_and_double_colon_categories(): void
    {
        $owner = $this->makeOwner();
        Brand::create([
            'name_ar' => 'ديور', 'name_en' => 'Dior', 'name_he' => 'דיור',
            'slug_ar' => 'dior-ar', 'slug_en' => 'dior', 'slug_he' => 'dior-he',
            'internal_code' => 'BRD-DIOR', 'is_visible' => true, 'sort_order' => 1,
        ]);
        Category::create([
            'name_ar' => 'عطور', 'name_en' => 'Perfumes', 'name_he' => 'בשמים',
            'slug_ar' => 'perfumes-ar', 'slug_en' => 'perfumes', 'slug_he' => 'perfumes-he',
            'internal_code' => 'CAT-PERF', 'is_visible' => true, 'sort_order' => 1,
        ]);

        // 6 products, 8 rows/variants, total 52 stock units, : and :: categories, leading-zero barcode
        $rows = [
            ['GRP-01', 'QA-01-50', '0012345678901', 'عطر 1', 'QA Perfume 1', 'בושם 1', 'Dior', 'Perfumes', '50ml', '150', '100', '10', '10', '5', 'perfium : male', 'QA Season : Summer', '', '', '', '', '', '', '', '', '', '', '', 'وصف 1', 'Desc 1', 'תיאור 1', '', '', 'Perfume'],
            ['GRP-01', 'QA-01-100', '0012345678902', 'عطر 1', 'QA Perfume 1', 'בושם 1', 'Dior', 'Perfumes', '100ml', '250', '180', '6', '', '', 'perfium : male', 'QA Season :: Summer', '', '', '', '', '', '', '', '', '', '', '', 'وصف 1', 'Desc 1', 'תיאור 1', '', '', 'Perfume'],
            ['GRP-02', 'QA-02-50', '0012345678903', 'عطر 2', 'QA Perfume 2', 'בושם 2', 'New QA Brand', 'Perfumes', '50ml', '160', '110', '8', '', '', 'QA Season :: Winter', '', '', '', '', '', '', '', '', '', '', '', '', 'وصف 2', 'Desc 2', 'תיאור 2', '', '', 'Perfume'],
            ['GRP-02', 'QA-02-100', '0012345678904', 'عطر 2', 'QA Perfume 2', 'בושם 2', 'New QA Brand', 'Perfumes', '100ml', '260', '190', '4', '', '', 'QA Season : Winter', '', '', '', '', '', '', '', '', '', '', '', '', 'وصف 2', 'Desc 2', 'תיאור 2', '', '', 'Perfume'],
            ['', 'QA-03', '0012345678905', 'عطر 3', 'QA Perfume 3', 'בושם 3', 'Dior', 'Perfumes', '75ml', '200', 'N', '7', '', '', 'perfium : female', '', '', '', '', '', '', '', '', '', '', '', '', 'وصف 3', 'Desc 3', 'תיאור 3', '', '', 'Perfume'],
            ['', 'QA-04', '0012345678906', 'عطر 4', 'QA Perfume 4', 'בושם 4', 'Dior', 'Perfumes', '100ml', '210', '150', '5', '', '', 'Oud', '', '', '', '', '', '', '', '', '', '', '', '', 'وصف 4', 'Desc 4', 'תיאור 4', '', '', 'Perfume'],
            ['', 'QA-05', '0012345678907', 'عطر 5', 'QA Perfume 5', 'בושם 5', 'New QA Brand', 'Perfumes', '50ml', '120', '90', '6', '', '', 'Musk : White', '', '', '', '', '', '', '', '', '', '', '', '', 'وصف 5', 'Desc 5', 'תיאור 5', '', '', 'Perfume'],
            ['', 'QA-06', '0012345678908', 'عطر 6', 'QA Perfume 6', 'בושם 6', 'Dior', 'Perfumes', '100ml', '300', '220', '6', '', '', 'Amber : Dark', '', '', '', '', '', '', '', '', '', '', '', '', 'وصف 6', 'Desc 6', 'תיאור 6', '', '', 'Perfume'],
        ];

        $service = app(ProductImportExportService::class);
        $op = $service->stageUpload($owner, $this->buildXlsx($rows), false);

        $this->assertSame(8, $op->total_rows);
        $this->assertSame(8, $op->valid_rows);
        $this->assertSame(0, $op->invalid_rows);

        $res = $service->approveValidRows($owner, $op);
        $this->assertSame(8, $res['approved']);
        $this->assertSame(0, $res['failed']);
        $this->assertSame(0, $res['skipped']);

        $this->assertSame(6, Product::count());
        $this->assertSame(8, ProductVariant::count());
        $this->assertSame(52, (int) ProductVariant::sum('stock_quantity'));
        $this->assertSame('0012345678901', ProductVariant::where('sku', 'QA-01-50')->value('barcode'));
        $this->assertSame(2, Brand::count()); // Dior + New QA Brand (no duplicates)

        // Idempotent re-approve does not duplicate stock
        $res2 = $service->approveValidRows($owner, $op->fresh());
        $this->assertSame(0, $res2['approved']);
        $this->assertSame(52, (int) ProductVariant::sum('stock_quantity'));
    }

    public function test_partial_invalid_group_is_not_partially_approved(): void
    {
        $owner = $this->makeOwner();
        $rows = [
            ['GRP-BAD', 'BAD-1', '', 'منتج', 'Bad Group', 'מוצר', 'Dior', 'Perfumes', '50ml', '100', '80', '5', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Perfume'],
            ['GRP-BAD', 'BAD-2', '', 'منتج', 'Bad Group', 'מוצר', 'Dior', 'Perfumes', '100ml', '150', '120', '-3', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Perfume'],
        ];
        $service = app(ProductImportExportService::class);
        $op = $service->stageUpload($owner, $this->buildXlsx($rows), false);

        $this->assertSame(1, $op->valid_rows);
        $this->assertSame(1, $op->invalid_rows);

        $res = $service->approveValidRows($owner, $op);
        $this->assertSame(0, $res['approved']);
        $this->assertSame(1, $res['skipped']);
        $this->assertSame(0, Product::count());
    }
}
