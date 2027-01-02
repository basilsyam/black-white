<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponReservation;
use App\Models\InventoryMovement;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RefundReview;
use App\Models\TransferAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportingService
{
    public const BUSINESS_TZ = 'Asia/Hebron';

    public function __construct(private FinancialService $financials) {}

    /**
     * Resolve UTC start/end bounds from business timezone (Asia/Hebron) presets or custom dates.
     *
     * @return array{preset: string, from_local: string, to_local: string, from_utc: CarbonImmutable, to_utc: CarbonImmutable}
     */
    public function resolveDateRange(array $input): array
    {
        $preset = $input['period'] ?? 'this_month';
        $nowLocal = CarbonImmutable::now(self::BUSINESS_TZ);

        [$fromLocal, $toLocal] = match ($preset) {
            'today' => [$nowLocal->startOfDay(), $nowLocal->endOfDay()],
            'yesterday' => [$nowLocal->subDay()->startOfDay(), $nowLocal->subDay()->endOfDay()],
            'this_week' => [$nowLocal->startOfWeek(), $nowLocal->endOfWeek()],
            'this_year' => [$nowLocal->startOfYear(), $nowLocal->endOfYear()],
            'custom' => [
                ! empty($input['date_from'])
                    ? CarbonImmutable::parse((string) $input['date_from'], self::BUSINESS_TZ)->startOfDay()
                    : $nowLocal->startOfMonth(),
                ! empty($input['date_to'])
                    ? CarbonImmutable::parse((string) $input['date_to'], self::BUSINESS_TZ)->endOfDay()
                    : $nowLocal->endOfDay(),
            ],
            default => [$nowLocal->startOfMonth(), $nowLocal->endOfMonth()],
        };

        return [
            'preset' => $preset,
            'from_local' => $fromLocal->toDateString(),
            'to_local' => $toLocal->toDateString(),
            'from_utc' => $fromLocal->utc(),
            'to_utc' => $toLocal->utc(),
        ];
    }

    /**
     * Dashboard metrics grouped by operational, sales, financial, and merchant dimensions.
     *
     * @return array<string, mixed>
     */
    public function dashboard(array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        $from = $range['from_utc'];
        $to = $range['to_utc'];

        // Order counts & values by submitted_at (no join multiplication)
        $ordersInPeriod = Order::query()->whereBetween('submitted_at', [$from, $to]);

        $statusCounts = (clone $ordersInPeriod)
            ->select('status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->all();

        $paymentStatusCounts = (clone $ordersInPeriod)
            ->select('payment_status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('payment_status')
            ->pluck('cnt', 'payment_status')
            ->all();

        $audienceBreakdown = (clone $ordersInPeriod)
            ->select('customer_audience', DB::raw('COUNT(*) as cnt'), DB::raw('COALESCE(SUM(final_total_agorot), 0) as total_agorot'))
            ->groupBy('customer_audience')
            ->get()
            ->keyBy('customer_audience')
            ->toArray();

        $submittedValue = (int) array_sum(array_map(static fn (array $row): int => (int) ($row['total_agorot'] ?? 0), $audienceBreakdown));
        $confirmedValue = (int) Order::query()
            ->whereBetween('confirmed_at', [$from, $to])
            ->whereNotIn('status', ['canceled', 'no_agreement'])
            ->sum('final_total_agorot');
        $deliveredValue = (int) Order::query()
            ->whereBetween('delivered_at', [$from, $to])
            ->where('status', 'delivered')
            ->sum('final_total_agorot');
        $completedSalesValue = (int) Order::query()
            ->whereBetween('delivered_at', [$from, $to])
            ->where('status', 'delivered')
            ->where('payment_status', 'paid')
            ->sum('final_total_agorot');

        // Cash-flow metrics by actual transaction date (paid_at / refunded_at)
        $cashFlow = $this->financials->reportingAggregates([
            'date_from' => $range['from_local'],
            'date_to' => $range['to_local'],
        ]);

        // Current balance metrics on active orders (separate from canceled/no_agreement)
        $activeOrders = Order::query()->whereNotIn('status', ['canceled', 'no_agreement']);
        $outstandingCollectible = (int) (clone $activeOrders)
            ->whereColumn('paid_amount_agorot', '<', 'final_total_agorot')
            ->selectRaw('COALESCE(SUM(final_total_agorot - paid_amount_agorot), 0) as agg')
            ->value('agg');

        $excessRequiringReview = (int) (clone $activeOrders)
            ->whereColumn('paid_amount_agorot', '>', 'final_total_agorot')
            ->selectRaw('COALESCE(SUM(paid_amount_agorot - final_total_agorot), 0) as agg')
            ->value('agg');

        $canceledRetained = (int) Order::query()
            ->whereIn('status', ['canceled', 'no_agreement'])
            ->where('paid_amount_agorot', '>', 0)
            ->sum('paid_amount_agorot');

        $pendingRefundRow = RefundReview::where('status', 'pending')
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(requested_amount_agorot), 0) as total')
            ->first();
        $pendingRefundReviewsCount = (int) ($pendingRefundRow->cnt ?? 0);
        $pendingRefundReviewsAmount = (int) ($pendingRefundRow->total ?? 0);

        $merchantCounts = User::where('account_type', 'merchant')
            ->selectRaw("COALESCE(SUM(CASE WHEN merchant_status = 'approved' AND active = 1 THEN 1 ELSE 0 END), 0) as active_cnt, COALESCE(SUM(CASE WHEN merchant_status = 'pending' THEN 1 ELSE 0 END), 0) as pending_cnt")
            ->first();
        $activeMerchants = (int) ($merchantCounts->active_cnt ?? 0);
        $pendingMerchants = (int) ($merchantCounts->pending_cnt ?? 0);
        $customerCount = (clone $ordersInPeriod)
            ->whereNotNull('phone_normalized')
            ->distinct()
            ->count('phone_normalized');
        $publishedProducts = Product::where('publication_status', 'published')->count();
        $lowStockProducts = Product::whereNotNull('stock_display_quantity')
            ->whereHas('variants', fn (Builder $variant) => $variant
                ->where('is_active', true)
                ->whereColumn('stock_quantity', '<=', 'products.stock_display_quantity'))
            ->count();
        $pendingOrders = Order::whereIn('status', ['new', 'awaiting_response'])->count();
        $recentOrders = Order::whereBetween('submitted_at', [$from, $to])
            ->latest('submitted_at')
            ->limit(5)
            ->get(['id', 'order_number', 'status', 'submitted_at']);
        $recentMerchants = User::where('account_type', 'merchant')
            ->whereBetween('created_at', [$from, $to])
            ->latest('created_at')
            ->limit(5)
            ->get(['id', 'name', 'merchant_status', 'created_at']);
        $recentActivities = $recentOrders->map(fn (Order $order) => [
            'type' => 'order',
            'title' => $order->order_number,
            'status' => $order->status,
            'at' => $order->submitted_at,
            'url' => route('admin.orders.show', $order),
        ])->concat($recentMerchants->map(fn (User $merchant) => [
            'type' => 'merchant',
            'title' => $merchant->name,
            'status' => $merchant->merchant_status,
            'at' => $merchant->created_at,
            'url' => route('admin.merchants.show', $merchant),
        ]))->sortByDesc('at')->take(8)->values()->all();

        return [
            'range' => $range,
            'orders' => [
                'total_submitted' => array_sum($statusCounts),
                'by_status' => $statusCounts,
                'by_payment_status' => $paymentStatusCounts,
                'submitted_value_agorot' => $submittedValue,
                'confirmed_value_agorot' => $confirmedValue,
                'delivered_value_agorot' => $deliveredValue,
                'completed_sales_agorot' => $completedSalesValue,
                'audience_breakdown' => $audienceBreakdown,
            ],
            'financial' => [
                'gross_received_agorot' => $cashFlow['gross_received_agorot'],
                'cash_received_agorot' => $cashFlow['cash_received_agorot'],
                'transfer_received_agorot' => $cashFlow['transfer_received_agorot'],
                'refunded_agorot' => $cashFlow['refunded_agorot'],
                'net_received_agorot' => $cashFlow['net_received_agorot'],
                'outstanding_collectible_agorot' => $outstandingCollectible,
                'excess_review_agorot' => $excessRequiringReview,
                'canceled_retained_agorot' => $canceledRetained,
                'pending_refund_reviews_count' => $pendingRefundReviewsCount,
                'pending_refund_reviews_amount_agorot' => $pendingRefundReviewsAmount,
            ],
            'merchants' => [
                'active' => $activeMerchants,
                'pending' => $pendingMerchants,
            ],
            'overview' => [
                'customers' => $customerCount,
                'published_products' => $publishedProducts,
                'low_stock_products' => $lowStockProducts,
                'pending_orders' => $pendingOrders,
                'recent_activities' => $recentActivities,
            ],
        ];
    }

    public function ordersQuery(array $filters = []): Builder
    {
        $query = Order::query()
            ->with(['deliveryRegion', 'responsibleEmployee'])
            ->latest('id');

        if (! empty($filters['selected_ids']) && is_array($filters['selected_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $filters['selected_ids']), fn (int $id) => $id > 0));
            if ($ids !== []) {
                $query->whereIn('id', $ids);
            }
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function (Builder $sub) use ($q) {
                $sub->whereLike('order_number', "%{$q}%")
                    ->orWhereLike('customer_name', "%{$q}%")
                    ->orWhereLike('phone_normalized', "%{$q}%");
            });
        }
        if (! empty($filters['date_from'])) {
            $from = CarbonImmutable::parse((string) $filters['date_from'], self::BUSINESS_TZ)->startOfDay()->utc();
            $query->where('submitted_at', '>=', $from);
        }
        if (! empty($filters['date_to'])) {
            $to = CarbonImmutable::parse((string) $filters['date_to'], self::BUSINESS_TZ)->endOfDay()->utc();
            $query->where('submitted_at', '<=', $to);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['payment_status'])) {
            $query->where('payment_status', $filters['payment_status']);
        }
        if (! empty($filters['delivery_region_id'])) {
            $query->where('delivery_region_id', (int) $filters['delivery_region_id']);
        }
        if (! empty($filters['customer_audience'])) {
            $query->where('customer_audience', $filters['customer_audience']);
        }
        if (! empty($filters['source'])) {
            $query->where('source', $filters['source']);
        }
        if (! empty($filters['responsible_employee_id'])) {
            $query->where('responsible_employee_id', (int) $filters['responsible_employee_id']);
        }
        if (! empty($filters['product_id'])) {
            $pid = (int) $filters['product_id'];
            $query->whereHas('items', fn (Builder $i) => $i->where('product_id', $pid));
        }
        if (! empty($filters['brand_id'])) {
            $bid = (int) $filters['brand_id'];
            $query->whereHas('items.product', fn (Builder $p) => $p->where('brand_id', $bid));
        }
        if (! empty($filters['category_id'])) {
            $cid = (int) $filters['category_id'];
            $query->whereHas('items.product.categories', fn (Builder $c) => $c->where('categories.id', $cid));
        }
        if (! empty($filters['coupon_id'])) {
            $couponId = (int) $filters['coupon_id'];
            $query->whereHas('couponReservations', fn (Builder $r) => $r->where('coupon_id', $couponId));
        }
        if (! empty($filters['refund_review_status'])) {
            $rStatus = $filters['refund_review_status'];
            $query->whereHas('refundReviews', fn (Builder $r) => $r->where('status', $rStatus));
        }

        return $query;
    }

    /**
     * Product & variant sales report using order snapshots (separate completed-sales columns).
     *
     * @return Collection<int, object>
     */
    public function productSales(array $filters = [])
    {
        $query = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->select([
                'order_items.variant_id',
                'order_items.sku',
                'order_items.product_name',
                'order_items.variant_name',
                'order_items.product_type',
                DB::raw("SUM(CASE WHEN order_items.line_type = 'standard' THEN order_items.quantity ELSE 0 END) as qty_ordered"),
                DB::raw("SUM(CASE WHEN order_items.line_type = 'standard' THEN order_items.confirmed_quantity ELSE 0 END) as qty_confirmed"),
                DB::raw("SUM(CASE WHEN orders.status = 'delivered' AND order_items.line_type = 'standard' THEN order_items.quantity ELSE 0 END) as qty_delivered"),
                DB::raw("SUM(CASE WHEN orders.status = 'delivered' AND orders.payment_status = 'paid' AND order_items.line_type = 'standard' THEN order_items.quantity ELSE 0 END) as qty_completed_sales"),
                DB::raw("SUM(CASE WHEN order_items.line_type = 'gift' THEN order_items.quantity ELSE 0 END) as qty_gifted"),
                DB::raw("SUM(CASE WHEN orders.status = 'delivered' AND orders.payment_status = 'paid' AND order_items.line_type = 'standard' THEN order_items.final_line_total_agorot ELSE 0 END) as completed_sales_agorot"),
                DB::raw("SUM(CASE WHEN order_items.line_type = 'standard' THEN (order_items.original_unit_price_agorot - order_items.promotional_unit_price_agorot) * order_items.quantity ELSE 0 END) as product_discount_agorot"),
                DB::raw('SUM(order_items.coupon_discount_agorot) as coupon_discount_agorot'),
                DB::raw("SUM(CASE WHEN order_items.line_type = 'gift' THEN order_items.promotional_offer_discount_agorot ELSE 0 END) as gift_reference_value_agorot"),
            ])
            ->groupBy('order_items.variant_id', 'order_items.sku', 'order_items.product_name', 'order_items.variant_name', 'order_items.product_type')
            ->orderByDesc('qty_completed_sales');

        if (! empty($filters['date_from'])) {
            $from = CarbonImmutable::parse((string) $filters['date_from'], self::BUSINESS_TZ)->startOfDay()->utc();
            $query->where('orders.submitted_at', '>=', $from);
        }
        if (! empty($filters['date_to'])) {
            $to = CarbonImmutable::parse((string) $filters['date_to'], self::BUSINESS_TZ)->endOfDay()->utc();
            $query->where('orders.submitted_at', '<=', $to);
        }
        if (! empty($filters['product_type'])) {
            $query->where('order_items.product_type', $filters['product_type']);
        }

        return $query->get();
    }

    public function inventoryMovementsQuery(array $filters = []): Builder
    {
        $query = InventoryMovement::query()
            ->with(['product', 'variant', 'user', 'order'])
            ->latest('id');

        if (! empty($filters['movement_type'])) {
            $query->where('movement_type', $filters['movement_type']);
        }
        if (! empty($filters['product_id'])) {
            $query->where('product_id', (int) $filters['product_id']);
        }
        if (! empty($filters['variant_id'])) {
            $query->where('variant_id', (int) $filters['variant_id']);
        }
        if (! empty($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['date_from'])) {
            $from = CarbonImmutable::parse((string) $filters['date_from'], self::BUSINESS_TZ)->startOfDay()->utc();
            $query->where('created_at', '>=', $from);
        }
        if (! empty($filters['date_to'])) {
            $to = CarbonImmutable::parse((string) $filters['date_to'], self::BUSINESS_TZ)->endOfDay()->utc();
            $query->where('created_at', '<=', $to);
        }

        return $query;
    }

    public function paymentsQuery(array $filters = []): Builder
    {
        $query = OrderPayment::query()
            ->with(['order', 'transferAccount', 'recorder'])
            ->latest('paid_at')
            ->latest('id');

        if (! empty($filters['status']) && in_array($filters['status'], ['valid', 'voided'], true)) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['method'])) {
            $query->where('method', $filters['method']);
        }
        if (! empty($filters['transfer_account_id'])) {
            $query->where('transfer_account_id', (int) $filters['transfer_account_id']);
        }
        if (! empty($filters['recorded_by'])) {
            $query->where('recorded_by', (int) $filters['recorded_by']);
        }
        if (! empty($filters['date_from'])) {
            $from = CarbonImmutable::parse((string) $filters['date_from'], self::BUSINESS_TZ)->startOfDay()->utc();
            $query->where('paid_at', '>=', $from);
        }
        if (! empty($filters['date_to'])) {
            $to = CarbonImmutable::parse((string) $filters['date_to'], self::BUSINESS_TZ)->endOfDay()->utc();
            $query->where('paid_at', '<=', $to);
        }

        return $query;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function transferAccountSummary(array $filters = [])
    {
        $accounts = TransferAccount::withTrashed()->orderBy('sort_order')->get();
        if ($accounts->isEmpty()) {
            return $accounts;
        }

        $payQuery = OrderPayment::query()
            ->whereNotNull('transfer_account_id')
            ->where('status', 'valid');
        $refQuery = OrderRefund::query()->whereNotNull('transfer_account_id');

        if (! empty($filters['date_from'])) {
            $from = CarbonImmutable::parse((string) $filters['date_from'], self::BUSINESS_TZ)->startOfDay()->utc();
            $payQuery->where('paid_at', '>=', $from);
            $refQuery->where('refunded_at', '>=', $from);
        }
        if (! empty($filters['date_to'])) {
            $to = CarbonImmutable::parse((string) $filters['date_to'], self::BUSINESS_TZ)->endOfDay()->utc();
            $payQuery->where('paid_at', '<=', $to);
            $refQuery->where('refunded_at', '<=', $to);
        }

        $paymentsByAccount = $payQuery
            ->select('transfer_account_id', DB::raw('COUNT(*) as cnt'), DB::raw('COALESCE(SUM(amount_agorot), 0) as received'))
            ->groupBy('transfer_account_id')
            ->get()
            ->keyBy('transfer_account_id');

        $refundsByAccount = $refQuery
            ->select('transfer_account_id', DB::raw('COALESCE(SUM(amount_agorot), 0) as refunded'))
            ->groupBy('transfer_account_id')
            ->pluck('refunded', 'transfer_account_id');

        return $accounts->map(function (TransferAccount $account) use ($paymentsByAccount, $refundsByAccount) {
            $payRow = $paymentsByAccount->get($account->id);
            $received = (int) ($payRow->received ?? 0);
            $count = (int) ($payRow->cnt ?? 0);
            $refunded = (int) ($refundsByAccount->get($account->id) ?? 0);

            return [
                'account' => $account,
                'payment_count' => $count,
                'received_agorot' => $received,
                'refunded_agorot' => $refunded,
                'net_movement_agorot' => $received - $refunded,
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function employeeActivity(array $filters = [])
    {
        $employees = User::whereIn('account_type', ['owner', 'employee'])->orderBy('name')->get();
        if ($employees->isEmpty()) {
            return $employees;
        }

        $employeeIds = $employees->pluck('id')->all();
        $from = ! empty($filters['date_from']) ? CarbonImmutable::parse((string) $filters['date_from'], self::BUSINESS_TZ)->startOfDay()->utc() : null;
        $to = ! empty($filters['date_to']) ? CarbonImmutable::parse((string) $filters['date_to'], self::BUSINESS_TZ)->endOfDay()->utc() : null;

        $histQuery = OrderHistory::query()->whereIn('actor_id', $employeeIds);
        $payQuery = OrderPayment::query()->whereIn('recorded_by', $employeeIds);
        if ($from !== null) {
            $histQuery->where('created_at', '>=', $from);
            $payQuery->where('created_at', '>=', $from);
        }
        if ($to !== null) {
            $histQuery->where('created_at', '<=', $to);
            $payQuery->where('created_at', '<=', $to);
        }

        $actionsByActor = [];
        foreach ($histQuery->select('actor_id', 'action', DB::raw('COUNT(*) as cnt'))->groupBy('actor_id', 'action')->get() as $row) {
            $actionsByActor[(int) $row->actor_id][$row->action] = (int) $row->cnt;
        }

        $paymentsByRecorder = $payQuery
            ->select('recorded_by', DB::raw('COUNT(*) as cnt'))
            ->groupBy('recorded_by')
            ->pluck('cnt', 'recorded_by');

        return $employees->map(function (User $employee) use ($actionsByActor, $paymentsByRecorder) {
            $actions = $actionsByActor[$employee->id] ?? [];

            return [
                'employee' => $employee,
                'manual_created' => (int) ($actions['manual_order_created'] ?? 0),
                'confirmed' => (int) ($actions['order_confirmed'] ?? 0) + (int) ($actions['order_reconfirmed'] ?? 0),
                'contacts_recorded' => (int) ($actions['contact_recorded'] ?? 0),
                'modified' => (int) ($actions['order_lines_updated'] ?? 0) + (int) ($actions['customer_details_updated'] ?? 0),
                'canceled' => (int) ($actions['order_canceled'] ?? 0),
                'payments_recorded' => (int) ($paymentsByRecorder->get($employee->id) ?? 0),
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function couponReport()
    {
        $coupons = Coupon::query()->orderByDesc('id')->get();
        if ($coupons->isEmpty()) {
            return $coupons;
        }

        $couponIds = $coupons->pluck('id')->all();

        $stateCounts = [];
        foreach (CouponReservation::query()
            ->whereIn('coupon_id', $couponIds)
            ->select('coupon_id', 'state', DB::raw('COUNT(*) as cnt'))
            ->groupBy('coupon_id', 'state')
            ->get() as $row) {
            $stateCounts[(int) $row->coupon_id][$row->state] = (int) $row->cnt;
        }

        $completedSalesByCoupon = Order::query()
            ->join('coupon_reservations', 'coupon_reservations.order_reference', '=', 'orders.order_number')
            ->whereIn('coupon_reservations.coupon_id', $couponIds)
            ->where('coupon_reservations.state', 'consumed')
            ->where('orders.status', 'delivered')
            ->where('orders.payment_status', 'paid')
            ->select('coupon_reservations.coupon_id', DB::raw('COALESCE(SUM(orders.final_total_agorot), 0) as total'))
            ->groupBy('coupon_reservations.coupon_id')
            ->pluck('total', 'coupon_reservations.coupon_id');

        return $coupons->map(function (Coupon $coupon) use ($stateCounts, $completedSalesByCoupon) {
            $states = $stateCounts[$coupon->id] ?? [];
            $reserved = (int) ($states['reserved'] ?? 0);
            $consumed = (int) ($states['consumed'] ?? 0);
            $released = (int) ($states['released'] ?? 0);

            return [
                'coupon' => $coupon,
                'reserved' => $reserved,
                'consumed' => $consumed,
                'released' => $released,
                'remaining' => $coupon->max_uses !== null ? max(0, $coupon->max_uses - ($reserved + $consumed)) : null,
                'completed_sales_agorot' => (int) ($completedSalesByCoupon->get($coupon->id) ?? 0),
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function offerReport()
    {
        $offers = Offer::withTrashed()->orderByDesc('id')->get();
        if ($offers->isEmpty()) {
            return $offers;
        }

        $statsByOffer = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('order_items.offer_id', $offers->pluck('id')->all())
            ->select([
                'order_items.offer_id',
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as qty'),
                DB::raw('COALESCE(SUM((order_items.original_unit_price_agorot - order_items.promotional_unit_price_agorot) * order_items.quantity), 0) as discount_agorot'),
                DB::raw("COALESCE(SUM(CASE WHEN orders.status = 'delivered' AND orders.payment_status = 'paid' THEN order_items.final_line_total_agorot ELSE 0 END), 0) as completed_sales_agorot"),
            ])
            ->groupBy('order_items.offer_id')
            ->get()
            ->keyBy('offer_id');

        return $offers->map(function (Offer $offer) use ($statsByOffer) {
            $lineStats = $statsByOffer->get($offer->id);

            return [
                'offer' => $offer,
                'qty' => (int) ($lineStats->qty ?? 0),
                'discount_agorot' => (int) ($lineStats->discount_agorot ?? 0),
                'completed_sales_agorot' => (int) ($lineStats->completed_sales_agorot ?? 0),
            ];
        });
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    public function currentStockSnapshot()
    {
        return ProductVariant::with('product')->orderBy('product_id')->orderBy('sort_order')->get();
    }
}
