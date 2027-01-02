<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryRegion;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderStatus;
use App\Models\RefundReview;
use App\Models\TransferAccount;
use App\Models\User;
use App\Services\ReportingService;
use App\Services\XlsxExporter;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function __construct(
        private ReportingService $reports,
        private XlsxExporter $xlsx,
    ) {}

    public function dashboard(Request $request)
    {
        Gate::authorize('reports.view');
        $filters = $request->validate([
            'period' => ['nullable', 'in:today,yesterday,this_week,this_month,this_year,custom'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $metrics = $this->reports->dashboard($filters);

        return view('reports.admin.dashboard', compact('metrics'));
    }

    public function orders(Request $request)
    {
        Gate::authorize('reports.view');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'string', 'max:64'],
            'payment_status' => ['nullable', 'string', 'max:64'],
            'delivery_region_id' => ['nullable', 'integer', 'min:1'],
            'customer_audience' => ['nullable', 'in:retail,wholesale'],
            'source' => ['nullable', 'string', 'max:32'],
            'responsible_employee_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'coupon_id' => ['nullable', 'integer', 'min:1'],
            'refund_review_status' => ['nullable', 'string', 'max:32'],
        ]);
        if (! $request->user()->can('payments.view')) {
            unset($filters['payment_status'], $filters['refund_review_status']);
        }

        $orders = $this->reports->ordersQuery($filters)->paginate(25)->withQueryString();
        $statuses = OrderStatus::visible()->orderBy('sort_order')->get();
        $regions = DeliveryRegion::orderBy('sort_order')->get();
        $employees = User::whereIn('account_type', ['owner', 'employee'])->orderBy('name')->get();

        return view('reports.admin.orders', compact('orders', 'statuses', 'regions', 'employees'));
    }

    public function sales(Request $request)
    {
        Gate::authorize('reports.view');
        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'product_type' => ['nullable', 'in:perfume,bakhoor,gift_box'],
        ]);
        $rows = $this->reports->productSales($filters);

        return view('reports.admin.sales', compact('rows'));
    }

    public function inventory(Request $request)
    {
        Gate::authorize('stock.view_movements');
        $filters = $request->validate([
            'movement_type' => ['nullable', 'string', 'max:32'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $movements = $this->reports->inventoryMovementsQuery($filters)->paginate(30)->withQueryString();

        $stockSnapshot = $this->reports->currentStockSnapshot();

        return view('reports.admin.inventory', compact('movements', 'stockSnapshot'));
    }

    public function financial(Request $request)
    {
        Gate::authorize('payments.view');
        Gate::authorize('reports.view');

        $filters = $request->validate([
            'status' => ['nullable', 'in:valid,voided'],
            'method' => ['nullable', 'in:cash,transfer'],
            'transfer_account_id' => ['nullable', 'integer', 'min:1'],
            'recorded_by' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $payments = $this->reports->paymentsQuery($filters)->paginate(25)->withQueryString();
        $accountsSummary = $this->reports->transferAccountSummary($filters);
        $accounts = collect($accountsSummary)->pluck('account')->filter()->values();
        if ($accounts->isEmpty()) {
            $accounts = TransferAccount::withTrashed()->orderBy('sort_order')->get();
        }

        $outstanding = Order::whereNotIn('status', ['canceled', 'no_agreement'])
            ->whereColumn('paid_amount_agorot', '<', 'final_total_agorot')
            ->latest('id')->limit(50)->get();

        $excess = Order::whereNotIn('status', ['canceled', 'no_agreement'])
            ->whereColumn('paid_amount_agorot', '>', 'final_total_agorot')
            ->latest('id')->limit(50)->get();

        $canceledPaid = Order::whereIn('status', ['canceled', 'no_agreement'])
            ->where('paid_amount_agorot', '>', 0)
            ->latest('id')->limit(50)->get();

        $refundReviews = RefundReview::with(['order', 'requester', 'decider', 'refund'])->latest('id')->limit(50)->get();

        return view('reports.admin.financial', compact(
            'payments',
            'accountsSummary',
            'accounts',
            'outstanding',
            'excess',
            'canceledPaid',
            'refundReviews'
        ));
    }

    public function promotions()
    {
        Gate::authorize('reports.view');
        $coupons = $this->reports->couponReport();
        $offers = $this->reports->offerReport();

        return view('reports.admin.promotions', compact('coupons', 'offers'));
    }

    public function employees(Request $request)
    {
        Gate::authorize('reports.view');
        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $rows = $this->reports->employeeActivity($filters);

        return view('reports.admin.employees', compact('rows'));
    }

    public function exportShipping(Request $request)
    {
        Gate::authorize('orders.export_shipping');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', 'string', 'max:64'],
            'delivery_region_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $limit = (int) config('backup.max_sync_export_rows', 2000);
        $orders = $this->reports->ordersQuery($filters)->withoutEagerLoads()->limit($limit + 1)->get([
            'id', 'order_number', 'customer_name', 'phone_normalized', 'delivery_region_snapshot',
            'governorate', 'street', 'building_identifier', 'additional_address', 'status',
        ]);
        abort_if($orders->count() > $limit, 422, __('corrections.export_limit', ['limit' => $limit]));

        $statuses = OrderStatus::withTrashed()->whereIn('code', $orders->pluck('status')->unique())->get()->keyBy('code');
        $locale = app()->getLocale();
        $rows = $orders->map(fn (Order $order) => array_map(
            fn ($value) => ['type' => 'text', 'value' => $value ?? ''],
            [
                $order->order_number, $order->customer_name, $order->phone_normalized,
                $order->delivery_region_snapshot["name_{$locale}"] ?? $order->delivery_region_snapshot['name_ar'] ?? '',
                $order->governorate, $order->street, $order->building_identifier, $order->additional_address,
                $statuses->get($order->status)?->localized('name') ?? __("order.statuses.{$order->status}"),
            ]
        ))->all();
        $path = $this->xlsx->generate([[
            'title' => __('shipping.sheet'),
            'headers' => [
                __('order.order_number'), __('order.full_name'), __('order.phone'), __('order.delivery_region'),
                __('corrections.xlsx.governorate'), __('corrections.xlsx.street'), __('corrections.xlsx.building'),
                __('order.additional_address'), __('shipping.delivery_status'),
            ],
            'rows' => $rows,
        ]], in_array($locale, ['ar', 'he'], true));

        return response()->download($path, 'shipping-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    public function exportOrders(Request $request)
    {
        Gate::authorize('reports.export_excel');
        Gate::authorize('payments.view');

        $filters = $request->validate([
            'selected_ids' => ['nullable', 'array', 'max:2000'],
            'selected_ids.*' => ['integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:160'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'string', 'max:64'],
            'payment_status' => ['nullable', 'string', 'max:64'],
            'delivery_region_id' => ['nullable', 'integer', 'min:1'],
            'customer_audience' => ['nullable', 'in:retail,wholesale'],
            'source' => ['nullable', 'string', 'max:32'],
            'responsible_employee_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'coupon_id' => ['nullable', 'integer', 'min:1'],
            'refund_review_status' => ['nullable', 'string', 'max:32'],
        ]);

        $limit = (int) config('backup.max_sync_export_rows', 2000);
        $orders = $this->reports->ordersQuery($filters)
            ->limit($limit + 1)
            ->get();
        abort_if($orders->count() > $limit, 422, __('corrections.export_limit', ['limit' => $limit]));
        $orders->load(['items', 'payments.transferAccount', 'payments.recorder', 'refundReviews.refund', 'notes.author', 'responsibleEmployee']);
        $statusSemantics = OrderStatus::withTrashed()->pluck('fulfillment_semantics', 'code');

        $isRtl = in_array(app()->getLocale(), ['ar', 'he'], true);

        $summaryRows = [];
        $itemRows = [];
        $paymentRows = [];
        $refundRows = [];

        foreach ($orders as $order) {
            $gross = (int) $order->payments->where('status', 'valid')->sum('amount_agorot');
            $net = max(0, $gross - $order->refunded_amount_agorot);
            $collectible = in_array($statusSemantics->get($order->status), ['canceled', 'no_agreement'], true) ? 0 : $order->final_total_agorot;
            $summaryRows[] = [
                ['type' => 'text', 'value' => $order->order_number],
                ['type' => 'text', 'value' => $order->customer_name],
                ['type' => 'text', 'value' => $order->phone_normalized],
                ['type' => 'text', 'value' => $order->deliveryRegion?->localized('name') ?? ''],
                ['type' => 'text', 'value' => $order->governorate],
                ['type' => 'text', 'value' => $order->street],
                ['type' => 'text', 'value' => $order->building_identifier],
                ['type' => 'text', 'value' => $order->status],
                ['type' => 'text', 'value' => $order->payment_status],
                ['type' => 'text', 'value' => $order->customer_audience],
                ['type' => 'text', 'value' => $order->source],
                ['type' => 'number', 'value' => Money::fromAgorot($order->original_merchandise_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->offer_discount_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->merchandise_coupon_discount_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->delivery_coupon_discount_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->delivery_fee_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->final_total_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($gross)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->refunded_amount_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($net)],
                ['type' => 'number', 'value' => Money::fromAgorot(max(0, $collectible - $net))],
                ['type' => 'number', 'value' => Money::fromAgorot(max(0, $net - $collectible))],
                ['type' => 'text', 'value' => $order->responsibleEmployee?->name ?? ''],
                ['type' => 'text', 'value' => $order->notes->map(fn ($note) => trim(($note->author?->name ?? '').' '.$note->note))->implode("\n")],
                ['type' => 'text', 'value' => $order->submitted_at?->setTimezone(ReportingService::BUSINESS_TZ)->format('Y-m-d H:i')],
            ];

            foreach ($order->items as $item) {
                $itemRows[] = [
                    ['type' => 'text', 'value' => $order->order_number],
                    ['type' => 'text', 'value' => $item->product_name],
                    ['type' => 'text', 'value' => $item->variant_name],
                    ['type' => 'text', 'value' => $item->sku],
                    ['type' => 'number', 'value' => $item->quantity],
                    ['type' => 'number', 'value' => Money::fromAgorot($item->original_unit_price_agorot)],
                    ['type' => 'number', 'value' => Money::fromAgorot($item->original_unit_price_agorot - $item->promotional_unit_price_agorot)],
                    ['type' => 'number', 'value' => Money::fromAgorot($item->coupon_discount_agorot)],
                    ['type' => 'number', 'value' => Money::fromAgorot($item->final_line_total_agorot)],
                ];
            }

            foreach ($order->payments as $payment) {
                $paymentRows[] = [
                    ['type' => 'text', 'value' => $order->order_number],
                    ['type' => 'text', 'value' => $payment->method],
                    ['type' => 'text', 'value' => $payment->transfer_account_snapshot['internal_name'] ?? ''],
                    ['type' => 'number', 'value' => Money::fromAgorot($payment->amount_agorot)],
                    ['type' => 'text', 'value' => $payment->paid_at?->setTimezone(ReportingService::BUSINESS_TZ)->format('Y-m-d H:i')],
                    ['type' => 'text', 'value' => $payment->recorder?->name ?? ''],
                    ['type' => 'text', 'value' => $payment->status],
                    ['type' => 'text', 'value' => $payment->notes ?? ''],
                ];
            }

            foreach ($order->refundReviews as $review) {
                $refundRows[] = [
                    ['type' => 'text', 'value' => $order->order_number],
                    ['type' => 'number', 'value' => Money::fromAgorot($review->requested_amount_agorot)],
                    ['type' => 'number', 'value' => $review->approved_amount_agorot !== null ? Money::fromAgorot($review->approved_amount_agorot) : '0.00'],
                    ['type' => 'number', 'value' => $review->refund ? Money::fromAgorot($review->refund->amount_agorot) : '0.00'],
                    ['type' => 'text', 'value' => $review->status],
                    ['type' => 'text', 'value' => $review->reason],
                    ['type' => 'text', 'value' => $review->requested_at?->setTimezone(ReportingService::BUSINESS_TZ)->format('Y-m-d H:i')],
                ];
            }
        }

        $infoRows = [
            [['type' => 'text', 'value' => __('corrections.xlsx.generated_at')], ['type' => 'text', 'value' => now()->setTimezone(ReportingService::BUSINESS_TZ)->toIso8601String()]],
            [['type' => 'text', 'value' => __('corrections.xlsx.timezone')], ['type' => 'text', 'value' => ReportingService::BUSINESS_TZ]],
            [['type' => 'text', 'value' => __('corrections.xlsx.currency')], ['type' => 'text', 'value' => 'ILS']],
            [['type' => 'text', 'value' => __('corrections.xlsx.exported_by')], ['type' => 'text', 'value' => $request->user()->name]],
            [['type' => 'text', 'value' => __('corrections.xlsx.order_count')], ['type' => 'number', 'value' => $orders->count()]],
        ];

        $sheets = [
            [
                'title' => __('reports.sheet_orders'),
                'headers' => [
                    __('order.order_number'), __('order.full_name'), __('order.phone'), __('order.delivery_region'),
                    __('corrections.xlsx.governorate'), __('corrections.xlsx.street'), __('corrections.xlsx.building'), __('order.status'), __('corrections.xlsx.payment_status'),
                    __('corrections.xlsx.audience'), __('corrections.xlsx.source'), __('corrections.xlsx.merchandise'), __('corrections.xlsx.offer_discount'), __('corrections.merchandise_coupon'), __('corrections.delivery_coupon'),
                    __('order.delivery_fee'), __('order.total'), __('corrections.gross'), __('corrections.refunded'), __('corrections.net'),
                    __('corrections.outstanding'), __('corrections.excess'), __('corrections.employee'), __('corrections.notes'), __('order.created_at'),
                ],
                'rows' => $summaryRows,
            ],
            [
                'title' => __('reports.sheet_items'),
                'headers' => [__('order.order_number'), __('order.product'), __('order.variant'), 'SKU', __('order.quantity'), __('corrections.xlsx.original_unit'), __('corrections.xlsx.promo_discount'), __('corrections.xlsx.coupon_discount'), __('order.total')],
                'rows' => $itemRows,
            ],
            [
                'title' => __('reports.sheet_payments'),
                'headers' => [__('order.order_number'), __('corrections.xlsx.method'), __('corrections.xlsx.transfer_account'), __('corrections.xlsx.amount'), __('corrections.xlsx.date'), __('corrections.xlsx.employee'), __('corrections.xlsx.status'), __('corrections.xlsx.notes')],
                'rows' => $paymentRows,
            ],
            [
                'title' => __('reports.sheet_refunds'),
                'headers' => [__('order.order_number'), __('corrections.xlsx.requested'), __('corrections.xlsx.approved'), __('corrections.xlsx.refunded'), __('corrections.xlsx.status'), __('corrections.xlsx.reason'), __('corrections.xlsx.requested_at')],
                'rows' => $refundRows,
            ],
            [
                'title' => __('reports.sheet_info'),
                'headers' => [__('corrections.xlsx.key'), __('corrections.xlsx.value')],
                'rows' => $infoRows,
            ],
        ];

        $path = $this->xlsx->generate($sheets, $isRtl);

        return response()->download($path, 'orders-report-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    public function exportPayments(Request $request)
    {
        Gate::authorize('reports.export_excel');
        Gate::authorize('payments.view');

        $filters = $request->validate([
            'status' => ['nullable', 'in:valid,voided'],
            'method' => ['nullable', 'in:cash,transfer'],
            'transfer_account_id' => ['nullable', 'integer', 'min:1'],
            'recorded_by' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $limit = (int) config('backup.max_sync_export_rows', 2000);
        $payments = $this->reports->paymentsQuery($filters)->limit($limit + 1)->get();
        abort_if($payments->count() > $limit, 422, __('corrections.export_limit', ['limit' => $limit]));
        $isRtl = in_array(app()->getLocale(), ['ar', 'he'], true);

        $rows = $payments->map(fn (OrderPayment $p) => [
            ['type' => 'text', 'value' => $p->payment_reference],
            ['type' => 'text', 'value' => $p->order?->order_number ?? ''],
            ['type' => 'text', 'value' => $p->order?->customer_name ?? ''],
            ['type' => 'text', 'value' => $p->method],
            ['type' => 'text', 'value' => $p->transfer_account_snapshot['internal_name'] ?? ''],
            ['type' => 'number', 'value' => Money::fromAgorot($p->amount_agorot)],
            ['type' => 'text', 'value' => $p->paid_at?->setTimezone(ReportingService::BUSINESS_TZ)->format('Y-m-d H:i')],
            ['type' => 'text', 'value' => $p->recorder?->name ?? ''],
            ['type' => 'text', 'value' => $p->status],
            ['type' => 'text', 'value' => $p->notes ?? ''],
        ])->values()->all();

        $path = $this->xlsx->generate([[
            'title' => __('reports.sheet_payments'),
            'headers' => [__('corrections.xlsx.reference'), __('order.order_number'), __('order.full_name'), __('corrections.xlsx.method'), __('corrections.xlsx.account'), __('corrections.xlsx.amount_ils'), __('corrections.xlsx.paid_at'), __('corrections.xlsx.employee'), __('corrections.xlsx.status'), __('corrections.xlsx.notes')],
            'rows' => $rows,
        ]], $isRtl);

        return response()->download($path, 'payments-report-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }
}
