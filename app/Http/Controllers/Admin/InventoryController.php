<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\InventoryAdjustmentRequest;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventory) {}

    public function index(Request $request)
    {
        Gate::authorize('stock.view');

        $query = ProductVariant::query()->with(['product']);
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('sku', "%{$q}%")
                    ->orWhereHas('product', function ($p) use ($q) {
                        $p->whereLike('name_ar', "%{$q}%")
                            ->orWhereLike('name_en', "%{$q}%")
                            ->orWhereLike('name_he', "%{$q}%")
                            ->orWhereLike('internal_code', "%{$q}%");
                    });
            });
        }

        $variants = $query->orderBy('product_id')->orderBy('sort_order')->paginate(25)->withQueryString();

        return view('catalog.admin.inventory.index', compact('variants'));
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

        return $request->expectsJson()
            ? response()->json(['movement' => $movement], 201)
            : redirect()->route('admin.inventory.index')->with('notice', __('catalog.stock_updated'));
    }

    public function history(Request $request)
    {
        Gate::authorize('stock.view_movements');

        $query = InventoryMovement::query()->with(['product', 'variant', 'user'])->latest('id');
        if ($request->filled('variant_id')) {
            $query->where('variant_id', (int) $request->query('variant_id'));
        }

        $movements = $query->paginate(30)->withQueryString();

        return view('catalog.admin.inventory.history', compact('movements'));
    }
}
