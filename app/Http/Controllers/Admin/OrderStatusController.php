<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderStatus;
use App\Services\OrderStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderStatusController extends Controller
{
    public function __construct(private OrderStatusService $statuses) {}

    public function index()
    {
        Gate::authorize('orders.manage_tracking_labels');
        $statuses = OrderStatus::withTrashed()->orderBy('sort_order')->orderBy('id')->get();

        return view('orders.admin.statuses', compact('statuses'));
    }

    public function store(Request $request)
    {
        Gate::authorize('orders.manage_tracking_labels');
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'fulfillment_semantics' => ['required', Rule::in(['follow_up', 'confirmed'])],
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        $status = $this->statuses->createCustom($data);

        return $request->expectsJson()
            ? response()->json(['status' => $status], 201)
            : redirect()->route('admin.order-statuses.index')->with('notice', __('order.workflow.status_saved'));
    }

    public function update(Request $request, OrderStatus $orderStatus)
    {
        Gate::authorize('orders.manage_tracking_labels');
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        $this->statuses->updateStatus($orderStatus, $data);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.order-statuses.index')->with('notice', __('order.workflow.status_saved'));
    }

    public function archive(Request $request, OrderStatus $orderStatus)
    {
        Gate::authorize('orders.manage_tracking_labels');
        $this->statuses->archiveCustom($orderStatus);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.order-statuses.index')->with('notice', __('order.workflow.status_archived'));
    }

    public function restore(Request $request, int $orderStatus)
    {
        Gate::authorize('orders.manage_tracking_labels');
        $this->statuses->restoreCustom($orderStatus);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.order-statuses.index')->with('notice', __('order.workflow.status_saved'));
    }

    public function destroy(Request $request, OrderStatus $orderStatus)
    {
        Gate::authorize('orders.manage_tracking_labels');
        $this->statuses->deleteCustom($orderStatus);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.order-statuses.index')->with('notice', __('catalog.deleted'));
    }
}
