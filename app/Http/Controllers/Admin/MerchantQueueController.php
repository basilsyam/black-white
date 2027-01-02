<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountAudit;
use App\Models\MerchantApplication;
use App\Models\MerchantProfileChange;
use App\Models\User;
use App\Services\MerchantApplicationService;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MerchantQueueController extends Controller
{
    public function __construct(private MerchantApplicationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('merchants.view');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:all,pending,approved,rejected,suspended'],
        ]);

        $q = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');

        $counts = $this->statusCounts();

        $query = MerchantApplication::query()
            ->with('user:id,name,email,phone,phone_canonical,account_type,merchant_status,active')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($q !== '') {
            $normalizedPhone = PhoneNumber::normalizeE164($q);
            $lowerQ = strtolower($q);
            $query->where(function ($sub) use ($q, $lowerQ, $normalizedPhone) {
                $sub->whereLike('reference', "%{$q}%")
                    ->orWhereLike('business_name', "%{$q}%")
                    ->orWhereLike('responsible_name', "%{$q}%")
                    ->orWhereLike('business_email', "%{$lowerQ}%")
                    ->orWhereLike('business_phone', "%{$q}%");
                if ($normalizedPhone !== null) {
                    $sub->orWhere('business_phone', $normalizedPhone);
                }
            });
        }

        $applications = $query->paginate(20)->withQueryString();

        $pendingChanges = $request->user()->account_type === 'owner'
            ? MerchantProfileChange::query()
                ->with(['user:id,name,email', 'application:id,reference,business_name'])
                ->where('status', 'pending')
                ->latest('id')
                ->limit(20)
                ->get()
            : collect();

        $selected = null;
        if ($request->filled('selected')) {
            $app = MerchantApplication::with('user')->find($request->integer('selected'));
            if ($app) {
                $selected = $this->prepareDetail($request->user(), $app);
            }
        }

        if ($request->header('X-BW-Partial') === '1') {
            $html = view('merchants.admin.applications-list', [
                'applications' => $applications,
            ])->render();

            if ($request->expectsJson()) {
                return response()->json([
                    'html' => $html,
                    'counts' => $counts,
                ])->header('Cache-Control', 'private, no-store');
            }

            return response($html)->header('Cache-Control', 'private, no-store');
        }

        return response()
            ->view('merchants.admin.applications', [
                'applications' => $applications,
                'counts' => $counts,
                'q' => $q,
                'status' => $status,
                'selected' => $selected,
                'pendingChanges' => $pendingChanges,
                'isAdmin' => $request->user()->account_type === 'owner',
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, MerchantApplication $application)
    {
        Gate::authorize('merchants.view');
        $application->load('user');
        $detail = $this->prepareDetail($request->user(), $application);

        if ($request->header('X-BW-Partial') === '1' || $request->expectsJson()) {
            return response()->json([
                'application_id' => $application->id,
                'html' => view('merchants.admin.application-detail', $detail)->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return response()
            ->view('merchants.admin.application-show', $detail)
            ->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, MerchantApplication $application)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:300'],
            'version' => ['nullable', 'integer', 'min:1'],
            'staff_password' => ['required', 'string', 'max:255'],
        ]);

        $updated = $this->service->decide(
            $request->user(),
            $application,
            $data['decision'],
            $data['reason'] ?? null,
            $data['staff_password'],
            isset($data['version']) ? (int) $data['version'] : null,
        );

        $message = $updated->status === 'approved'
            ? __('f17.admin.approved_notice')
            : __('f17.admin.rejected_notice');

        if ($request->expectsJson()) {
            $detail = $this->prepareDetail($request->user(), $updated->load('user'));

            return response()->json([
                'message' => $message,
                'status' => $updated->status,
                'counts' => $this->statusCounts(),
                'html' => view('merchants.admin.application-detail', $detail)->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('admin.merchant-applications.show', $updated)->with('notice', $message);
    }

    public function suspendEntitlement(Request $request, User $merchant)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:300'],
            'staff_password' => ['required', 'string', 'max:255'],
        ]);

        $this->service->suspendEntitlement($request->user(), $merchant, $data['reason'], $data['staff_password']);

        if ($request->expectsJson()) {
            $latestApp = MerchantApplication::with('user')->where('user_id', $merchant->id)->latest('id')->first();
            $detailHtml = $latestApp ? view('merchants.admin.application-detail', $this->prepareDetail($request->user(), $latestApp))->render() : null;

            return response()->json([
                'message' => __('f17.admin.suspended_notice'),
                'counts' => $this->statusCounts(),
                'html' => $detailHtml,
            ])->header('Cache-Control', 'private, no-store');
        }

        return back()->with('notice', __('f17.admin.suspended_notice'));
    }

    public function reactivateEntitlement(Request $request, User $merchant)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:300'],
            'staff_password' => ['required', 'string', 'max:255'],
        ]);

        $this->service->reactivateEntitlement($request->user(), $merchant, $data['reason'], $data['staff_password']);

        if ($request->expectsJson()) {
            $latestApp = MerchantApplication::with('user')->where('user_id', $merchant->id)->latest('id')->first();
            $detailHtml = $latestApp ? view('merchants.admin.application-detail', $this->prepareDetail($request->user(), $latestApp))->render() : null;

            return response()->json([
                'message' => __('f17.admin.reactivated_notice'),
                'counts' => $this->statusCounts(),
                'html' => $detailHtml,
            ])->header('Cache-Control', 'private, no-store');
        }

        return back()->with('notice', __('f17.admin.reactivated_notice'));
    }

    public function reviewProfileChange(Request $request, MerchantProfileChange $change)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:300'],
            'staff_password' => ['required', 'string', 'max:255'],
        ]);

        $updated = $this->service->reviewProfileChange(
            $request->user(),
            $change,
            $data['decision'],
            $data['reason'] ?? null,
            $data['staff_password'],
        );

        $message = $updated->status === 'approved'
            ? __('f17.admin.profile_change_approved')
            : __('f17.admin.profile_change_rejected');

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'status' => $updated->status])->header('Cache-Control', 'private, no-store');
        }

        return back()->with('notice', $message);
    }

    private function prepareDetail(User $actor, MerchantApplication $application): array
    {
        $validE164 = PhoneNumber::normalizeE164($application->business_phone);
        $whatsappDigits = $validE164 ? ltrim($validE164, '+') : null;

        $audits = $actor->account_type === 'owner'
            ? AccountAudit::query()
                ->with('actor:id,name,username')
                ->where('target_id', $application->user_id)
                ->whereLike('action', 'merchant.%')
                ->latest('id')
                ->limit(15)
                ->get()
            : collect();

        $pendingChange = MerchantProfileChange::query()
            ->where('user_id', $application->user_id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        return [
            'application' => $application,
            'validE164' => $validE164,
            'telUrl' => $validE164 ? 'tel:'.$validE164 : null,
            'whatsappUrl' => $whatsappDigits ? 'https://wa.me/'.$whatsappDigits : null,
            'isAdmin' => $actor->account_type === 'owner',
            'audits' => $audits,
            'pendingChange' => $pendingChange,
        ];
    }

    /**
     * @return array{all: int, pending: int, approved: int, rejected: int, suspended: int}
     */
    private function statusCounts(): array
    {
        $byStatus = MerchantApplication::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pending = (int) ($byStatus['pending'] ?? 0);
        $approved = (int) ($byStatus['approved'] ?? 0);
        $rejected = (int) ($byStatus['rejected'] ?? 0);
        $suspended = (int) ($byStatus['suspended'] ?? 0);

        return [
            'all' => $pending + $approved + $rejected + $suspended,
            'pending' => $pending,
            'approved' => $approved,
            'rejected' => $rejected,
            'suspended' => $suspended,
        ];
    }
}
