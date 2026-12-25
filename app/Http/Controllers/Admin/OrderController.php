<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryRegion;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\ProductVariant;
use App\Models\TransferAccount;
use App\Models\User;
use App\Rules\InternationalPhone;
use App\Services\FinancialService;
use App\Services\OrderManagementService;
use App\Services\OrderWorkflowService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(
        private OrderWorkflowService $workflow,
        private OrderManagementService $management,
        private FinancialService $financials,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('orders.view');

        $query = Order::query()
            ->with(['deliveryRegion', 'responsibleEmployee'])
            ->latest('id');

        if ($request->filled('q')) {
            $q = trim((string) $request->query('q'));
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('order_number', "%{$q}%")
                    ->orWhere('public_reference', strtoupper($q))
                    ->orWhereLike('customer_name', "%{$q}%")
                    ->orWhereLike('phone_normalized', "%{$q}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->query('payment_status'));
        }
        if ($request->filled('delivery_region_id')) {
            $query->where('delivery_region_id', (int) $request->query('delivery_region_id'));
        }
        if ($request->filled('customer_audience')) {
            $query->where('customer_audience', $request->query('customer_audience'));
        }
        if ($request->filled('source')) {
            $query->where('source', $request->query('source'));
        }
        if ($request->filled('responsible_employee_id')) {
            $query->where('responsible_employee_id', (int) $request->query('responsible_employee_id'));
        }
        if ($request->boolean('needs_attention')) {
            $query->where('needs_attention', true);
        }
        if ($request->boolean('requires_financial_review')) {
            $query->where('requires_financial_review', true);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('submitted_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('submitted_at', '<=', $request->query('date_to'));
        }

        $orders = $query->paginate(20)->withQueryString();
        $statuses = OrderStatus::visible()->orderBy('sort_order')->get();
        $regions = DeliveryRegion::orderBy('sort_order')->get();
        $employees = User::whereIn('account_type', ['owner', 'employee'])->orderBy('name')->get();

        return view('orders.admin.index', compact('orders', 'statuses', 'regions', 'employees'));
    }

    public function create()
    {
        Gate::authorize('orders.create_manual');

        return view('orders.admin.create', [
            'regions' => DeliveryRegion::where('is_active', true)->orderBy('sort_order')->get(),
            'variants' => ProductVariant::with('product')->where('is_active', true)->orderBy('id')->get(),
            'merchants' => User::where('account_type', 'merchant')->where('merchant_status', 'approved')->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'source' => ['required', Rule::in(['whatsapp', 'phone', 'manual_online'])],
            'full_name' => ['required', 'string', 'max:160'],
            'country_calling_code' => ['required', 'string', 'regex:/^\+[1-9][0-9]{0,3}$/'],
            'phone_region' => ['nullable', 'string', 'size:2'],
            'phone' => ['required', 'string', 'max:32', new InternationalPhone($request->input('country_calling_code'), $request->input('phone_region'))],
            'delivery_region_id' => ['required', 'string', 'exists:delivery_regions,identifier'],
            'governorate' => ['required', 'string', 'max:160'],
            'street' => ['required', 'string', 'max:240'],
            'building_identifier' => ['required', 'string', 'max:160'],
            'additional_address' => ['nullable', 'string', 'max:500'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
            'employee_note' => ['nullable', 'string', 'max:1000'],
            'language' => ['required', Rule::in(['ar', 'en', 'he'])],
            'wholesale_account_id' => ['nullable', 'integer', 'exists:users,id'],
            'codes' => ['nullable', 'array'],
            'codes.*' => ['string', 'max:40'],
            'send_initial_receipt' => ['nullable', 'boolean'],
            'confirm_now' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'lines.*.manual_price' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'lines.*.manual_price_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $order = $this->management->createManualOrder($request->user(), $data);

        return $request->expectsJson()
            ? response()->json(['order' => $order], 201)
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.manual_created'));
    }

    public function show(Order $order)
    {
        Gate::authorize('orders.view');
        $order->load([
            'items.variant.product.images.mediaAsset',
            'deliveryRegion',
            'histories.actor',
            'notes.author',
            'inventoryMovements.variant',
            'inventoryMovements.user',
            'responsibleEmployee',
            'couponReservations.coupon',
            'payments.transferAccount',
            'payments.recorder',
            'refundReviews.requester',
            'refundReviews.decider',
            'refund',
            'financialAudits.actor',
            'returnInquiries.items.orderItem',
            'returnInquiries.items.replacementVariant.product',
            'returnInquiries.recorder',
            'returnInquiries.decider',
            'returnInquiries.receiver',
            'returnInquiries.inspector',
            'returnInquiries.audits.actor',
            'returnInquiries.refundReview',
        ]);

        $statuses = OrderStatus::visible()->orderBy('sort_order')->get();
        $regions = DeliveryRegion::orderBy('sort_order')->get();
        $financialSummary = $this->financials->summary($order);
        $transferAccounts = TransferAccount::eligible()->orderBy('sort_order')->get();

        return view('orders.admin.show', compact('order', 'statuses', 'regions', 'financialSummary', 'transferAccounts'));
    }

    public function confirm(Request $request, Order $order)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->workflow->confirm(
            $request->user(),
            $order,
            (int) $data['version'],
            $data['idempotency_key'] ?? null,
            $data['note'] ?? null
        );

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.confirmed_notice'));
    }

    public function transition(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'max:40'],
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'restoration_quantities' => ['nullable', 'array'],
            'restoration_quantities.*' => ['integer', 'min:0'],
            'discrepancy_reasons' => ['nullable', 'array'],
            'discrepancy_reasons.*' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $updated = $this->workflow->transitionStatus(
            $request->user(),
            $order,
            $data['status'],
            (int) $data['version'],
            $data['reason'] ?? null,
            $data['restoration_quantities'] ?? [],
            $data['discrepancy_reasons'] ?? [],
            $data['idempotency_key'] ?? null
        );

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.status_updated'));
    }

    public function cancel(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['canceled', 'no_agreement'])],
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
            'restoration_quantities' => ['nullable', 'array'],
            'restoration_quantities.*' => ['integer', 'min:0'],
            'discrepancy_reasons' => ['nullable', 'array'],
            'discrepancy_reasons.*' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $updated = $this->workflow->cancel(
            $request->user(),
            $order,
            $data['reason'],
            (int) $data['version'],
            $data['status'] ?? 'canceled',
            $data['restoration_quantities'] ?? [],
            $data['discrepancy_reasons'] ?? [],
            $data['idempotency_key'] ?? null
        );

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.canceled_notice'));
    }

    public function reconfirm(Request $request, Order $order)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'drop_released_coupons' => ['sometimes', 'accepted'],
        ]);

        $updated = $this->workflow->reconfirm(
            $request->user(),
            $order,
            $data['reason'],
            (int) $data['version'],
            $data['idempotency_key'] ?? null,
            $request->boolean('drop_released_coupons')
        );

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.confirmed_notice'));
    }

    public function contact(Request $request, Order $order)
    {
        $data = $request->validate([
            'contact_status' => ['required', 'string', 'max:32'],
            'version' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->workflow->recordContact(
            $request->user(),
            $order,
            $data['contact_status'],
            $data['note'] ?? null,
            $data['reason'] ?? null,
            (int) $data['version']
        );

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.contact_saved'));
    }

    public function addNote(Request $request, Order $order)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:1', 'max:2000']]);
        $note = $this->workflow->addNote($request->user(), $order, $data['note']);

        return $request->expectsJson()
            ? response()->json(['note' => $note], 201)
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.note_saved'));
    }

    public function requestFinancialReview(Request $request, Order $order)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $updated = $this->workflow->requestFinancialReview($request->user(), $order, $data['reason'], (int) $data['version']);

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.financial_review_saved'));
    }

    public function updateCustomer(Request $request, Order $order)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'customer_name' => ['required', 'string', 'max:160'],
            'country_calling_code' => ['required', 'string', 'regex:/^\+[1-9][0-9]{0,3}$/'],
            'phone_region' => ['nullable', 'string', 'size:2'],
            'phone' => ['required', 'string', 'max:32', new InternationalPhone($request->input('country_calling_code'), $request->input('phone_region'))],
            'delivery_region_id' => ['required', 'string', 'exists:delivery_regions,identifier'],
            'governorate' => ['required', 'string', 'max:160'],
            'street' => ['required', 'string', 'max:240'],
            'building_identifier' => ['required', 'string', 'max:160'],
            'additional_address' => ['nullable', 'string', 'max:500'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->commercialEdit($request, $order, $data, fn (Order $locked) => $this->management
            ->updateCustomerDetails($request->user(), $locked, $data, (int) $data['version']));

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.customer_updated'));
    }

    public function updateLines(Request $request, Order $order)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'lines.*.price_mode' => ['nullable', Rule::in(['keep_historical', 'use_current', 'manual'])],
            'lines.*.manual_price' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'lines.*.manual_price_reason' => ['nullable', 'string', 'max:255'],
            'restoration_quantities' => ['nullable', 'array'],
            'restoration_quantities.*' => ['integer', 'min:0'],
            'discrepancy_reasons' => ['nullable', 'array'],
            'discrepancy_reasons.*' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->commercialEdit($request, $order, $data, fn (Order $locked) => $this->management->updateLines(
            $request->user(),
            $locked,
            $data['lines'],
            (int) $data['version'],
            $data['restoration_quantities'] ?? [],
            $data['discrepancy_reasons'] ?? [],
            $data['reason'] ?? null
        ));

        return $request->expectsJson()
            ? response()->json(['order' => $updated])
            : redirect()->route('admin.orders.show', $order)->with('notice', __('order.workflow.lines_updated'));
    }

    private function commercialEdit(Request $request, Order $order, array $data, callable $edit): Order
    {
        return DB::transaction(function () use ($request, $order, $data, $edit) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $fields = [
                'final_total_agorot',
                'delivery_fee_agorot',
                'merchandise_coupon_discount_agorot',
                'delivery_coupon_discount_agorot',
                'offer_discount_agorot',
                'promotional_offer_discount_agorot',
            ];
            $before = [
                ...$locked->only($fields),
                'gift_units_count' => (int) $locked->items()->where('line_type', 'gift')->sum('quantity'),
            ];
            $updated = $edit($locked);
            $after = [
                ...$updated->only($fields),
                'gift_units_count' => (int) $updated->items()->where('line_type', 'gift')->sum('quantity'),
            ];
            if ($before === $after) {
                return $updated;
            }
            $token = hash_hmac('sha256', json_encode([
                $request->user()->id, $order->id, $request->route()->getName(),
                array_filter(Arr::dot($data), fn ($value) => ! is_array($value)), $before, $after,
            ], JSON_THROW_ON_ERROR), config('app.key'));
            $supplied = $request->input('confirmation_token');
            if (is_string($supplied) && hash_equals($token, $supplied)) {
                return $updated;
            }
            $preview = ['before' => $before, 'after' => $after, 'confirmation_token' => $token];
            // Raising the response inside the transaction rolls back the trial edit and its after-commit events.
            throw new HttpResponseException($request->expectsJson()
                ? response()->json(['message' => __('corrections.review_edit'), ...$preview], 409)
                : response()->view('orders.admin.review-edit', [
                    ...$preview, 'order' => $order, 'formData' => $data, 'formAction' => $request->url(),
                ], 409));
        });
    }
}
