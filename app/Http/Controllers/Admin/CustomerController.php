<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountAudit;
use App\Models\User;
use App\Services\CustomerAccountService;
use App\Services\CustomerRecoveryService;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    public function __construct(
        private CustomerAccountService $accounts,
        private CustomerRecoveryService $recovery,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('customers.view');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:all,active,suspended'],
        ]);

        $q = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');

        $query = User::query()
            ->where('account_type', 'customer')
            ->select([
                'id', 'name', 'email', 'phone', 'phone_canonical',
                'email_verified_at', 'phone_verified_at', 'active',
                'suspended_reason', 'suspended_at', 'created_at',
            ])
            ->withCount(['customerOrders', 'addresses']);

        if ($q !== '') {
            $normalizedPhone = PhoneNumber::normalizeE164($q);
            $lowerQ = strtolower($q);
            $query->where(function ($sub) use ($q, $lowerQ, $normalizedPhone) {
                $sub->whereLike('name', "%{$q}%")
                    ->orWhereLike('email', "%{$lowerQ}%")
                    ->orWhereLike('phone', "%{$q}%");
                if ($normalizedPhone !== null) {
                    $sub->orWhere('phone_canonical', $normalizedPhone);
                }
            });
        }

        if ($status === 'active') {
            $query->where('active', true);
        } elseif ($status === 'suspended') {
            $query->where('active', false);
        }

        $customers = $query->orderByDesc('id')->paginate(20)->withQueryString();

        $selectedCustomer = null;
        if ($request->filled('selected')) {
            $candidate = User::query()
                ->where('account_type', 'customer')
                ->whereKey($request->integer('selected'))
                ->first();
            if ($candidate) {
                $selectedCustomer = $this->prepareDetail($request->user(), $candidate);
            }
        }

        if ($request->header('X-BW-Partial') === '1') {
            return response()
                ->view('accounts.admin.customers-list', [
                    'customers' => $customers,
                    'q' => $q,
                    'status' => $status,
                ])
                ->header('Cache-Control', 'private, no-store');
        }

        return response()
            ->view('accounts.admin.customers', [
                'customers' => $customers,
                'q' => $q,
                'status' => $status,
                'selected' => $selectedCustomer,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, User $customer)
    {
        Gate::authorize('manageCustomer', [$customer, 'customers.view']);

        $detail = $this->prepareDetail($request->user(), $customer);

        if ($request->header('X-BW-Partial') === '1' || $request->expectsJson()) {
            $html = view('accounts.admin.customer-detail', $detail)->render();

            return response()->json([
                'customer_id' => $customer->id,
                'html' => $html,
            ])->header('Cache-Control', 'private, no-store');
        }

        return response()
            ->view('accounts.admin.customer-show', $detail)
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, User $customer)
    {
        Gate::authorize('manageCustomer', [$customer, 'customers.edit']);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $updated = $this->accounts->staffUpdateProfile($request->user(), $customer, $data);

        if ($request->expectsJson()) {
            $detail = $this->prepareDetail($request->user(), $updated);

            return response()->json([
                'message' => __('accounts.saved'),
                'name' => $updated->name,
                'html' => view('accounts.admin.customer-detail', $detail)->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('admin.customers.show', $updated)->with('notice', __('accounts.saved'));
    }

    public function setActivation(Request $request, User $customer)
    {
        Gate::authorize('manageCustomer', [$customer, 'customers.set_activation']);

        $data = $request->validate([
            'active' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'staff_password' => ['required', 'string', 'max:255'],
        ]);

        $updated = $this->accounts->staffSetActivation(
            $request->user(),
            $customer,
            (bool) $data['active'],
            $data['reason'],
            $data['staff_password'],
        );

        $message = $updated->active
            ? __('f16.staff.reactivated')
            : __('f16.staff.suspended_notice');

        if ($request->expectsJson()) {
            $detail = $this->prepareDetail($request->user(), $updated);

            return response()->json([
                'message' => $message,
                'active' => $updated->active,
                'html' => view('accounts.admin.customer-detail', $detail)->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('admin.customers.show', $updated)->with('notice', $message);
    }

    public function issueRecovery(Request $request, User $customer)
    {
        Gate::authorize('manageCustomer', [$customer, 'customers.issue_recovery']);

        $data = $request->validate([
            'verification_method' => ['required', 'string', 'in:'.implode(',', CustomerRecoveryService::VERIFICATION_METHODS)],
            'verification_outcome' => ['required', 'string', 'in:verified,unverified,uncertain'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'staff_password' => ['required', 'string', 'max:255'],
        ]);

        $issued = $this->recovery->issue($request->user(), $customer, $data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('f15.recovery.issued_notice'),
                'url' => $issued['url'],
                'expires_at' => $issued['expires_at']->timezone('Asia/Hebron')->format('Y-m-d H:i'),
                'ttl_minutes' => $issued['ttl_minutes'],
            ], 201)
                ->header('Cache-Control', 'private, no-store')
                ->header('Referrer-Policy', 'no-referrer');
        }

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('recovery_link_once', [
                'url' => $issued['url'],
                'expires_at' => $issued['expires_at']->timezone('Asia/Hebron')->format('Y-m-d H:i'),
                'ttl_minutes' => $issued['ttl_minutes'],
            ])
            ->with('notice', __('f15.recovery.issued_notice'));
    }

    private function prepareDetail(User $actor, User $customer): array
    {
        $customer->loadCount(['customerOrders', 'addresses']);

        $validE164 = PhoneNumber::normalizeE164($customer->phone_canonical ?? $customer->phone);
        $whatsappDigits = $validE164 ? ltrim($validE164, '+') : null;

        $audits = $actor->can('customers.view_audit')
            ? AccountAudit::query()
                ->with('actor:id,name,username')
                ->where('target_id', $customer->id)
                ->latest('id')
                ->paginate(10, ['*'], 'audit_page')
                ->withQueryString()
            : null;

        return [
            'customer' => $customer,
            'validE164' => $validE164,
            'whatsappUrl' => $whatsappDigits ? 'https://wa.me/'.$whatsappDigits : null,
            'telUrl' => $validE164 ? 'tel:'.$validE164 : null,
            'audits' => $audits,
            'verificationMethods' => CustomerRecoveryService::VERIFICATION_METHODS,
        ];
    }
}
