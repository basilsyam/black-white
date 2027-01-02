<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomePriceFilter;
use App\Services\HomePriceFilterService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class HomePriceFilterController extends Controller
{
    public function __construct(private HomePriceFilterService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('settings.manage_price_filters');

        $config = $this->service->ensureDefaults();
        $filters = $this->service->allFilters();
        $hideWhenEmpty = $this->service->hideWhenEmpty();

        if ($request->boolean('partial') && $request->expectsJson()) {
            return response()->json([
                'version' => $config->version,
                'can_add' => $filters->count() < HomePriceFilterService::MAX_FILTERS,
                'tbody_html' => view('catalog.admin.price-filters._rows', compact('config', 'filters'))->render(),
                'preview_html' => view('catalog.admin.price-filters._preview', compact('filters'))->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return view('catalog.admin.price-filters.index', compact('config', 'filters', 'hideWhenEmpty'));
    }

    public function toggleSection(Request $request)
    {
        Gate::authorize('settings.manage_price_filters');

        $data = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'hide_when_empty' => ['nullable', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $config = $this->service->setSectionEnabled(
            $request->user(),
            $request->boolean('is_enabled'),
            (int) $data['version'],
            $request->has('hide_when_empty') || $request->has('hide_when_empty_present')
                ? $request->boolean('hide_when_empty')
                : null,
        );

        return $request->expectsJson()
            ? response()->json(['is_enabled' => $config->is_enabled, 'version' => $config->version, 'message' => __('f08.price.saved')])
            : redirect()->route('admin.price-filters.index')->with('notice', __('f08.price.saved'));
    }

    public function store(Request $request)
    {
        Gate::authorize('settings.manage_price_filters');

        $data = $request->validate([
            'threshold' => ['nullable', 'required_without:minimum', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
            'minimum' => ['nullable', 'required_without:threshold', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
            'label_ar' => ['nullable', 'string', 'max:100'],
            'label_en' => ['nullable', 'string', 'max:100'],
            'label_he' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $filter = $this->service->createFilter($request->user(), [
            'threshold_agorot' => isset($data['threshold']) ? Money::toAgorot($data['threshold']) : PHP_INT_MAX,
            'minimum_agorot' => Money::toAgorot($data['minimum'] ?? '0'),
            'label_ar' => $data['label_ar'] ?? null,
            'label_en' => $data['label_en'] ?? null,
            'label_he' => $data['label_he'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ], (int) $data['version']);

        $config = $this->service->ensureDefaults();

        return $request->expectsJson()
            ? response()->json(['filter' => $filter, 'label' => $filter->displayLabel(), 'version' => $config->version, 'message' => __('f08.price.saved')], 201)
            : redirect()->route('admin.price-filters.index')->with('notice', __('f08.price.saved'));
    }

    public function update(Request $request, HomePriceFilter $priceFilter)
    {
        Gate::authorize('settings.manage_price_filters');

        $data = $request->validate([
            'threshold' => ['nullable', 'required_without:minimum', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
            'minimum' => ['nullable', 'required_without:threshold', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
            'label_ar' => ['nullable', 'string', 'max:100'],
            'label_en' => ['nullable', 'string', 'max:100'],
            'label_he' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $filter = $this->service->updateFilter($request->user(), $priceFilter, [
            'threshold_agorot' => isset($data['threshold']) ? Money::toAgorot($data['threshold']) : PHP_INT_MAX,
            'minimum_agorot' => Money::toAgorot($data['minimum'] ?? '0'),
            'label_ar' => $data['label_ar'] ?? null,
            'label_en' => $data['label_en'] ?? null,
            'label_he' => $data['label_he'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ], (int) $data['version']);

        $config = $this->service->ensureDefaults();

        return $request->expectsJson()
            ? response()->json(['filter' => $filter, 'label' => $filter->displayLabel(), 'version' => $config->version, 'message' => __('f08.price.saved')])
            : redirect()->route('admin.price-filters.index')->with('notice', __('f08.price.saved'));
    }

    public function destroy(Request $request, HomePriceFilter $priceFilter)
    {
        Gate::authorize('settings.manage_price_filters');

        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $this->service->deleteFilter($request->user(), $priceFilter, (int) $data['version']);
        $config = $this->service->ensureDefaults();

        return $request->expectsJson()
            ? response()->json(['version' => $config->version, 'message' => __('f08.price.saved')])
            : redirect()->route('admin.price-filters.index')->with('notice', __('f08.price.saved'));
    }

    public function reorder(Request $request)
    {
        Gate::authorize('settings.manage_price_filters');

        $data = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $version = $this->service->reorderFilters($request->user(), $data['order'], (int) $data['version']);

        return response()->json(['version' => $version, 'message' => __('f08.price.saved')]);
    }
}
