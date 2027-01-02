<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ProductImportExportService;
use App\Support\Cu03ExcelContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Fix027ImportMappingTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'FIX027 Owner',
            'username' => 'fix027-owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeXlsx(array $rows, bool $includeProductTypeHeader = true): UploadedFile
    {
        $wb = new Spreadsheet;
        $sheet = $wb->getActiveSheet();
        $sheet->setTitle(Cu03ExcelContract::SHEET_PRODUCTS);
        $headers = array_values(Cu03ExcelContract::HEADERS);
        if (! $includeProductTypeHeader) {
            array_pop($headers);
        }
        foreach ($headers as $cIdx => $header) {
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
        $path = tempnam(sys_get_temp_dir(), 'fix027_').'.xlsx';
        (new Xlsx($wb))->save($path);

        return new UploadedFile($path, 'fix027.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_imports_perfume_bakhoor_gift_box_with_new_brand_linked_to_all_and_round_trips(): void
    {
        $owner = $this->makeOwner();
        $rows = [
            ['', 'QA27-PERF-100', '0011122233301', 'عطر', 'QA Perfume', 'בושם', 'QA Test Brand', 'Perfumes', '100ml', '200', '150', '5', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'عطور'],
            ['', 'QA27-BAKH-050', '0011122233302', 'بخور', 'QA Bakhoor', 'קטורת', 'QA Test Brand', 'Bakhoor', '50g', '120', '90', '4', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'بخور'],
            ['', 'QA27-BOX-STD', '0011122233303', 'بوكس', 'QA Gift Box', 'מארז', 'QA Test Brand', 'Gift Boxes', 'Standard', '300', '220', '3', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'بوكس'],
        ];

        $service = app(ProductImportExportService::class);
        $op = $service->stageUpload($owner, $this->makeXlsx($rows), false);

        $this->assertSame(3, $op->valid_rows);
        $this->assertSame(0, $op->invalid_rows);

        $res = $service->approveValidRows($owner, $op);
        $this->assertSame(3, $res['approved']);
        $this->assertSame(1, Brand::count());
        $brandId = Brand::firstOrFail()->id;

        $this->assertSame('perfume', ProductVariant::where('sku', 'QA27-PERF-100')->firstOrFail()->product->product_type);
        $this->assertSame('bakhoor', ProductVariant::where('sku', 'QA27-BAKH-050')->firstOrFail()->product->product_type);
        $this->assertSame('gift_box', ProductVariant::where('sku', 'QA27-BOX-STD')->firstOrFail()->product->product_type);

        // Brand linked to ALL 3 products including Bakhoor and Gift Box
        $this->assertSame(3, Product::where('brand_id', $brandId)->count());

        // Export verifies AG (column 33) contains Perfume, Bakhoor, Gift Box
        $exportRes = $this->actingAs($owner)->post(route('admin.products.import-export.export'), ['mode' => 'zero_stock']);
        $exportRes->assertOk();
        $wb = IOFactory::load($exportRes->baseResponse->getFile()->getPathname());
        $sheet = $wb->getSheetByName(Cu03ExcelContract::SHEET_PRODUCTS);
        $this->assertSame('Perfume', (string) $sheet->getCell('AG2')->getValue());
        $this->assertSame('Bakhoor', (string) $sheet->getCell('AG3')->getValue());
        $this->assertSame('Gift Box', (string) $sheet->getCell('AG4')->getValue());
    }

    public function test_rejects_unknown_product_type_and_legacy_32_col_new_product_until_corrected(): void
    {
        $owner = $this->makeOwner();
        $service = app(ProductImportExportService::class);

        $badTypeRow = [
            ['', 'QA27-BAD', '', 'منتج', 'Bad Type', 'מוצר', 'Dior', 'Perfumes', '50ml', '100', '80', '1', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'UnknownType'],
        ];
        $opBad = $service->stageUpload($owner, $this->makeXlsx($badTypeRow), false);
        $this->assertSame(0, $opBad->valid_rows);
        $this->assertSame(1, $opBad->invalid_rows);

        // Legacy 32-column workbook without product_type column
        $legacyRow = [
            ['', 'QA27-LEG', '', 'بخور قديم', 'Legacy Bakhoor', 'קטורת', 'Dior', 'Bakhoor', '50g', '100', '80', '2', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        ];
        $opLegacy = $service->stageUpload($owner, $this->makeXlsx($legacyRow, false), false);
        $this->assertSame(0, $opLegacy->valid_rows);
        $this->assertSame(1, $opLegacy->invalid_rows);

        // Correcting product_type in review screen makes it valid and approves as bakhoor
        $row = $opLegacy->rows()->firstOrFail();
        $updated = $service->correctRow($opLegacy, $row, ['product_type' => 'Bakhoor']);
        $this->assertSame('valid', $updated->status);
        $res = $service->approveValidRows($owner, $opLegacy->fresh());
        $this->assertSame(1, $res['approved']);
        $this->assertSame('bakhoor', ProductVariant::where('sku', 'QA27-LEG')->firstOrFail()->product->product_type);
    }
}
