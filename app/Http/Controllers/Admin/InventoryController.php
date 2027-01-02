<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\InventoryAdjustmentRequest;
use App\Models\Brand;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventory) {}

    public function index(Request $request)
    {
        Gate::authorize('stock.view');

        $threshold = (int) config('catalog.low_stock_threshold', 5);
        $q = trim((string) $request->query('q', ''));
        $brandId = $request->filled('brand_id') ? (int) $request->query('brand_id') : null;
        $productType = trim((string) $request->query('product_type', ''));
        $stockStatus = trim((string) $request->query('stock_status', ''));
        $sort = trim((string) $request->query('sort', ''));

        $query = ProductVariant::query()
            ->with(['product.brand', 'product.images.mediaAsset'])
            ->whereHas('product', fn ($p) => $p->whereNull('deleted_at'));

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('sku', "%{$q}%")
                    ->orWhereLike('barcode', "%{$q}%")
                    ->orWhereHas('product', function ($p) use ($q) {
                        $p->whereLike('name_ar', "%{$q}%")
                            ->orWhereLike('name_en', "%{$q}%")
                            ->orWhereLike('name_he', "%{$q}%")
                            ->orWhereLike('internal_code', "%{$q}%");
                    });
            });
        }
        if ($brandId !== null) {
            $query->whereHas('product', fn ($p) => $p->where('brand_id', $brandId));
        }
        if (in_array($productType, Product::TYPES, true)) {
            $query->whereHas('product', fn ($p) => $p->where('product_type', $productType));
        }
        if ($stockStatus === 'out') {
            $query->where('stock_quantity', '<=', 0);
        } elseif ($stockStatus === 'low') {
            $query->where('stock_quantity', '>', 0)->where('stock_quantity', '<=', $threshold);
        } elseif ($stockStatus === 'available') {
            $query->where('stock_quantity', '>', $threshold);
        }

        if ($sort === 'stock_asc') {
            $query->orderBy('stock_quantity');
        } elseif ($sort === 'stock_desc') {
            $query->orderByDesc('stock_quantity');
        } else {
            $query->orderBy('product_id')->orderBy('sort_order');
        }

        $variants = $query->paginate(25)->withQueryString();
        $reservedMap = $this->inventory->reservedQuantitiesForVariants($variants->pluck('id')->all());
        $summary = $this->buildSummary($threshold);
        $brands = Brand::orderBy('name_en')->get(['id', 'name_ar', 'name_en', 'name_he']);

        return view('catalog.admin.inventory.index', compact(
            'variants',
            'reservedMap',
            'summary',
            'brands',
            'threshold',
            'q',
            'brandId',
            'productType',
            'stockStatus',
            'sort'
        ));
    }

    public function adjust(InventoryAdjustmentRequest $request, ProductVariant $variant)
    {
        $data = $request->validated();
        $movement = $this->inventory->adjust(
            $request->user(),
            $variant,
            $data['movement_type'],
            (int) $data['quantity'],
            $data['reason'],
            $data['idempotency_key'] ?? null
        );

        if ($request->expectsJson()) {
            $fresh = $variant->fresh();
            $reserved = $this->inventory->reservedQuantityForVariant($fresh->id);
            $threshold = (int) config('catalog.low_stock_threshold', 5);

            return response()->json([
                'movement' => $movement,
                'variant' => [
                    'id' => $fresh->id,
                    'stock_quantity' => (int) $fresh->stock_quantity,
                    'reserved_quantity' => $reserved,
                    'available_quantity' => max(0, (int) $fresh->stock_quantity - $reserved),
                    'status_key' => $fresh->stock_quantity <= 0 ? 'out' : ($fresh->stock_quantity <= $threshold ? 'low' : 'available'),
                ],
                'summary' => $this->buildSummary($threshold),
                'message' => __('catalog.stock_updated'),
            ], 201);
        }

        return redirect()->route('admin.inventory.index')->with('notice', __('catalog.stock_updated'));
    }

    public function history(Request $request)
    {
        Gate::authorize('stock.view_movements');

        $query = InventoryMovement::query()->with(['product', 'variant', 'user', 'order'])->latest('id');
        if ($request->filled('variant_id')) {
            $query->where('variant_id', (int) $request->query('variant_id'));
        }
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereHas('variant', fn ($v) => $v->whereLike('sku', "%{$q}%"))
                    ->orWhereHas('product', function ($p) use ($q) {
                        $p->whereLike('name_ar', "%{$q}%")
                            ->orWhereLike('name_en', "%{$q}%")
                            ->orWhereLike('name_he', "%{$q}%");
                    });
            });
        }
        if ($request->filled('movement_type')) {
            $query->where('movement_type', (string) $request->query('movement_type'));
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->query('user_id'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('date_to'));
        }
        if (($source = (string) $request->query('source', '')) !== '') {
            if ($source === 'order') {
                $query->whereNotNull('order_id');
            } elseif ($source === 'excel') {
                $query->whereLike('reason', 'CU03 Excel Import%');
            } elseif ($source === 'manual') {
                $query->whereNull('order_id')->where('reason', 'not like', 'CU03 Excel Import%');
            }
        }

        $movements = $query->paginate(30)->withQueryString();
        $actors = User::whereIn('account_type', ['owner', 'employee'])->orderBy('name')->get(['id', 'name']);

        return view('catalog.admin.inventory.history', compact('movements', 'actors'));
    }

    /**
     * @return array<string, int>
     */
    private function buildSummary(int $threshold): array
    {
        $totals = ProductVariant::query()
            ->whereHas('product', fn ($p) => $p->whereNull('deleted_at'))
            ->selectRaw('
                COUNT(DISTINCT product_id) as total_products,
                COUNT(*) as total_variants,
                COALESCE(SUM(stock_quantity), 0) as total_units,
                SUM(CASE WHEN stock_quantity > 0 AND stock_quantity <= ? THEN 1 ELSE 0 END) as low_stock,
                SUM(CASE WHEN stock_quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock
            ', [$threshold])
            ->first();

        $totalReserved = (int) DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereNotIn('o.status', ['canceled', 'rejected', 'refunded'])
            ->whereColumn('oi.quantity', '>', 'oi.confirmed_quantity')
            ->selectRaw('COALESCE(SUM(oi.quantity - oi.confirmed_quantity), 0) as qty')
            ->value('qty');

        $totalUnits = (int) ($totals->total_units ?? 0);

        return [
            'total_products' => (int) ($totals->total_products ?? 0),
            'total_variants' => (int) ($totals->total_variants ?? 0),
            'total_units' => $totalUnits,
            'total_reserved' => $totalReserved,
            'total_available' => max(0, $totalUnits - $totalReserved),
            'low_stock' => (int) ($totals->low_stock ?? 0),
            'out_of_stock' => (int) ($totals->out_of_stock ?? 0),
        ];
    }
}
