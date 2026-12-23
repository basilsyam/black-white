<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerPasswordResetRequest;
use App\Services\CustomerRecoveryService;
use App\Support\StorefrontLinks;
use Illuminate\Http\Request;

class CustomerPasswordRecoveryController extends Controller
{
    public function __construct(private CustomerRecoveryService $recovery) {}

    public function showForgot(StorefrontLinks $links)
    {
        $whatsappUrl = $links->whatsappUrl(__('f15.forgot.whatsapp_prefill'));

        return response()
            ->view('accounts.forgot-password', [
                'whatsappUrl' => $whatsappUrl,
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function exchangeToken(Request $request, string $token)
    {
        $record = $this->recovery->findUsableByPlainToken($token);

        if ($record !== null) {
            $request->session()->put('customer_recovery_token_hash', $record->token_hash);
            $request->session()->put('customer_recovery_expires_at', $record->expires_at->timestamp);
        } else {
            $request->session()->forget(['customer_recovery_token_hash', 'customer_recovery_expires_at']);
        }

        return redirect()
            ->route('password.reset.form')
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function showReset(Request $request, StorefrontLinks $links)
    {
        $hash = $request->session()->get('customer_recovery_token_hash');
        $record = $this->recovery->findUsableByHash(is_string($hash) ? $hash : null);

        if ($record === null) {
            $request->session()->forget(['customer_recovery_token_hash', 'customer_recovery_expires_at']);
        }

        return response()
            ->view('accounts.reset-password', [
                'valid' => $record !== null,
                'expiresAt' => $record?->expires_at?->timezone('Asia/Hebron')->format('H:i'),
                'whatsappUrl' => $links->whatsappUrl(__('f15.forgot.whatsapp_prefill')),
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function reset(CustomerPasswordResetRequest $request)
    {
        $hash = $request->session()->get('customer_recovery_token_hash');
        if (! is_string($hash)) {
            return redirect()
                ->route('password.reset.form')
                ->withErrors(['token' => __('f15.recovery.invalid_link')]);
        }

        $this->recovery->consumeAndReset($hash, $request->validated()['password']);

        $request->session()->forget(['customer_recovery_token_hash', 'customer_recovery_expires_at']);
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => __('f15.recovery.reset_success')])
                ->header('Cache-Control', 'private, no-store');
        }

        return redirect()
            ->route('login')
            ->with('notice', __('f15.recovery.reset_success'))
            ->header('Cache-Control', 'private, no-store');
    }
}
