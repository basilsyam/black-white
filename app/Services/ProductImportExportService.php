<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductImportOperation;
use App\Models\ProductImportRow;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\CatalogInputNormalizer;
use App\Support\CatalogPriceInput;
use App\Support\Cu03ExcelContract;
use App\Support\Money;
use App\Support\PublicCatalogCache;
use App\Support\RequestSchema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

class ProductImportExportService
{
    public const MAX_FILE_BYTES = 15 * 1024 * 1024; // 15 MB

    public const MAX_ROWS = 12000;

    public const MAX_UNCOMPRESSED_BYTES = 120 * 1024 * 1024; // 120 MB ZIP bomb guard

    public function __construct(
        private InventoryService $inventory,
        private ClassificationService $classifications,
    ) {}

    /**
     * Validate XLSX file archive safety (ZIP signature, size, bomb ratio, no macros).
     */
    public function assertSafeXlsx(string $path, int $fileSize): void
    {
        if ($fileSize <= 0 || $fileSize > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages(['file' => __('cu03.import.invalid_file_size')]);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => __('cu03.import.invalid_archive')]);
        }

        $uncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (! $stat) {
                continue;
            }
            $name = strtolower((string) $stat['name']);
            if (str_contains($name, '..') || str_starts_with($name, '/') || str_starts_with($name, '\\')) {
                $zip->close();
                throw ValidationException::withMessages(['file' => __('cu03.import.invalid_archive')]);
            }
            if (str_ends_with($name, 'vbaproject.bin')) {
                $zip->close();
                throw ValidationException::withMessages(['file' => __('cu03.import.macros_forbidden')]);
            }
            $uncompressed += (int) ($stat['size'] ?? 0);
            if ($uncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();
                throw ValidationException::withMessages(['file' => __('cu03.import.archive_too_large')]);
            }
        }
        $zip->close();
    }

    /**
     * Parse an uploaded XLSX into a durable draft preview operation (NO live DB mutations!).
     */
    public function stageUpload(User $actor, UploadedFile $file, bool $confirmReimport = false): ProductImportOperation
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext !== 'xlsx') {
            throw ValidationException::withMessages(['file' => __('cu03.import.xlsx_only')]);
        }

        $this->assertSafeXlsx($file->getRealPath(), (int) $file->getSize());

        $uuid = (string) Str::uuid();
        $storedPath = $file->storeAs('private/cu03-imports', "{$uuid}.xlsx");

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([Cu03ExcelContract::SHEET_PRODUCTS]);
        $spreadsheet = $reader->load($file->getRealPath());
        $sheet = $spreadsheet->getSheetByName(Cu03ExcelContract::SHEET_PRODUCTS);
        if ($sheet === null) {
            Storage::delete($storedPath);
            throw ValidationException::withMessages(['file' => __('cu03.import.missing_products_sheet')]);
        }

        $highestRow = min($sheet->getHighestDataRow(), self::MAX_ROWS + 1);
        $expectedHeaders = Cu03ExcelContract::orderedHeaders();
        $actualHeaders = [];
        for ($col = 1; $col <= count($expectedHeaders); $col++) {
            $coord = Coordinate::stringFromColumnIndex($col).'1';
            $actualHeaders[] = Cu03ExcelContract::normalizeCellString($sheet->getCell($coord)->getValue());
        }

        $columnKeys = Cu03ExcelContract::COLUMN_KEYS;
        while (count($expectedHeaders) > 31 && (end($actualHeaders) === null || end($actualHeaders) === '')) {
            array_pop($actualHeaders);
            array_pop($expectedHeaders);
            array_pop($columnKeys);
        }
        if ($actualHeaders !== $expectedHeaders) {
            Storage::delete($storedPath);
            throw ValidationException::withMessages(['file' => __('cu03.import.invalid_headers')]);
        }

        $rawRows = [];
        for ($r = 2; $r <= $highestRow; $r++) {
            $rowAssoc = [];
            $allEmpty = true;
            foreach ($columnKeys as $idx => $key) {
                $coord = Coordinate::stringFromColumnIndex($idx + 1).$r;
                $raw = $sheet->getCell($coord)->getValue();
                $val = Cu03ExcelContract::normalizeCellString($raw);
                if ($val !== '') {
                    $allEmpty = false;
                }
                $rowAssoc[$key] = $val;
            }
            if ($allEmpty) {
                continue;
            }
            $rawRows[$r] = $rowAssoc;
        }
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return DB::transaction(function () use ($actor, $file, $storedPath, $uuid, $rawRows, $confirmReimport) {
            $op = ProductImportOperation::create([
                'operation_uuid' => $uuid,
                'created_by' => $actor->id,
                'original_filename' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
                'storage_path' => $storedPath,
                'template_version' => Cu03ExcelContract::TEMPLATE_VERSION,
                'mode' => 'standard',
                'status' => ProductImportOperation::STATUS_DRAFT,
                'total_rows' => count($rawRows),
                'reimport_confirmed' => $confirmReimport,
            ]);

            $seenSkus = [];
            $seenBarcodes = [];
            $existingVariants = ProductVariant::withTrashed()
                ->with('product')
                ->whereIn('sku', array_values(array_filter(array_column($rawRows, 'sku'))))
                ->get()
                ->keyBy('sku');
            $existingBarcodes = ProductVariant::withTrashed()
                ->whereIn('barcode', array_values(array_filter(array_column($rawRows, 'barcode'), fn ($b) => $b !== '' && ! Cu03ExcelContract::isSentinelN($b))))
                ->get()
                ->keyBy('barcode');
            $brands = Brand::withTrashed()->get();
            $categories = Category::withTrashed()->get();

            $validCount = 0;
            $invalidCount = 0;
            $insertBatch = [];
            $now = now();

            foreach ($rawRows as $rowNum => $rowData) {
                $validation = $this->validateRow(
                    $rowData,
                    $existingVariants,
                    $existingBarcodes,
                    $brands,
                    $categories,
                    $seenSkus,
                    $seenBarcodes
                );

                if ($rowData['sku'] !== '') {
                    $seenSkus[$rowData['sku']] = $rowNum;
                }
                if ($rowData['barcode'] !== '' && ! Cu03ExcelContract::isSentinelN($rowData['barcode'])) {
                    $seenBarcodes[$rowData['barcode']] = $rowNum;
                }

                $isValid = $validation['errors'] === [];
                $isValid ? $validCount++ : $invalidCount++;

                $insertBatch[] = [
                    'operation_id' => $op->id,
                    'row_number' => $rowNum,
                    'group_code' => $rowData['group_code'] !== '' ? $rowData['group_code'] : null,
                    'sku' => $rowData['sku'] !== '' ? $rowData['sku'] : null,
                    'barcode' => $rowData['barcode'] !== '' ? $rowData['barcode'] : null,
                    'action' => $validation['action'],
                    'status' => $isValid ? 'valid' : 'invalid',
                    'original_values' => json_encode($rowData, JSON_UNESCAPED_UNICODE),
                    'database_values' => json_encode($validation['database_values'], JSON_UNESCAPED_UNICODE),
                    'proposed_values' => json_encode($validation['proposed_values'], JSON_UNESCAPED_UNICODE),
                    'corrected_values' => null,
                    'errors' => json_encode($validation['errors'], JSON_UNESCAPED_UNICODE),
                    'warnings' => json_encode($validation['warnings'], JSON_UNESCAPED_UNICODE),
                    'is_corrected' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($insertBatch) >= 250) {
                    ProductImportRow::insert($insertBatch);
                    $insertBatch = [];
                }
            }

            if ($insertBatch !== []) {
                ProductImportRow::insert($insertBatch);
            }

            $op->update([
                'status' => ProductImportOperation::STATUS_VALIDATED,
                'valid_rows' => $validCount,
                'invalid_rows' => $invalidCount,
            ]);

            return $op->refresh();
        });
    }

    /**
     * Inline update of one preview row field(s) before approval.
     *
     * @param  array<string, mixed>  $changes
     */
    public function correctRow(ProductImportOperation $operation, ProductImportRow $row, array $changes): ProductImportRow
    {
        if ($row->operation_id !== $operation->id || $row->status === 'approved') {
            throw ValidationException::withMessages(['row' => __('cu03.import.row_locked')]);
        }

        $allowed = array_intersect_key($changes, array_flip(Cu03ExcelContract::COLUMN_KEYS));
        $mergedCorrected = array_replace(is_array($row->corrected_values) ? $row->corrected_values : [], array_map(
            fn ($v) => Cu03ExcelContract::normalizeCellString($v),
            $allowed
        ));
        $effective = array_replace(is_array($row->original_values) ? $row->original_values : [], $mergedCorrected);

        $existingVariants = ProductVariant::withTrashed()->with('product')
            ->where('sku', $effective['sku'] ?? '')->get()->keyBy('sku');
        $existingBarcodes = ProductVariant::withTrashed()
            ->where('barcode', $effective['barcode'] ?? '')->get()->keyBy('barcode');
        $brands = Brand::withTrashed()->get();
        $categories = Category::withTrashed()->get();

        $validation = $this->validateRow($effective, $existingVariants, $existingBarcodes, $brands, $categories, [], []);
        $isValid = $validation['errors'] === [];

        $row->update([
            'group_code' => $effective['group_code'] !== '' ? $effective['group_code'] : null,
            'sku' => $effective['sku'] !== '' ? $effective['sku'] : null,
            'barcode' => $effective['barcode'] !== '' ? $effective['barcode'] : null,
            'action' => $validation['action'],
            'status' => $isValid ? 'valid' : 'invalid',
            'database_values' => $validation['database_values'],
            'proposed_values' => $validation['proposed_values'],
            'corrected_values' => $mergedCorrected,
            'errors' => $validation['errors'],
            'warnings' => $validation['warnings'],
            'is_corrected' => true,
        ]);

        $this->refreshOperationCounts($operation);

        return $row->refresh();
    }

    /**
     * Approve all currently valid rows in bounded per-group transactions.
     * Already-approved rows are NEVER re-applied (idempotent).
     *
     * @return array{approved: int, failed: int, skipped: int}
     */
    public function approveValidRows(User $actor, ProductImportOperation $operation): array
    {
        $invalidGroupCodes = ProductImportRow::query()
            ->where('operation_id', $operation->id)
            ->where('status', 'invalid')
            ->whereNotNull('group_code')
            ->where('group_code', '!=', '')
            ->pluck('group_code')
            ->unique()
            ->all();

        $allValidRows = ProductImportRow::query()
            ->where('operation_id', $operation->id)
            ->where('status', 'valid')
            ->orderBy('row_number')
            ->get();

        $rows = $allValidRows->reject(fn (ProductImportRow $r) => $r->group_code && in_array($r->group_code, $invalidGroupCodes, true))->values();
        $skipped = $allValidRows->count() - $rows->count();

        $approved = 0;
        $failed = 0;
        $relatedQueue = [];

        // Preload lookup maps ONCE before processing all groups (eliminates N+1 reloads per row).
        $brandsCache = Brand::withTrashed()->get();
        $categoriesCache = Category::withTrashed()->get();
        $variantsBySku = ProductVariant::withTrashed()
            ->with('product')
            ->whereIn('sku', $rows->pluck('sku')->filter()->unique()->all())
            ->get()
            ->keyBy('sku');

        // Group rows by group_code (or unique per-row key if empty).
        $groups = $rows->groupBy(fn (ProductImportRow $r) => $r->group_code ? "g:{$r->group_code}" : "r:{$r->id}");

        foreach ($groups as $groupRows) {
            try {
                DB::transaction(function () use ($actor, $operation, $groupRows, $brandsCache, $categoriesCache, $variantsBySku, &$approved, &$relatedQueue) {
                    foreach ($groupRows as $row) {
                        $lockedRow = ProductImportRow::whereKey($row->id)->lockForUpdate()->first();
                        if (! $lockedRow || $lockedRow->status === 'approved') {
                            continue;
                        }

                        $effective = $lockedRow->effectiveValues();
                        $sku = $effective['sku'];
                        $existingVariant = $variantsBySku->get($sku)
                            ? ProductVariant::withTrashed()->with('product')->whereKey($variantsBySku->get($sku)->id)->lockForUpdate()->first()
                            : ProductVariant::withTrashed()->with('product')->where('sku', $sku)->lockForUpdate()->first();

                        $brand = $this->resolveOrCreateBrand($effective['brand'], $brandsCache);
                        if ($effective['brand'] !== '' && $brand === null) {
                            throw new \RuntimeException('Brand could not be resolved or created.');
                        }
                        $category = $this->matchCategory($effective['main_category'], $categoriesCache);

                        $isCreate = $existingVariant === null;
                        if ($isCreate) {
                            $groupCode = $effective['group_code'] !== '' ? $effective['group_code'] : null;
                            $product = $groupCode ? Product::where('group_code', $groupCode)->first() : null;

                            $retailAgorot = CatalogPriceInput::amount($effective['retail_price']);
                            $wholesaleAgorot = CatalogPriceInput::amount($effective['wholesale_price']);
                            $audience = CatalogPriceInput::audience($retailAgorot, $wholesaleAgorot);
                            $retailBps = CatalogPriceInput::discount($effective['retail_discount']);
                            $wholesaleBps = CatalogPriceInput::discount($effective['wholesale_discount']);

                            if ($product === null) {
                                $nameEn = $effective['name_en'];
                                $slugBase = Str::slug($nameEn) ?: 'product-'.Str::random(6);
                                $uniqueSuffix = Str::lower(Str::random(5));
                                $productType = Cu03ExcelContract::resolveProductType($effective['product_type'] ?? '');
                                if ($productType === null) {
                                    throw new \RuntimeException(__('cu03.import.product_type_required'));
                                }

                                $product = Product::create([
                                    'internal_code' => 'IMP-'.strtoupper(Str::random(8)),
                                    'group_code' => $groupCode,
                                    'audience' => $audience,
                                    'product_type' => $productType,
                                    'brand_id' => $brand?->id,
                                    'name_en' => $nameEn,
                                    'name_ar' => $effective['name_ar'] !== '' ? $effective['name_ar'] : $nameEn,
                                    'name_he' => $effective['name_he'] !== '' ? $effective['name_he'] : $nameEn,
                                    'slug_en' => "{$slugBase}-en-{$uniqueSuffix}",
                                    'slug_ar' => "{$slugBase}-ar-{$uniqueSuffix}",
                                    'slug_he' => "{$slugBase}-he-{$uniqueSuffix}",
                                    // Strict per-locale descriptions (never copy English)
                                    'description_ar' => $effective['description_ar'] !== '' ? $effective['description_ar'] : null,
                                    'description_en' => $effective['description_en'] !== '' ? $effective['description_en'] : null,
                                    'description_he' => $effective['description_he'] !== '' ? $effective['description_he'] : null,
                                    'specifications' => $this->buildFragranceNotes($productType, [], $effective),
                                    'publication_status' => 'draft', // New imports remain drafts until images added & explicitly published!
                                    'stock_display_mode' => 'available_label',
                                ]);

                                if ($category !== null) {
                                    $product->categories()->syncWithoutDetaching([$category->id]);
                                }
                            } else {
                                if ($product->audience !== $audience) {
                                    throw new \RuntimeException(__('cu03.errors.audience_mismatch'));
                                }
                            }

                            $barcode = ($effective['barcode'] !== '' && ! Cu03ExcelContract::isSentinelN($effective['barcode']))
                                ? $effective['barcode']
                                : null;

                            $variant = $product->variants()->create([
                                'sku' => $sku,
                                'barcode' => $barcode,
                                'label_ar' => $effective['size'] !== '' ? $effective['size'] : 'Standard',
                                'label_en' => $effective['size'] !== '' ? $effective['size'] : 'Standard',
                                'label_he' => $effective['size'] !== '' ? $effective['size'] : 'Standard',
                                'retail_price_agorot' => $retailAgorot,
                                'wholesale_price_agorot' => $wholesaleAgorot,
                                'retail_discount_bps' => $retailAgorot === null ? 0 : $retailBps,
                                'wholesale_discount_bps' => $wholesaleAgorot === null ? 0 : $wholesaleBps,
                                'stock_quantity' => 0,
                                'is_active' => true,
                            ]);
                        } else {
                            $variant = $existingVariant;
                            $product = $variant->product;

                            $updates = [];
                            if ($effective['name_en'] !== '') {
                                $updates['name_en'] = $effective['name_en'];
                            }
                            if ($effective['name_ar'] !== '') {
                                $updates['name_ar'] = $effective['name_ar'];
                            }
                            if ($effective['name_he'] !== '') {
                                $updates['name_he'] = $effective['name_he'];
                            }
                            if ($brand !== null) {
                                $updates['brand_id'] = $brand->id;
                            }
                            $resolvedType = Cu03ExcelContract::resolveProductType($effective['product_type'] ?? '');
                            if ($resolvedType !== null && $resolvedType !== $product->product_type) {
                                $updates['product_type'] = $resolvedType;
                            }
                            foreach (['ar', 'en', 'he'] as $loc) {
                                $dVal = $effective["description_{$loc}"] ?? '';
                                if (Cu03ExcelContract::isSentinelN($dVal)) {
                                    $updates["description_{$loc}"] = null;
                                } elseif ($dVal !== '') {
                                    $updates["description_{$loc}"] = $dVal;
                                }
                            }
                            if ($product->product_type === 'perfume') {
                                $updates['specifications'] = $this->buildFragranceNotes('perfume', is_array($product->specifications) ? $product->specifications : [], $effective);
                            }

                            $vUpdates = [];
                            if ($effective['size'] !== '') {
                                $vUpdates['label_ar'] = $effective['size'];
                                $vUpdates['label_en'] = $effective['size'];
                                $vUpdates['label_he'] = $effective['size'];
                            }
                            if ($effective['barcode'] !== '') {
                                $vUpdates['barcode'] = Cu03ExcelContract::isSentinelN($effective['barcode']) ? null : $effective['barcode'];
                            }
                            if ($effective['retail_price'] !== '') {
                                $vUpdates['retail_price_agorot'] = CatalogPriceInput::amount($effective['retail_price']);
                            }
                            if ($effective['wholesale_price'] !== '') {
                                $vUpdates['wholesale_price_agorot'] = CatalogPriceInput::amount($effective['wholesale_price']);
                            }
                            if ($effective['retail_discount'] !== '') {
                                $vUpdates['retail_discount_bps'] = CatalogPriceInput::discount($effective['retail_discount']);
                            }
                            if ($effective['wholesale_discount'] !== '') {
                                $vUpdates['wholesale_discount_bps'] = CatalogPriceInput::discount($effective['wholesale_discount']);
                            }

                            if ($vUpdates !== []) {
                                $newRetail = array_key_exists('retail_price_agorot', $vUpdates) ? $vUpdates['retail_price_agorot'] : $variant->retail_price_agorot;
                                $newWholesale = array_key_exists('wholesale_price_agorot', $vUpdates) ? $vUpdates['wholesale_price_agorot'] : $variant->wholesale_price_agorot;
                                $newAudience = CatalogPriceInput::audience($newRetail, $newWholesale);
                                if ($product->audience !== null && $product->audience !== $newAudience && $newAudience !== 'both') {
                                    $this->assertNoConflictingActiveOffers($product, $newAudience);
                                }
                                $updates['audience'] = $newAudience;
                                $variant->update($vUpdates);
                            }
                            if ($updates !== []) {
                                $product->update($updates);
                            }
                            if ($category !== null) {
                                $product->categories()->syncWithoutDetaching([$category->id]);
                            }
                        }

                        // Sync additional categories (columns 15..18) supporting parent:child / :: chains
                        $extraCategoryIds = [];
                        foreach (['classification_1', 'classification_2', 'classification_3', 'classification_4'] as $ck) {
                            $cv = $effective[$ck] ?? '';
                            if ($cv === '' || Cu03ExcelContract::isSentinelN($cv)) {
                                continue;
                            }
                            $leafCategory = $this->resolveCategoryChain($cv, $categoriesCache);
                            if ($leafCategory !== null) {
                                $extraCategoryIds[] = $leafCategory->id;
                            }
                        }
                        if ($extraCategoryIds !== []) {
                            $product->categories()->syncWithoutDetaching(array_values(array_unique($extraCategoryIds)));
                        }

                        // Added quantity via InventoryService with durable idempotency key!
                        $addedQty = $effective['added_quantity'] !== '' ? (int) $effective['added_quantity'] : 0;
                        if ($addedQty > 0) {
                            $idemKey = "cu03-import:{$operation->operation_uuid}:row:{$lockedRow->row_number}:variant:{$variant->id}:add";
                            $this->inventory->adjust(
                                $actor,
                                $variant->fresh(),
                                'addition',
                                $addedQty,
                                "CU03 Excel Import ({$operation->operation_uuid} row #{$lockedRow->row_number})",
                                $idemKey
                            );
                        }

                        // Queue related product SKU resolution for end of batch (supports same-batch targets!)
                        $relSkus = $effective['related_product_skus'] ?? '';
                        if ($relSkus !== '') {
                            $relatedQueue[$product->id] = $relSkus;
                        }
                        $sectionNames = trim((string) ($effective['home_sections'] ?? ''));
                        if ($sectionNames !== '') {
                            $sections = app(HomepageSectionService::class);
                            $sections->productMemberships($product, Cu03ExcelContract::isSentinelN($sectionNames) ? [] : $sections->resolveNames($sectionNames));
                        }

                        $lockedRow->update([
                            'status' => 'approved',
                            'approved_product_id' => $product->id,
                            'approved_variant_id' => $variant->id,
                            'approved_at' => now(),
                            'error_message' => null,
                        ]);
                        $approved++;
                    }
                }, 3);
            } catch (\Throwable $e) {
                $brandsCache = Brand::withTrashed()->get();
                $categoriesCache = Category::withTrashed()->get();
                $failed += $groupRows->count();
                foreach ($groupRows as $row) {
                    $row->update([
                        'status' => 'failed',
                        'error_message' => Str::limit($e->getMessage(), 500),
                    ]);
                }
            }
        }

        // Resolve directional manual related products across the whole batch.
        if ($relatedQueue !== [] && RequestSchema::hasTable('product_related_products')) {
            $allTargets = [];
            foreach ($relatedQueue as $pid => $rawList) {
                if (Cu03ExcelContract::isSentinelN($rawList)) {
                    DB::table('product_related_products')->where('product_id', $pid)->delete();

                    continue;
                }
                $skus = array_values(array_unique(array_filter(array_map('trim', explode(',', $rawList)))));
                $allTargets = array_merge($allTargets, $skus);
            }
            $skuMap = $allTargets !== []
                ? ProductVariant::whereIn('sku', array_unique($allTargets))->pluck('product_id', 'sku')->all()
                : [];
            foreach ($relatedQueue as $pid => $rawList) {
                if (Cu03ExcelContract::isSentinelN($rawList)) {
                    continue;
                }
                $skus = array_values(array_unique(array_filter(array_map('trim', explode(',', $rawList)))));
                $syncData = [];
                $order = 0;
                foreach ($skus as $targetSku) {
                    $targetPid = $skuMap[$targetSku] ?? null;
                    if ($targetPid !== null && (int) $targetPid !== (int) $pid && ! isset($syncData[$targetPid])) {
                        $syncData[$targetPid] = ['sort_order' => $order++];
                    }
                }
                Product::find($pid)?->relatedProducts()->sync($syncData);
            }
        }

        $this->refreshOperationCounts($operation);
        PublicCatalogCache::forgetBrands();
        PublicCatalogCache::forgetCategories();

        return ['approved' => $approved, 'failed' => $failed, 'skipped' => $skipped];
    }

    /**
     * Build an official 4-sheet 31-column XLSX workbook (template or product export).
     *
     * @param  string  $mode  template | zero_stock | actual_stock | unresolved
     * @param  iterable<int, Product>|iterable<int, ProductImportRow>  $records
     */
    public function buildWorkbook(string $mode, iterable $records = []): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(Cu03ExcelContract::SHEET_PRODUCTS);

        // Header row (strict canonical 31-column order)
        foreach (Cu03ExcelContract::orderedHeaders() as $idx => $header) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit("{$col}1", $header, DataType::TYPE_STRING);
        }

        $rowIdx = 2;
        if ($mode === 'unresolved') {
            $errorSheet = $spreadsheet->createSheet();
            $errorSheet->setTitle('Errors');
            $errorSheet->setCellValue('A1', 'Row');
            $errorSheet->setCellValue('B1', 'SKU');
            $errorSheet->setCellValue('C1', 'Errors');
            $errRow = 2;
            foreach ($records as $importRow) {
                $eff = $importRow->effectiveValues();
                foreach (Cu03ExcelContract::COLUMN_KEYS as $cIdx => $key) {
                    $col = Coordinate::stringFromColumnIndex($cIdx + 1);
                    $sheet->setCellValueExplicit(
                        "{$col}{$rowIdx}",
                        Cu03ExcelContract::sanitizeCellValue($eff[$key] ?? ''),
                        DataType::TYPE_STRING
                    );
                }
                $errorSheet->setCellValue("A{$errRow}", $importRow->row_number);
                $errorSheet->setCellValueExplicit("B{$errRow}", Cu03ExcelContract::sanitizeCellValue($importRow->sku), DataType::TYPE_STRING);
                $errorSheet->setCellValueExplicit("C{$errRow}", Cu03ExcelContract::sanitizeCellValue(implode('; ', (array) $importRow->errors)), DataType::TYPE_STRING);
                $rowIdx++;
                $errRow++;
            }
        } elseif ($mode !== 'template') {
            foreach ($records as $product) {
                $sortedCats = $product->categories->sortBy('id')->values();
                $catName = $sortedCats->first()?->name_en ?? '';
                $brandName = $product->brand?->name_en ?? '';
                $specs = is_array($product->specifications) ? $product->specifications : [];
                $extraCats = $sortedCats->slice(1, 4)->map(fn (Category $c) => $this->formatCategoryChain($c))->values()->all();
                $relSkus = RequestSchema::hasTable('product_related_products')
                    ? $product->relatedProducts->map(fn ($rp) => $rp->variants->first()?->sku)->filter()->implode(', ')
                    : '';

                foreach ($product->variants as $variant) {
                    $qtyValue = $mode === 'actual_stock' ? (string) $variant->stock_quantity : '0';
                    $groupCode = $product->group_code ?: ($product->variants->count() > 1 ? ($product->internal_code ?: "PRD-{$product->id}") : '');
                    $data = [
                        'group_code' => $groupCode,
                        'sku' => $variant->sku,
                        'barcode' => $variant->barcode ?? '',
                        'name_ar' => $product->name_ar ?? '',
                        'name_en' => $product->name_en ?? '',
                        'name_he' => $product->name_he ?? '',
                        'brand' => $brandName,
                        'main_category' => $catName,
                        'size' => $variant->label_en ?? $variant->label_ar ?? '',
                        'retail_price' => $variant->retail_price_agorot !== null ? Money::fromAgorot($variant->retail_price_agorot) : 'N',
                        'wholesale_price' => $variant->wholesale_price_agorot !== null ? Money::fromAgorot($variant->wholesale_price_agorot) : 'N',
                        'added_quantity' => $qtyValue,
                        'retail_discount' => $variant->retail_discount_bps > 0 ? rtrim(rtrim(number_format($variant->retail_discount_bps / 100, 2, '.', ''), '0'), '.') : '',
                        'wholesale_discount' => $variant->wholesale_discount_bps > 0 ? rtrim(rtrim(number_format($variant->wholesale_discount_bps / 100, 2, '.', ''), '0'), '.') : '',
                        'classification_1' => $extraCats[0] ?? '',
                        'classification_2' => $extraCats[1] ?? '',
                        'classification_3' => $extraCats[2] ?? '',
                        'classification_4' => $extraCats[3] ?? '',
                        'top_notes_ar' => $specs['top_notes_ar'] ?? '',
                        'top_notes_en' => $specs['top_notes_en'] ?? '',
                        'top_notes_he' => $specs['top_notes_he'] ?? '',
                        'heart_notes_ar' => $specs['heart_notes_ar'] ?? '',
                        'heart_notes_en' => $specs['heart_notes_en'] ?? '',
                        'heart_notes_he' => $specs['heart_notes_he'] ?? '',
                        'base_notes_ar' => $specs['base_notes_ar'] ?? '',
                        'base_notes_en' => $specs['base_notes_en'] ?? '',
                        'base_notes_he' => $specs['base_notes_he'] ?? '',
                        'description_ar' => $product->description_ar ?? '',
                        'description_en' => $product->description_en ?? '',
                        'description_he' => $product->description_he ?? '',
                        'related_product_skus' => $relSkus,
                        'home_sections' => RequestSchema::hasTable('homepage_sections')
                            ? $product->homeSections
                                ->whereNull('system_key')
                                ->filter(fn ($s) => in_array($s->source, ['manual', 'mixed'], true))
                                ->pluck('name_en')
                                ->filter()
                                ->unique()
                                ->implode(' | ') : '',
                        'product_type' => Cu03ExcelContract::exportProductType($product->product_type),
                    ];

                    foreach (Cu03ExcelContract::COLUMN_KEYS as $cIdx => $key) {
                        $col = Coordinate::stringFromColumnIndex($cIdx + 1);
                        $sheet->setCellValueExplicit(
                            "{$col}{$rowIdx}",
                            Cu03ExcelContract::sanitizeCellValue($data[$key]),
                            DataType::TYPE_STRING
                        );
                    }
                    $rowIdx++;
                }
            }
        }

        // Sheet 2: أمثلة
        $examples = $spreadsheet->createSheet();
        $examples->setTitle(Cu03ExcelContract::SHEET_EXAMPLES);
        $examples->setCellValue('A1', 'Example rows are for reference only and are NEVER imported.');
        foreach (array_values(Cu03ExcelContract::HEADERS) as $cIdx => $header) {
            $col = Coordinate::stringFromColumnIndex($cIdx + 1);
            $examples->setCellValueExplicit("{$col}2", $header, DataType::TYPE_STRING);
        }
        $exampleRows = [
            ['', 'EX-PERF-01', '1111111111111', 'عطر مثال', 'Example Perfume', 'בושם לדוגמה', 'Dior', 'Perfumes', '100ml', '250.00', '180.00', '0', '', '', 'Perfumes : Female', '', '', '', '', '', '', '', '', '', '', '', '', 'وصف', 'Description', 'תיאור', '', '', 'Perfume'],
            ['GRP-MULTI-01', 'EX-MULTI-50', '2222222222221', 'عطر متعدد الأحجام', 'Multi-Size Perfume', 'בושם מרובה גדלים', 'Dior', 'Perfumes', '50ml', '180.00', '130.00', '10', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Perfume'],
            ['GRP-MULTI-01', 'EX-MULTI-100', '2222222222222', 'عطر متعدد الأحجام', 'Multi-Size Perfume', 'בושם מרובה גדלים', 'Dior', 'Perfumes', '100ml', '260.00', '190.00', '5', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Perfume'],
            ['', 'EX-BAKH-01', '3333333333331', 'بخور فاخر', 'Luxury Bakhoor', 'קטורת יוקרתית', 'B&W', 'Bakhoor', '50g', '120.00', '85.00', '0', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Bakhoor'],
            ['', 'EX-BOX-01', '4444444444441', 'بوكس هدية', 'Gift Box', 'מארז מתנה', 'B&W', 'Gift Boxes', 'Standard', '320.00', '240.00', '0', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Gift Box'],
            ['', 'EX-CAT-01', '', 'عطر بفئات متعددة', 'Multi-Category Perfume', 'בושם רב-קטגוריות', 'Dior', 'Perfumes', '75ml', '210.00', 'N', '0', '', '', 'Perfumes : Male', 'Perfumes : Female', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'EX-PERF-01', 'Featured Perfumes | Selected Products', 'Perfume'],
            ['', 'EX-EDIT-01', 'N', 'تعديل منتج موجود', 'Edit Existing Product', 'עריכת מוצר קיים', 'Dior', 'Perfumes', '100ml', '230.00', '170.00', '0', 'N', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'N', 'N', ''],
        ];
        foreach ($exampleRows as $rOffset => $exRow) {
            $rNum = 3 + $rOffset;
            foreach ($exRow as $cIdx => $val) {
                $col = Coordinate::stringFromColumnIndex($cIdx + 1);
                $examples->setCellValueExplicit("{$col}{$rNum}", (string) $val, DataType::TYPE_STRING);
            }
        }

        // Sheet 3: التعليمات
        $instructions = $spreadsheet->createSheet();
        $instructions->setTitle(Cu03ExcelContract::SHEET_INSTRUCTIONS);
        $locale = in_array(app()->getLocale(), ['ar', 'en', 'he'], true) ? app()->getLocale() : 'ar';
        $instructionLines = match ($locale) {
            'ar' => [
                'إصدار القالب: '.Cu03ExcelContract::TEMPLATE_VERSION.' (33 عمودًا)',
                'يتم استيراد ورقة "'.Cu03ExcelContract::SHEET_PRODUCTS.'" فقط ولا يتم استيراد ورقة الأمثلة.',
                'كمية الإضافة تُضاف إلى المخزون الحالي (0 = بدون إضافة). تصدير المخزون الفعلي مخصص للجرد فقط.',
                'استخدم N للسعر غير المتوفر، أو لمسح الباركود أو الخصم أو الملاحظات أو المنتجات المرتبطة أو أقسام العرض اليدوية.',
                'الخلايا الفارغة تحافظ على القيم الحالية عند التعديل. استخدم | للفصل بين أقسام العرض (مثال: Featured Perfumes | Selected Products).',
                'استخدم نفس رمز المجموعة عبر الصفوف لربط عدة أحجام بمنتج واحد، وصيغة Parent : Child للفئات الفرعية.',
            ],
            'he' => [
                'גרסת תבנית: '.Cu03ExcelContract::TEMPLATE_VERSION.' (33 עמודות)',
                'רק גיליון "'.Cu03ExcelContract::SHEET_PRODUCTS.'" מיובא; גיליון הדוגמאות אינו מיובא.',
                'כמות להוספה מתווספת למלאי הקיים (0 = ללא הוספה). ייצוא מלאי בפועל מיועד לספירת מלאי בלבד.',
                'השתמש ב-N למחיר לא זמין, או לניקוי ברקוד/הנחה/הערות/מוצרים קשורים/מקטעי דף הבית הידניים.',
                'תאים ריקים שומרים על הערכים הקיימים בעדכון. השתמש ב-| להפרדת מקטעי תצוגה.',
                'השתמש באותו קוד קבוצה לקישור מספר גדלים למוצר אחד, ובפורמט Parent : Child לקטגוריות משנה.',
            ],
            default => [
                'Template Version: '.Cu03ExcelContract::TEMPLATE_VERSION.' (33 Columns)',
                'Only the "'.Cu03ExcelContract::SHEET_PRODUCTS.'" sheet is imported.',
                'Added Quantity is ADDED to existing stock (0 = no addition). Actual Stock export is for inventory audit only.',
                'Use N for unavailable retail/wholesale price, or to clear barcode/discount/note/related links/manual home sections.',
                'Empty cells keep existing values when updating. Use | to separate multiple home sections.',
                'Use the same Group Code across rows to link multiple sizes (variants) to one product, and Parent : Child for subcategories.',
            ],
        };
        foreach ($instructionLines as $i => $line) {
            $instructions->setCellValue('A'.($i + 1), $line);
        }

        // Sheet 4: المراجع (live authorized brands, categories & manual homepage sections from DB)
        $refs = $spreadsheet->createSheet();
        $refs->setTitle(Cu03ExcelContract::SHEET_REFERENCES);
        $refs->setCellValue('A1', 'Brands (EN)');
        $refs->setCellValue('B1', 'Brands (AR)');
        $refs->setCellValue('C1', 'Brands (HE)');
        $refs->setCellValue('D1', 'Categories (Parent : Child EN)');
        $refs->setCellValue('E1', 'Categories (AR)');
        $refs->setCellValue('F1', 'Categories (HE)');
        $refs->setCellValue('G1', 'Manual Home Sections (EN)');
        $refs->setCellValue('H1', 'Manual Home Sections (AR)');
        $refs->setCellValue('I1', 'Manual Home Sections (HE)');
        $refs->setCellValue('J1', 'Product Types');
        $refs->setCellValueExplicit('J2', 'Perfume / عطر / בושם', DataType::TYPE_STRING);
        $refs->setCellValueExplicit('J3', 'Bakhoor / بخور / קטורת', DataType::TYPE_STRING);
        $refs->setCellValueExplicit('J4', 'Gift Box / بوكس / מארז', DataType::TYPE_STRING);
        $r = 2;
        foreach (Brand::orderBy('name_en')->limit(500)->get(['name_en', 'name_ar', 'name_he']) as $b) {
            $refs->setCellValueExplicit("A{$r}", Cu03ExcelContract::sanitizeCellValue($b->name_en), DataType::TYPE_STRING);
            $refs->setCellValueExplicit("B{$r}", Cu03ExcelContract::sanitizeCellValue($b->name_ar), DataType::TYPE_STRING);
            $refs->setCellValueExplicit("C{$r}", Cu03ExcelContract::sanitizeCellValue($b->name_he), DataType::TYPE_STRING);
            $r++;
        }
        $rc = 2;
        foreach (Category::with('parent')->orderBy('name_en')->limit(500)->get() as $c) {
            $refs->setCellValueExplicit("D{$rc}", Cu03ExcelContract::sanitizeCellValue($this->formatCategoryChain($c)), DataType::TYPE_STRING);
            $refs->setCellValueExplicit("E{$rc}", Cu03ExcelContract::sanitizeCellValue($c->name_ar), DataType::TYPE_STRING);
            $refs->setCellValueExplicit("F{$rc}", Cu03ExcelContract::sanitizeCellValue($c->name_he), DataType::TYPE_STRING);
            $rc++;
        }
        if (RequestSchema::hasTable('homepage_sections')) {
            $rs = 2;
            foreach (HomepageSection::whereNull('system_key')->whereIn('source', ['manual', 'mixed'])->orderBy('sort_order')->get(['name_en', 'name_ar', 'name_he']) as $sec) {
                $refs->setCellValueExplicit("G{$rs}", Cu03ExcelContract::sanitizeCellValue($sec->name_en), DataType::TYPE_STRING);
                $refs->setCellValueExplicit("H{$rs}", Cu03ExcelContract::sanitizeCellValue($sec->name_ar), DataType::TYPE_STRING);
                $refs->setCellValueExplicit("I{$rs}", Cu03ExcelContract::sanitizeCellValue($sec->name_he), DataType::TYPE_STRING);
                $rs++;
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function saveSpreadsheetToTemp(Spreadsheet $spreadsheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bw_cu03_').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $path;
    }

    /**
     * @param  array<string, string>  $row
     * @return array{action: string, errors: list<string>, warnings: list<string>, database_values: array<string, mixed>, proposed_values: array<string, mixed>}
     */
    private function validateRow(
        array $row,
        $existingVariants,
        $existingBarcodes,
        $brands,
        $categories,
        array $seenSkus,
        array $seenBarcodes
    ): array {
        $errors = [];
        $warnings = [];
        $sectionNames = trim((string) ($row['home_sections'] ?? ''));
        if ($sectionNames !== '' && ! Cu03ExcelContract::isSentinelN($sectionNames)) {
            try {
                app(HomepageSectionService::class)->resolveNames($sectionNames);
            } catch (ValidationException $e) {
                $errors = array_merge($errors, ...array_values($e->errors()));
            }
        }
        $sku = $row['sku'] ?? '';
        $barcode = $row['barcode'] ?? '';

        if ($sku === '') {
            $errors[] = 'sku: required';
        } elseif (isset($seenSkus[$sku])) {
            $errors[] = "sku: duplicate in file (row {$seenSkus[$sku]})";
        }

        $existingVariant = $sku !== '' ? $existingVariants->get($sku) : null;
        $action = $existingVariant ? 'update' : 'create';

        if ($action === 'create' && ($row['name_en'] ?? '') === '') {
            $errors[] = 'name_en: required for new product';
        }

        if ($barcode !== '' && ! Cu03ExcelContract::isSentinelN($barcode)) {
            if (isset($seenBarcodes[$barcode])) {
                $errors[] = "barcode: duplicate in file (row {$seenBarcodes[$barcode]})";
            }
            $other = $existingBarcodes->get($barcode);
            if ($other && (! $existingVariant || $other->id !== $existingVariant->id)) {
                $errors[] = 'barcode: already assigned to another variant';
            }
        }

        // Price & audience validation
        try {
            $retail = $row['retail_price'] !== '' ? CatalogPriceInput::amount($row['retail_price']) : ($existingVariant?->retail_price_agorot);
            $wholesale = $row['wholesale_price'] !== '' ? CatalogPriceInput::amount($row['wholesale_price']) : ($existingVariant?->wholesale_price_agorot);
            if ($action === 'create' && ($row['retail_price'] === '' || $row['wholesale_price'] === '')) {
                $errors[] = 'price: retail_price and wholesale_price required for new product (use N if unavailable)';
            } elseif ($retail === null && $wholesale === null) {
                $errors[] = 'price: both retail and wholesale cannot be N';
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $msgs) {
                $errors = array_merge($errors, $msgs);
            }
        }

        // Discounts 0..99.99%
        foreach (['retail_discount', 'wholesale_discount'] as $dk) {
            if (($row[$dk] ?? '') !== '') {
                try {
                    CatalogPriceInput::discount($row[$dk]);
                } catch (ValidationException $e) {
                    $errors[] = "{$dk}: invalid discount (must be 0 to <100)";
                }
            }
        }

        // Added quantity integer >= 0 + explicit snapshot/re-import warning on existing stock
        if (($row['added_quantity'] ?? '') !== '' && ! preg_match('/^\d+$/', $row['added_quantity'])) {
            $errors[] = 'added_quantity: must be a non-negative integer';
        } elseif ($existingVariant && (int) ($row['added_quantity'] ?? 0) > 0) {
            $add = (int) $row['added_quantity'];
            $cur = (int) $existingVariant->stock_quantity;
            $warnings[] = "stock_addition: current={$cur} + added={$add} => resulting=".($cur + $add);
        }

        // Product type validation (column 33)
        $rawType = trim((string) ($row['product_type'] ?? ''));
        if ($rawType !== '') {
            if (Cu03ExcelContract::resolveProductType($rawType) === null) {
                $errors[] = __('cu03.import.invalid_product_type', ['value' => $rawType]);
            }
        } elseif (! $existingVariant) {
            $errors[] = __('cu03.import.product_type_required');
        }

        // Additional categories (15..18): single category or Parent : Child / Parent :: Child
        foreach (['classification_1', 'classification_2', 'classification_3', 'classification_4'] as $ck) {
            $cv = trim((string) ($row[$ck] ?? ''));
            if ($cv !== '' && ! Cu03ExcelContract::isSentinelN($cv)) {
                $parts = preg_split('/\s*::\s*|\s*:\s*/u', $cv);
                if (! is_array($parts) || $parts === [] || in_array('', array_map('trim', $parts), true)) {
                    $errors[] = __('cu03.import.invalid_category_chain', ['field' => __("cu03.import.fields.{$ck}"), 'value' => $cv]);
                }
            }
        }

        $dbVals = $existingVariant ? [
            'product_id' => $existingVariant->product_id,
            'variant_id' => $existingVariant->id,
            'sku' => $existingVariant->sku,
            'barcode' => $existingVariant->barcode,
            'stock_quantity' => $existingVariant->stock_quantity,
            'retail_price' => $existingVariant->retail_price_agorot !== null ? Money::fromAgorot($existingVariant->retail_price_agorot) : 'N',
            'wholesale_price' => $existingVariant->wholesale_price_agorot !== null ? Money::fromAgorot($existingVariant->wholesale_price_agorot) : 'N',
        ] : [];

        return [
            'action' => $action,
            'errors' => $errors,
            'warnings' => $warnings,
            'database_values' => $dbVals,
            'proposed_values' => $row,
        ];
    }

    private function buildFragranceNotes(string $productType, array $existingSpecs, array $row): array
    {
        if ($productType !== 'perfume') {
            return $existingSpecs;
        }

        foreach (['top', 'heart', 'base'] as $stage) {
            foreach (['ar', 'en', 'he'] as $loc) {
                $key = "{$stage}_notes_{$loc}";
                $val = $row[$key] ?? '';
                if (Cu03ExcelContract::isSentinelN($val)) {
                    unset($existingSpecs[$key]);
                } elseif ($val !== '') {
                    $existingSpecs[$key] = $val;
                }
            }
        }

        return $existingSpecs;
    }

    private function assertNoConflictingActiveOffers(Product $product, string $newAudience): void
    {
        if (! RequestSchema::hasTable('offers')) {
            return;
        }
        $removedAud = $newAudience === 'retail' ? 'wholesale' : 'retail';
        $conflict = Offer::query()
            ->where('status', 'active')
            ->where("{$removedAud}_enabled", true)
            ->where(function ($q) use ($product) {
                $q->whereHas('products', fn ($pq) => $pq->where('products.id', $product->id))
                    ->orWhereHas('variants', fn ($vq) => $vq->where('product_variants.product_id', $product->id));
            })
            ->first();

        if ($conflict !== null) {
            $editUrl = route('admin.offers.edit', $conflict);
            throw new \RuntimeException(__('cu03.errors.offer_conflict', [
                'offer' => $conflict->localized('name'),
                'audience' => $removedAud,
                'url' => $editUrl,
            ]));
        }
    }

    private function matchBrand(string $token, $brands): ?Brand
    {
        if ($token === '') {
            return null;
        }
        $needle = mb_strtolower($token);

        return $brands->first(function (Brand $b) use ($needle) {
            return in_array($needle, array_map(fn ($x) => mb_strtolower(trim((string) $x)), [
                $b->name_en, $b->name_ar, $b->name_he, $b->internal_code,
            ]), true);
        });
    }

    private function resolveOrCreateBrand(string $token, &$brandsCache): ?Brand
    {
        $clean = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $token) ?? $token);
        if ($clean === '') {
            return null;
        }
        if ($found = $this->matchBrand($clean, $brandsCache)) {
            return $found;
        }
        $slug = Str::slug($clean) ?: 'brand-'.mb_substr(md5($clean), 0, 8);
        $baseSlug = $slug;
        $i = 1;
        while (Brand::withTrashed()->where('slug_en', $slug)->exists()) {
            $slug = "{$baseSlug}-".(++$i);
        }
        $brand = Brand::create([
            'name_ar' => $clean,
            'name_en' => $clean,
            'name_he' => $clean,
            'slug_ar' => $slug.'-ar',
            'slug_en' => $slug,
            'slug_he' => $slug.'-he',
            'internal_code' => 'BRD-'.strtoupper(substr(md5($clean), 0, 8)),
            'is_visible' => true,
            'sort_order' => 0,
        ]);
        $brandsCache->push($brand);

        return $brand;
    }

    private function resolveCategoryChain(string $raw, &$categoriesCache): ?Category
    {
        $parts = array_values(array_filter(
            array_map('trim', preg_split('/\s*(?:::|:)\s*/u', trim($raw)) ?: []),
            fn (string $p) => $p !== ''
        ));

        if ($parts === []) {
            return null;
        }

        $parentId = null;
        $leaf = null;
        $catalog = app(CatalogService::class);

        foreach ($parts as $part) {
            $needle = mb_strtolower($part);
            $found = $categoriesCache->first(function (Category $c) use ($needle, $parentId): bool {
                if ((int) ($c->parent_id ?? 0) !== (int) ($parentId ?? 0)) {
                    return false;
                }

                return in_array($needle, array_map(fn ($x) => mb_strtolower((string) $x), [
                    $c->name_en, $c->name_ar, $c->name_he, $c->internal_code,
                ]), true);
            });

            if ($found === null) {
                $payload = CatalogInputNormalizer::normalizeLocalizedRecord([
                    'name_en' => $part,
                    'name_ar' => $part,
                    'name_he' => $part,
                ], 'categories', 'CAT');
                $found = $catalog->createCategory(array_merge($payload, [
                    'parent_id' => $parentId,
                    'is_visible' => true,
                    'sort_order' => 0,
                ]));
                $categoriesCache->push($found);
            } elseif ($found->trashed()) {
                $found->restore();
            }

            $parentId = $found->id;
            $leaf = $found;
        }

        return $leaf;
    }

    private function formatCategoryChain(Category $category): string
    {
        $names = [];
        $current = $category;
        $guard = 0;

        while ($current !== null && $guard < 6) {
            array_unshift($names, $current->name_en ?: $current->name_ar ?: '');
            $current = $current->parent_id ? Category::withTrashed()->find($current->parent_id) : null;
            $guard++;
        }

        return implode(' : ', array_filter($names));
    }

    private function matchCategory(string $token, $categories): ?Category
    {
        if ($token === '') {
            return null;
        }
        $needle = mb_strtolower($token);

        return $categories->first(function (Category $c) use ($needle) {
            return in_array($needle, array_map(fn ($x) => mb_strtolower((string) $x), [
                $c->name_en, $c->name_ar, $c->name_he, $c->internal_code,
            ]), true);
        });
    }

    private function inferProductType(?Category $category): string
    {
        $hay = mb_strtolower((string) ($category?->name_en ?? ''));
        if (str_contains($hay, 'bakhoor') || str_contains($hay, 'incense')) {
            return 'bakhoor';
        }
        if (str_contains($hay, 'box') || str_contains($hay, 'gift')) {
            return 'gift_box';
        }

        return 'perfume';
    }

    private function refreshOperationCounts(ProductImportOperation $operation): void
    {
        $counts = ProductImportRow::query()
            ->where('operation_id', $operation->id)
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $valid = (int) ($counts['valid'] ?? 0);
        $invalid = (int) ($counts['invalid'] ?? 0) + (int) ($counts['failed'] ?? 0);
        $approved = (int) ($counts['approved'] ?? 0);
        $total = (int) $operation->total_rows;

        $status = match (true) {
            $approved === $total && $total > 0 => ProductImportOperation::STATUS_APPROVED,
            $approved > 0 => ProductImportOperation::STATUS_PARTIALLY_APPROVED,
            default => ProductImportOperation::STATUS_VALIDATED,
        };

        $operation->update([
            'status' => $status,
            'valid_rows' => $valid,
            'invalid_rows' => $invalid,
            'approved_rows' => $approved,
            'version' => ((int) $operation->version) + 1,
        ]);
    }
}
