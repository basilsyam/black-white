<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyPeriodLog;
use App\Models\LoyaltyPointMovement;
use App\Models\User;
use App\Services\LoyaltyPointsService;
use App\Services\XlsxExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LoyaltyController extends Controller
{
    public function __construct(
        private LoyaltyPointsService $loyalty,
        private XlsxExporter $xlsx,
    ) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $canRetail = Gate::forUser($actor)->allows('loyalty.view_retail');
        $canWholesale = Gate::forUser($actor)->allows('loyalty.view_wholesale');
        $canLedger = Gate::forUser($actor)->allows('loyalty.view_ledger');
        $canReports = Gate::forUser($actor)->allows('loyalty.view_reports');
        $canSettings = Gate::forUser($actor)->allows('loyalty.manage_settings')
            || Gate::forUser($actor)->allows('loyalty.manage_visibility');

        abort_unless($canRetail || $canWholesale || $canLedger || $canReports || $canSettings, 403);

        $tab = (string) $request->query('tab', ($canRetail || $canWholesale) ? 'balances' : ($canLedger ? 'ledger' : ($canReports ? 'reports' : 'settings')));
        $allowedAudiences = array_values(array_filter([
            $canRetail ? 'retail' : null,
            $canWholesale ? 'wholesale' : null,
        ]));

        $search = trim((string) $request->query('q', ''));
        $audienceFilter = (string) $request->query('audience', 'all');
        $movementType = (string) $request->query('movement_type', 'all');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $accountsQuery = LoyaltyAccount::query()
            ->with('user:id,name,username,phone,email,account_type,merchant_status,active')
            ->when($allowedAudiences !== [], fn ($q) => $q->whereIn('audience', $allowedAudiences), fn ($q) => $q->whereRaw('1 = 0'))
            ->when(in_array($audienceFilter, ['retail', 'wholesale'], true), fn ($q) => $q->where('audience', $audienceFilter))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->whereHas('user', function ($uq) use ($like): void {
                    $uq->where('name', 'like', $like)
                        ->orWhere('username', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->orderByDesc('balance_points')
            ->orderByDesc('id');

        $accounts = $accountsQuery->paginate(15, ['*'], 'accounts_page')->withQueryString();

        $movementsQuery = LoyaltyPointMovement::query()
            ->with(['user:id,name,username,account_type,merchant_status', 'order:id,order_number', 'actor:id,name'])
            ->whereHas('account', fn ($q) => $allowedAudiences !== [] ? $q->whereIn('audience', $allowedAudiences) : $q->whereRaw('1 = 0'))
            ->when(in_array($audienceFilter, ['retail', 'wholesale'], true), fn ($q) => $q->whereHas('account', fn ($aq) => $aq->where('audience', $audienceFilter)))
            ->when($movementType !== 'all' && $movementType !== '', fn ($q) => $q->where('movement_type', $movementType))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('reference', 'like', $like)
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $like)->orWhere('username', 'like', $like))
                        ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', $like));
                });
            })
            ->orderByDesc('id');

        $movements = $canLedger
            ? $movementsQuery->paginate(15, ['*'], 'ledger_page')->withQueryString()
            : LoyaltyPointMovement::query()->whereRaw('1 = 0')->paginate(15);

        $summary = [
            'accounts_count' => (int) LoyaltyAccount::query()->when($allowedAudiences !== [], fn ($q) => $q->whereIn('audience', $allowedAudiences), fn ($q) => $q->whereRaw('1 = 0'))->count(),
            'total_balance' => (int) LoyaltyAccount::query()->when($allowedAudiences !== [], fn ($q) => $q->whereIn('audience', $allowedAudiences), fn ($q) => $q->whereRaw('1 = 0'))->sum('balance_points'),
            'total_earned' => (int) LoyaltyAccount::query()->when($allowedAudiences !== [], fn ($q) => $q->whereIn('audience', $allowedAudiences), fn ($q) => $q->whereRaw('1 = 0'))->sum('total_earned_points'),
            'total_reversed' => (int) LoyaltyAccount::query()->when($allowedAudiences !== [], fn ($q) => $q->whereIn('audience', $allowedAudiences), fn ($q) => $q->whereRaw('1 = 0'))->sum('total_reversed_points'),
            'pending_settlement' => (int) LoyaltyAccount::query()->when($allowedAudiences !== [], fn ($q) => $q->whereIn('audience', $allowedAudiences), fn ($q) => $q->whereRaw('1 = 0'))->sum('pending_settlement_points'),
        ];

        $setting = $this->loyalty->settings();
        $periodLogs = $canSettings
            ? LoyaltyPeriodLog::query()->with('actor:id,name')->latest('id')->limit(15)->get()
            : collect();

        $viewData = compact(
            'tab',
            'accounts',
            'movements',
            'summary',
            'setting',
            'periodLogs',
            'search',
            'audienceFilter',
            'movementType',
            'dateFrom',
            'dateTo',
            'canRetail',
            'canWholesale',
            'canLedger',
            'canReports',
            'canSettings',
        );

        if ($request->header('X-BW-Partial') === '1') {
            return view('admin.loyalty.partials.content', $viewData);
        }

        return view('admin.loyalty.index', $viewData);
    }

    public function adjust(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:add,deduct'],
            'points' => ['required', 'integer', 'min:1', 'max:10000000'],
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $actor = $request->user();
        Gate::forUser($actor)->authorize($validated['type'] === 'deduct' ? 'loyalty.deduct_points' : 'loyalty.add_points');

        $audience = $this->loyalty->resolveUserAudience($user);
        abort_if($audience === null, 422, __('loyalty.validation.ineligible_account'));
        Gate::forUser($actor)->authorize($audience === 'wholesale' ? 'loyalty.view_wholesale' : 'loyalty.view_retail');

        $movement = $this->loyalty->manualAdjust(
            targetUser: $user,
            type: $validated['type'],
            points: (int) $validated['points'],
            reason: $validated['reason'],
            actor: $actor,
            idempotencyKey: $validated['idempotency_key'] ?? null,
        );

        $account = $movement->account()->first();

        return response()->json([
            'message' => __('loyalty.messages.adjusted'),
            'account' => [
                'user_id' => $user->id,
                'balance_points' => $account?->balance_points ?? 0,
                'total_earned_points' => $account?->total_earned_points ?? 0,
                'total_used_points' => $account?->total_used_points ?? 0,
                'total_reversed_points' => $account?->total_reversed_points ?? 0,
                'pending_settlement_points' => $account?->pending_settlement_points ?? 0,
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $actor = $request->user();
        $canSettings = Gate::forUser($actor)->allows('loyalty.manage_settings');
        $canVisibility = Gate::forUser($actor)->allows('loyalty.manage_visibility');
        abort_unless($canSettings || $canVisibility, 403);

        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'show_retail' => ['nullable', 'boolean'],
            'show_wholesale' => ['nullable', 'boolean'],
        ]);

        $payload = [];
        if ($canSettings && array_key_exists('enabled', $validated)) {
            $payload['enabled'] = (bool) $validated['enabled'];
        }
        if ($canVisibility) {
            if (array_key_exists('show_retail', $validated)) {
                $payload['show_retail'] = (bool) $validated['show_retail'];
            }
            if (array_key_exists('show_wholesale', $validated)) {
                $payload['show_wholesale'] = (bool) $validated['show_wholesale'];
            }
        }

        $setting = $this->loyalty->updateSettings($payload, $actor);

        return response()->json([
            'message' => __('loyalty.messages.settings_saved'),
            'setting' => [
                'enabled' => (bool) $setting->enabled,
                'activated_at' => $setting->activated_at?->timezone('Asia/Hebron')->format('Y-m-d H:i'),
                'show_retail' => (bool) $setting->show_retail,
                'show_wholesale' => (bool) $setting->show_wholesale,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('loyalty.export_reports');

        $allowedAudiences = array_values(array_filter([
            Gate::forUser($actor)->allows('loyalty.view_retail') ? 'retail' : null,
            Gate::forUser($actor)->allows('loyalty.view_wholesale') ? 'wholesale' : null,
        ]));

        $accounts = LoyaltyAccount::query()
            ->with('user:id,name,username,phone,email')
            ->when($allowedAudiences !== [], fn ($q) => $q->whereIn('audience', $allowedAudiences), fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByDesc('balance_points')
            ->get();

        $accountRows = $accounts->map(fn (LoyaltyAccount $acc): array => [
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($acc->user?->name ?? '')],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($acc->user?->username ?? '')],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($acc->user?->phone ?? '')],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText(__('loyalty.audiences.'.$acc->audience))],
            ['type' => 'number', 'value' => (int) $acc->balance_points],
            ['type' => 'number', 'value' => (int) $acc->total_earned_points],
            ['type' => 'number', 'value' => (int) $acc->total_used_points],
            ['type' => 'number', 'value' => (int) $acc->total_reversed_points],
            ['type' => 'number', 'value' => (int) $acc->pending_settlement_points],
        ])->all();

        $movements = LoyaltyPointMovement::query()
            ->with(['user:id,name,username', 'order:id,order_number', 'actor:id,name'])
            ->whereHas('account', fn ($q) => $allowedAudiences !== [] ? $q->whereIn('audience', $allowedAudiences) : $q->whereRaw('1 = 0'))
            ->orderByDesc('id')
            ->limit(5000)
            ->get();

        $movementRows = $movements->map(fn (LoyaltyPointMovement $m): array => [
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($m->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') ?? '')],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($m->user?->name ?? '')],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText(__('loyalty.movement_types.'.$m->movement_type))],
            ['type' => 'number', 'value' => (int) $m->points_delta],
            ['type' => 'number', 'value' => (int) $m->balance_after],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($m->order?->order_number ?? $m->reference ?? '')],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($m->reason ?? '')],
            ['type' => 'string', 'value' => XlsxExporter::sanitizeText($m->actor?->name ?? __('loyalty.actor_system'))],
        ])->all();

        $path = $this->xlsx->generate([
            [
                'title' => __('loyalty.export.balances_sheet'),
                'headers' => [
                    __('loyalty.fields.account_name'),
                    __('loyalty.fields.username'),
                    __('loyalty.fields.phone'),
                    __('loyalty.fields.audience'),
                    __('loyalty.fields.current_balance'),
                    __('loyalty.fields.total_earned'),
                    __('loyalty.fields.total_used'),
                    __('loyalty.fields.total_reversed'),
                    __('loyalty.fields.pending_settlement'),
                ],
                'rows' => $accountRows,
            ],
            [
                'title' => __('loyalty.export.ledger_sheet'),
                'headers' => [
                    __('loyalty.fields.date'),
                    __('loyalty.fields.account_name'),
                    __('loyalty.fields.movement_type'),
                    __('loyalty.fields.points'),
                    __('loyalty.fields.balance_after'),
                    __('loyalty.fields.reference'),
                    __('loyalty.fields.reason'),
                    __('loyalty.fields.actor'),
                ],
                'rows' => $movementRows,
            ],
        ], rightToLeft: in_array(app()->getLocale(), ['ar', 'he'], true));

        return response()->download($path, 'bw-loyalty-report-'.now()->format('Ymd-His').'.xlsx')->deleteFileAfterSend(true);
    }
}
