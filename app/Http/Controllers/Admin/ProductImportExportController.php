<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImportOperation;
use App\Models\ProductImportRow;
use App\Services\ProductImportExportService;
use App\Support\RequestSchema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ProductImportExportController extends Controller
{
    public function __construct(private ProductImportExportService $service) {}

    public function index()
    {
        Gate::authorize('catalog.manage_products');
        $operations = RequestSchema::hasTable('product_import_operations')
            ? ProductImportOperation::with('creator:id,name')->latest('id')->paginate(15)
            : collect();

        return view('catalog.admin.import-export.index', compact('operations'));
    }

    public function template()
    {
        Gate::authorize('catalog.export_products');
        $wb = $this->service->buildWorkbook('template');
        $path = $this->service->saveSpreadsheetToTemp($wb);

        return response()->download($path, 'bw-products-template-cu03-v1.xlsx')->deleteFileAfterSend(true);
    }

    public function export(Request $request)
    {
        Gate::authorize('catalog.export_products');
        $mode = $request->input('mode') === 'actual_stock' ? 'actual_stock' : 'zero_stock';
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('product_ids', []))));

        $query = Product::query()->with(['brand', 'categories.parent', 'variants' => fn ($v) => $v->orderBy('id')]);
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }
        if ($request->filled('brand_id')) {
            $query->where('brand_id', (int) $request->input('brand_id'));
        }
        if ($request->filled('audience')) {
            $query->where('audience', (string) $request->input('audience'));
        }
        if ($request->filled('status')) {
            $query->where('publication_status', (string) $request->input('status'));
        }
        if ($request->filled('product_type')) {
            $query->where('product_type', (string) $request->input('product_type'));
        }

        $products = $query->orderBy('id')->limit(5000)->get();
        if (RequestSchema::hasTable('homepage_sections')) {
            $products->load('homeSections');
        }
        $wb = $this->service->buildWorkbook($mode, $products);
        $path = $this->service->saveSpreadsheetToTemp($wb);

        return response()->download($path, "bw-products-export-{$mode}.xlsx")->deleteFileAfterSend(true);
    }

    public function upload(Request $request)
    {
        Gate::authorize('catalog.import_products');
        $request->validate([
            'file' => ['required', 'file', 'max:15360'],
            'confirm_reimport' => ['nullable', 'boolean'],
        ]);

        try {
            $op = $this->service->stageUpload(
                $request->user(),
                $request->file('file'),
                (bool) $request->boolean('confirm_reimport'),
            );

            return $request->expectsJson()
                ? response()->json(['operation' => $op], 201)
                : redirect()->route('admin.products.import-export.show', $op);
        } catch (ValidationException|AuthorizationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return $request->expectsJson()
                ? response()->json(['message' => __('cu04.error')], 500)
                : back()->with('error', __('cu04.error'));
        }
    }

    public function show(Request $request, ProductImportOperation $operation)
    {
        Gate::authorize('catalog.import_products');
        $filter = (string) $request->query('filter', 'all');
        $q = trim((string) $request->query('q', ''));

        $query = $operation->rows()->orderBy('row_number');
        if ($filter === 'valid') {
            $query->where('status', 'valid');
        } elseif ($filter === 'invalid') {
            $query->where('status', 'invalid');
        } elseif ($filter === 'new') {
            $query->where('action', 'create');
        } elseif ($filter === 'update') {
            $query->where('action', 'update');
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('sku', "%{$q}%")
                    ->orWhereLike('group_code', "%{$q}%")
                    ->orWhereLike('normalized_payload->name_ar', "%{$q}%")
                    ->orWhereLike('normalized_payload->name_en', "%{$q}%")
                    ->orWhereLike('normalized_payload->name_he', "%{$q}%");
            });
        }
        $rows = $query->paginate(50)->withQueryString();

        $allStats = $operation->rows()->reorder()->selectRaw("
            COUNT(*) as total_count,
            SUM(CASE WHEN action = 'create' AND status = 'valid' THEN 1 ELSE 0 END) as new_count,
            SUM(CASE WHEN action = 'update' AND status = 'valid' THEN 1 ELSE 0 END) as update_count,
            COUNT(DISTINCT CASE WHEN group_code IS NOT NULL AND group_code != '' THEN group_code END) as groups_count
        ")->first();

        return view('catalog.admin.import-export.show', compact('operation', 'rows', 'filter', 'q', 'allStats'));
    }

    public function correctRow(Request $request, ProductImportOperation $operation, ProductImportRow $row): JsonResponse
    {
        Gate::authorize('catalog.import_products');
        $changes = (array) $request->input('values', []);
        $updated = $this->service->correctRow($operation, $row, $changes);

        return response()->json([
            'row' => $updated,
            'operation' => $operation->fresh(),
        ]);
    }

    public function approve(Request $request, ProductImportOperation $operation)
    {
        Gate::authorize('catalog.approve_imports');
        try {
            $result = $this->service->approveValidRows($request->user(), $operation);

            return $request->expectsJson()
                ? response()->json(['result' => $result, 'operation' => $operation->fresh()])
                : redirect()->route('admin.products.import-export.show', $operation)
                    ->with('notice', __('cu03.import.approved_summary', $result));
        } catch (ValidationException|AuthorizationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return $request->expectsJson()
                ? response()->json(['message' => __('cu04.error')], 500)
                : back()->with('error', __('cu04.error'));
        }
    }

    public function exportUnresolved(ProductImportOperation $operation)
    {
        Gate::authorize('catalog.export_products');
        $unresolved = $operation->rows()->whereIn('status', ['invalid', 'failed'])->get();
        $wb = $this->service->buildWorkbook('unresolved', $unresolved);
        $path = $this->service->saveSpreadsheetToTemp($wb);

        return response()->download($path, "bw-import-unresolved-{$operation->id}.xlsx")->deleteFileAfterSend(true);
    }

    public function missingImages(Request $request)
    {
        Gate::authorize('catalog.manage_media');
        $q = trim((string) $request->query('q', ''));
        $query = Product::query()->with(['brand', 'variants:id,product_id,sku'])->doesntHave('images');
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereHas('variants', fn ($v) => $v->whereLike('sku', "%{$q}%"));
            });
        }
        $products = $query->latest('id')->paginate(20)->withQueryString();

        return view('catalog.admin.products.missing-images', compact('products', 'q'));
    }
}
