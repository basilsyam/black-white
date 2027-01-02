<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Http\Requests\UpdateGrantsRequest;
use App\Models\AccountAudit;
use App\Models\User;
use App\Services\Accounts;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminAccountsController extends Controller
{
    public function __construct(private Accounts $accounts) {}

    public function merchants(Request $request)
    {
        return $this->listing($request, 'merchant');
    }

    public function employees(Request $request)
    {
        return $this->listing($request, 'employee');
    }

    private function listing(Request $request, string $type)
    {
        $group = $type === 'merchant' ? 'merchants' : 'employees';
        Gate::authorize("$group.view");
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'in:0,1'],
            'status' => ['nullable', 'in:pending,approved,rejected'],
        ]);

        $query = User::where('account_type', $type);
        if (($q = $filter['q'] ?? '') !== '') {
            $query->where(function ($query) use ($q, $type) {
                $query->whereLike('name', "%$q%")->orWhereLike('username', "%$q%");
                if ($type === 'merchant') {
                    $query->orWhereLike('phone', "%$q%");
                }
            });
        }
        if (isset($filter['active'])) {
            $query->where('active', $filter['active']);
        }
        if ($type === 'merchant' && isset($filter['status'])) {
            $query->where('merchant_status', $filter['status']);
        }

        return view('accounts.admin.index', ['group' => $group, 'users' => $query->latest('id')->paginate(20)->withQueryString()]);
    }

    public function merchant(User $merchant)
    {
        Gate::authorize('manageMerchant', [$merchant, 'merchants.view']);

        return view('accounts.admin.merchant', compact('merchant'));
    }

    public function decide(Request $request, User $merchant)
    {
        Gate::authorize('manageMerchant', [$merchant, 'merchants.decide']);
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected']]);
        $this->accounts->decide($request->user(), $merchant, $data['decision']);

        return $this->saved($request, 'admin.merchants.show', $merchant);
    }

    public function merchantActivation(Request $request, User $merchant)
    {
        return $this->activation($request, $merchant, true);
    }

    public function employeeActivation(Request $request, User $employee)
    {
        return $this->activation($request, $employee, false);
    }

    private function activation(Request $request, User $target, bool $merchant)
    {
        $group = $merchant ? 'merchants' : 'employees';
        Gate::authorize($merchant ? 'manageMerchant' : 'manageEmployee', [$target, "$group.set_activation"]);
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $this->accounts->activation($request->user(), $target, (bool) $data['active'], $merchant);

        return $this->saved($request, "admin.$group.show", $target);
    }

    public function createEmployee()
    {
        Gate::authorize('employees.create');

        return view('accounts.admin.employee-form', ['employee' => null]);
    }

    public function storeEmployee(AccountRequest $request)
    {
        Gate::authorize('employees.create');
        $employee = $this->accounts->create($request->validated(), 'employee', $request->user());

        return $this->saved($request, 'admin.employees.show', $employee);
    }

    public function employee(Request $request, User $employee)
    {
        Gate::authorize('employees.view');
        abort_unless($employee->account_type === 'employee', 403);

        return view('accounts.admin.employee', [
            'employee' => $employee,
            'groups' => Permissions::GROUPS,
            'owner' => $request->user()->account_type === 'owner',
        ]);
    }

    public function updateEmployee(AccountRequest $request, User $employee)
    {
        $this->accounts->editEmployee($request->user(), $employee, $request->validated());

        return $this->saved($request, 'admin.employees.show', $employee);
    }

    public function updateGrants(UpdateGrantsRequest $request, User $employee)
    {
        $this->accounts->grants($request->user(), $employee, $request->validated('permissions', []), (int) $request->validated('permission_version'));

        return $this->saved($request, 'admin.employees.show', $employee);
    }

    public function audit(Request $request)
    {
        Gate::authorize('reports.view_audit');
        $q = trim((string) $request->query('q', ''));
        $action = trim((string) $request->query('action', ''));

        $query = AccountAudit::with(['actor:id,name,username', 'target:id,name,username'])->latest('id');
        if ($action !== '') {
            $query->where('action', $action);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('action', 'like', "%{$q}%")
                    ->orWhereHas('actor', fn ($a) => $a->where('name', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%"))
                    ->orWhereHas('target', fn ($t) => $t->where('name', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%"));
            });
        }

        return view('accounts.admin.audit', [
            'entries' => $query->paginate(25)->withQueryString(),
            'q' => $q,
            'action' => $action,
        ]);
    }

    public function issueEmployeeResetLink(Request $request, User $employee, \App\Services\StaffRecoveryService $recovery)
    {
        abort_unless($request->user()?->account_type === 'owner', 403);
        $data = $request->validate([
            'staff_password' => ['required', 'string'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $issued = $recovery->issueLinkForEmployee(
            $request->user(),
            $employee,
            $data['staff_password'],
            (bool) ($data['send_email'] ?? false),
            app()->getLocale(),
        );

        return redirect()->route('admin.employees.show', $employee)
            ->with('staff_one_time_link', $issued['url'])
            ->with('staff_one_time_expires', $issued['expires_at']->timezone('Asia/Hebron')->format('H:i'))
            ->with('notice', __('staff_auth.admin.reset_link_issued', [
                'time' => $issued['expires_at']->timezone('Asia/Hebron')->format('H:i'),
            ]));
    }

    public function setEmployeeTempPassword(Request $request, User $employee, \App\Services\StaffRecoveryService $recovery)
    {
        abort_unless($request->user()?->account_type === 'owner', 403);
        $data = $request->validate([
            'staff_password' => ['required', 'string'],
            'temporary_password' => ['nullable', 'string', 'min:12', 'max:128'],
        ]);

        $issued = $recovery->setTemporaryPassword(
            $request->user(),
            $employee,
            $data['staff_password'],
            $data['temporary_password'] ?? null,
        );

        return redirect()->route('admin.employees.show', $employee)
            ->with('staff_one_time_temp_password', $issued['temp_password'])
            ->with('notice', __('staff_auth.admin.temp_password_set'));
    }

    public function revokeEmployeeSessions(Request $request, User $employee, \App\Services\StaffRecoveryService $recovery)
    {
        abort_unless($request->user()?->account_type === 'owner', 403);
        $recovery->forceRevokeSessions($request->user(), $employee);

        return redirect()->route('admin.employees.show', $employee)
            ->with('notice', __('staff_auth.admin.sessions_revoked'));
    }

    private function saved(Request $request, string $route, User $user)
    {
        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route($route, $user)->with('notice', __('accounts.saved'));
    }
}
