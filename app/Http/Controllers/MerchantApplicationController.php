<?php

namespace App\Http\Controllers;

use App\Http\Requests\MerchantApplicationRequest;
use App\Models\MerchantApplication;
use App\Models\MerchantProfileChange;
use App\Services\MerchantApplicationService;
use App\Support\StorefrontLinks;
use Illuminate\Http\Request;

class MerchantApplicationController extends Controller
{
    public function __construct(private MerchantApplicationService $service) {}

    public function index(Request $request, StorefrontLinks $links)
    {
        $user = $request->user();
        if ($user === null) {
            return redirect()->route('login', ['intended' => route('merchant.apply', [], false)]);
        }

        if (! in_array($user->account_type, ['customer', 'merchant'], true)) {
            abort(403);
        }

        $latest = MerchantApplication::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        $pendingChange = MerchantProfileChange::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $history = MerchantApplication::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return response()
            ->view('merchants.apply', [
                'user' => $user,
                'latest' => $latest,
                'pendingChange' => $pendingChange,
                'history' => $history,
                'salesWhatsappUrl' => $links->whatsappUrl(__('f17.whatsapp_prefill')),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(MerchantApplicationRequest $request)
    {
        $application = $this->service->submit($request->user(), $request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('f17.submitted_notice'),
                'reference' => $application->reference,
                'status' => $application->status,
            ], 201)->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('merchant.apply')->with('notice', __('f17.submitted_notice'));
    }

    public function storeProfileChange(MerchantApplicationRequest $request)
    {
        $change = $this->service->submitProfileChange($request->user(), $request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('f17.profile_change_submitted'),
                'change_id' => $change->id,
                'status' => $change->status,
            ], 201)->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('merchant.apply')->with('notice', __('f17.profile_change_submitted'));
    }
}
