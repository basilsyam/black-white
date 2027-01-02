<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderEditorService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderEditorController extends Controller
{
    public function __construct(private OrderEditorService $editor) {}

    public function searchProducts(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('orders.view');
        Gate::authorize('orders.edit_lines');

        $q = (string) $request->query('q', '');
        $page = max(1, (int) $request->query('page', 1));

        return response()->json($this->editor->searchProducts($order, $q, $page));
    }

    public function preview(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('orders.view');

        $data = $this->validateEditorPayload($request, false);
        $preview = $this->editor->preview($request->user(), $order, $data);

        return response()->json(['preview' => $preview]);
    }

    public function apply(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('orders.view');

        $data = $this->validateEditorPayload($request, true);
        $result = $this->editor->apply($request->user(), $order, $data);
        $updated = $result['order'];

        return response()->json([
            'message' => __('order.editor.saved_notice'),
            'order' => [
                'id' => $updated->id,
                'version' => (int) $updated->version,
                'status' => $updated->status,
                'final_total_agorot' => (int) $updated->final_total_agorot,
                'final_total_formatted' => Money::fromAgorot((int) $updated->final_total_agorot),
                'paid_amount_agorot' => (int) $updated->paid_amount_agorot,
                'last_edited_at' => $updated->last_edited_at?->timezone('Asia/Hebron')->format('Y-m-d H:i'),
                'requires_financial_review' => (bool) $updated->requires_financial_review,
                'financial_review_reason' => $updated->financial_review_reason,
            ],
            'invoice_version' => [
                'id' => $result['invoice_version']->id,
                'version_number' => (int) $result['invoice_version']->version_number,
                'created_at' => $result['invoice_version']->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i'),
            ],
            'preview' => $result['preview'],
        ]);
    }

    public function versions(Order $order): JsonResponse
    {
        Gate::authorize('orders.view_edit_history');

        $versions = $order->invoiceVersions()
            ->with('actor:id,name')
            ->limit(50)
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'version_number' => (int) $v->version_number,
                'is_post_fulfillment' => (bool) $v->is_post_fulfillment,
                'actor_name' => $v->actor?->name ?? __('ui.common.system'),
                'reason' => $v->reason,
                'internal_note' => $v->internal_note,
                'status_before' => $v->status_before,
                'status_after' => $v->status_after,
                'previous_total_agorot' => (int) $v->previous_total_agorot,
                'new_total_agorot' => (int) $v->new_total_agorot,
                'financial_diff_agorot' => (int) $v->financial_diff_agorot,
                'before_snapshot' => $v->before_snapshot,
                'after_snapshot' => $v->after_snapshot,
                'inventory_changes' => $v->inventory_changes ?? [],
                'offer_gift_changes' => $v->offer_gift_changes ?? [],
                'created_at' => $v->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i'),
            ]);

        return response()->json(['versions' => $versions]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateEditorPayload(Request $request, bool $requireReason): array
    {
        return $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'reason' => [$requireReason ? 'required' : 'nullable', 'string', $requireReason ? 'min:2' : 'min:0', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.variant_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'lines.*.price_mode' => ['nullable', Rule::in(['keep_historical', 'use_current', 'manual'])],
            'lines.*.manual_price' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'lines.*.manual_price_reason' => ['nullable', 'string', 'max:255'],
            'manual_discount' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'manual_discount_reason' => ['nullable', 'string', 'max:255'],
            'remove_coupon' => ['nullable', 'boolean'],
            'delivery_fee' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'delivery_fee_override_reason' => ['nullable', 'string', 'max:255'],
            'reset_delivery_fee' => ['nullable', 'boolean'],
            'gift_actions' => ['nullable', 'array'],
            'gift_actions.*.action' => ['required', Rule::in(['remove', 'swap', 'retain_exception', 'grant_exception'])],
            'gift_actions.*.gift_item_id' => ['nullable', 'integer'],
            'gift_actions.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'gift_actions.*.quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'gift_actions.*.reason' => ['nullable', 'string', 'max:255'],
            'restoration_quantities' => ['nullable', 'array'],
            'restoration_quantities.*' => ['integer', 'min:0'],
            'discrepancy_reasons' => ['nullable', 'array'],
            'discrepancy_reasons.*' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
