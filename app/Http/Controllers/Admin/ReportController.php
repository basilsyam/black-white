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
        $metrics = $this->reports->dashboard($request->only(['period', 'date_from', 'date_to']));

        return view('reports.admin.dashboard', compact('metrics'));
    }

    public function orders(Request $request)
    {
        Gate::authorize('reports.view');

        $filters = $request->only([
            'q', 'date_from', 'date_to', 'status', 'payment_status', 'delivery_region_id',
            'customer_audience', 'source', 'responsible_employee_id', 'product_id',
            'brand_id', 'category_id', 'coupon_id', 'refund_review_status',
        ]);

        $orders = $this->reports->ordersQuery($filters)->paginate(25)->withQueryString();
        $statuses = OrderStatus::visible()->orderBy('sort_order')->get();
        $regions = DeliveryRegion::orderBy('sort_order')->get();
        $employees = User::whereIn('account_type', ['owner', 'employee'])->orderBy('name')->get();

        return view('reports.admin.orders', compact('orders', 'statuses', 'regions', 'employees'));
    }

    public function sales(Request $request)
    {
        Gate::authorize('reports.view');
        $rows = $this->reports->productSales($request->only(['date_from', 'date_to', 'product_type']));

        return view('reports.admin.sales', compact('rows'));
    }

    public function inventory(Request $request)
    {
        Gate::authorize('stock.view_movements');
        $movements = $this->reports->inventoryMovementsQuery($request->only([
            'movement_type', 'product_id', 'variant_id', 'user_id', 'date_from', 'date_to',
        ]))->paginate(30)->withQueryString();

        $stockSnapshot = $this->reports->currentStockSnapshot();

        return view('reports.admin.inventory', compact('movements', 'stockSnapshot'));
    }

    public function financial(Request $request)
    {
        Gate::authorize('payments.view');
        Gate::authorize('reports.view');

        $filters = $request->only(['status', 'method', 'transfer_account_id', 'recorded_by', 'date_from', 'date_to']);
        $payments = $this->reports->paymentsQuery($filters)->paginate(25)->withQueryString();
        $accountsSummary = $this->reports->transferAccountSummary($filters);
        $accounts = TransferAccount::withTrashed()->orderBy('sort_order')->get();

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
        $rows = $this->reports->employeeActivity($request->only(['date_from', 'date_to']));

        return view('reports.admin.employees', compact('rows'));
    }

    public function exportOrders(Request $request)
    {
        Gate::authorize('reports.export_excel');

        $filters = $request->only([
            'selected_ids', 'q', 'date_from', 'date_to', 'status', 'payment_status',
            'delivery_region_id', 'customer_audience', 'source', 'responsible_employee_id',
        ]);

        $orders = $this->reports->ordersQuery($filters)
            ->with(['items', 'payments.transferAccount', 'payments.recorder', 'refundReviews.refund', 'notes'])
            ->limit((int) config('backup.max_sync_export_rows', 2000))
            ->get();

        $isRtl = in_array(app()->getLocale(), ['ar', 'he'], true);

        $summaryRows = [];
        $itemRows = [];
        $paymentRows = [];
        $refundRows = [];

        foreach ($orders as $order) {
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
                ['type' => 'number', 'value' => Money::fromAgorot($order->merchandise_coupon_discount_agorot + $order->delivery_coupon_discount_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->delivery_fee_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->final_total_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->paid_amount_agorot)],
                ['type' => 'number', 'value' => Money::fromAgorot($order->refunded_amount_agorot)],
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
            [['type' => 'text', 'value' => 'Generated At'], ['type' => 'text', 'value' => now()->setTimezone(ReportingService::BUSINESS_TZ)->toIso8601String()]],
            [['type' => 'text', 'value' => 'Timezone'], ['type' => 'text', 'value' => ReportingService::BUSINESS_TZ]],
            [['type' => 'text', 'value' => 'Currency'], ['type' => 'text', 'value' => 'ILS']],
            [['type' => 'text', 'value' => 'Exported By'], ['type' => 'text', 'value' => $request->user()->name]],
            [['type' => 'text', 'value' => 'Order Count'], ['type' => 'number', 'value' => $orders->count()]],
        ];

        $sheets = [
            [
                'title' => __('reports.sheet_orders'),
                'headers' => [
                    __('order.order_number'), __('order.full_name'), __('order.phone'), __('order.delivery_region'),
                    'Governorate', 'Street', 'Building', __('order.status'), 'Payment Status',
                    'Audience', 'Source', 'Merchandise', 'Offer Discount', 'Coupon Discount',
                    __('order.delivery_fee'), __('order.total'), 'Net Received', 'Refunded', __('order.created_at'),
                ],
                'rows' => $summaryRows,
            ],
            [
                'title' => __('reports.sheet_items'),
                'headers' => [__('order.order_number'), __('order.product'), __('order.variant'), 'SKU', __('order.quantity'), 'Original Unit', 'Promo Discount', 'Coupon Discount', __('order.total')],
                'rows' => $itemRows,
            ],
            [
                'title' => __('reports.sheet_payments'),
                'headers' => [__('order.order_number'), 'Method', 'Transfer Account', 'Amount', 'Date', 'Employee', 'Status', 'Notes'],
                'rows' => $paymentRows,
            ],
            [
                'title' => __('reports.sheet_refunds'),
                'headers' => [__('order.order_number'), 'Requested', 'Approved', 'Refunded', 'Status', 'Reason', 'Requested At'],
                'rows' => $refundRows,
            ],
            [
                'title' => __('reports.sheet_info'),
                'headers' => ['Key', 'Value'],
                'rows' => $infoRows,
            ],
        ];

        $path = $this->xlsx->generate($sheets, $isRtl);

        return response()->download($path, 'orders-report-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function exportPayments(Request $request)
    {
        Gate::authorize('reports.export_excel');
        Gate::authorize('payments.view');

        $filters = $request->only(['status', 'method', 'transfer_account_id', 'recorded_by', 'date_from', 'date_to']);
        $payments = $this->reports->paymentsQuery($filters)->limit(2000)->get();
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
            'headers' => ['Reference', __('order.order_number'), __('order.full_name'), 'Method', 'Account', 'Amount (ILS)', 'Paid At', 'Employee', 'Status', 'Notes'],
            'rows' => $rows,
        ]], $isRtl);

        return response()->download($path, 'payments-report-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
