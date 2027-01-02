<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Services\HomePicksService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class HomePicksController extends Controller
{
    public function __construct(private HomePicksService $picks) {}

    public function index(Request $request)
    {
        Gate::authorize('settings.manage_home_picks');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(Product::TYPES)],
            'status' => ['nullable', 'in:eligible,hidden'],
        ]);

        $items = $this->picks->adminList($filters);
        $config = $this->picks->sectionConfig();
        $summary = $this->picks->summary();
        $isFiltered = ($filters['q'] ?? '') !== '' || ! empty($filters['type']) || ! empty($filters['status']);

        if ($request->expectsJson() || $request->boolean('partial')) {
            return response()->json([
                'html' => view('catalog.admin.picks._list', compact('items', 'config', 'isFiltered'))->render(),
                'version' => $config->version,
                'total' => $items->total(),
                'summary' => $summary,
            ])->header('Cache-Control', 'private, no-store');
        }

        $brands = Brand::orderBy('name_en')->get(['id', 'name_ar', 'name_en', 'name_he']);

        return view('catalog.admin.picks.index', compact('items', 'config', 'isFiltered', 'filters', 'summary', 'brands'));
    }

    public function picker(Request $request)
    {
        Gate::authorize('settings.manage_home_picks');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(Product::TYPES)],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(Product::PUBLICATION_STATUSES)],
        ]);

        $products = $this->picks->pickerProducts($filters);

        return response()->json([
            'html' => view('catalog.admin.picks._picker', compact('products'))->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        Gate::authorize('settings.manage_home_picks');

        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:50'],
            'product_ids.*' => ['integer', 'min:1'],
        ]);

        $added = $this->picks->addProducts($request->user(), $data['product_ids']);
        $config = $this->picks->sectionConfig();

        return $request->expectsJson()
            ? response()->json(['added' => $added, 'version' => $config->version, 'message' => __('f08.picks.added_done')], 201)
            : redirect()->route('admin.picks.index')->with('notice', __('f08.picks.added_done'));
    }

    public function setMembership(Request $request, Product $product)
    {
        Gate::authorize('settings.manage_home_picks');

        $data = $request->validate([
            'selected' => ['required', 'boolean'],
        ]);

        $selected = $this->picks->setProductMembership($request->user(), $product, (bool) $data['selected']);

        return $request->expectsJson()
            ? response()->json([
                'selected' => $selected,
                'label' => $selected ? __('f08.picks.remove_action') : __('f08.picks.add_action'),
                'badge' => $selected ? __('f08.picks.in_picks') : __('f08.picks.not_in_picks'),
            ])
            : back()->with('notice', $selected ? __('f08.picks.added_done') : __('f08.picks.removed_done'));
    }

    public function reorder(Request $request)
    {
        Gate::authorize('settings.manage_home_picks');

        $data = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $version = $this->picks->reorder($request->user(), $data['order'], (int) $data['version']);

        return response()->json(['version' => $version, 'message' => __('f08.picks.saved_order')]);
    }

    public function move(Request $request, int $product)
    {
        Gate::authorize('settings.manage_home_picks');

        $data = $request->validate([
            'direction' => ['required', 'in:up,down,top,bottom'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $version = $this->picks->move($request->user(), $product, $data['direction'], (int) $data['version']);

        return $request->expectsJson()
            ? response()->json(['version' => $version, 'message' => __('f08.picks.saved_order')])
            : redirect()->route('admin.picks.index')->with('notice', __('f08.picks.saved_order'));
    }

    public function destroy(Request $request, int $product)
    {
        Gate::authorize('settings.manage_home_picks');

        $this->picks->removeProduct($request->user(), $product);
        $config = $this->picks->sectionConfig();

        return $request->expectsJson()
            ? response()->json(['version' => $config->version, 'message' => __('f08.picks.removed_done')])
            : redirect()->route('admin.picks.index')->with('notice', __('f08.picks.removed_done'));
    }

    public function bulkDestroy(Request $request)
    {
        Gate::authorize('settings.manage_home_picks');

        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'min:1'],
        ]);

        $this->picks->bulkRemove($request->user(), $data['product_ids']);
        $config = $this->picks->sectionConfig();

        return $request->expectsJson()
            ? response()->json(['version' => $config->version, 'message' => __('f08.picks.removed_done')])
            : redirect()->route('admin.picks.index')->with('notice', __('f08.picks.removed_done'));
    }
}
