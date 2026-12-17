<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TransferAccount;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TransferAccountController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index()
    {
        Gate::authorize('payments.manage_accounts');
        $accounts = TransferAccount::withTrashed()->orderBy('sort_order')->latest('id')->paginate(20);

        return view('orders.admin.transfer-accounts.index', compact('accounts'));
    }

    public function create()
    {
        Gate::authorize('payments.manage_accounts');

        return view('orders.admin.transfer-accounts.form', ['account' => null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'internal_name' => ['required', 'string', 'max:160'],
            'bank_name' => ['required', 'string', 'max:160'],
            'account_holder' => ['required', 'string', 'max:160'],
            'account_number' => ['required', 'string', 'max:120'],
            'iban' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        $account = $this->payments->createTransferAccount($request->user(), $data);

        return $request->expectsJson()
            ? response()->json(['account' => $account], 201)
            : redirect()->route('admin.transfer-accounts.index')->with('notice', __('financial.account_saved'));
    }

    public function edit(TransferAccount $transferAccount)
    {
        Gate::authorize('payments.manage_accounts');

        return view('orders.admin.transfer-accounts.form', ['account' => $transferAccount]);
    }

    public function update(Request $request, TransferAccount $transferAccount)
    {
        $data = $request->validate([
            'internal_name' => ['required', 'string', 'max:160'],
            'bank_name' => ['required', 'string', 'max:160'],
            'account_holder' => ['required', 'string', 'max:160'],
            'account_number' => ['required', 'string', 'max:120'],
            'iban' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        $this->payments->updateTransferAccount($request->user(), $transferAccount, $data);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.transfer-accounts.index')->with('notice', __('financial.account_saved'));
    }

    public function toggle(Request $request, TransferAccount $transferAccount)
    {
        $this->payments->toggleTransferAccount($request->user(), $transferAccount);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.transfer-accounts.index')->with('notice', __('financial.account_saved'));
    }

    public function archive(Request $request, TransferAccount $transferAccount)
    {
        $this->payments->archiveTransferAccount($request->user(), $transferAccount);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.transfer-accounts.index')->with('notice', __('financial.account_archived'));
    }
}
