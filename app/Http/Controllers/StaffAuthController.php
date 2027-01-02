<?php

namespace App\Http\Controllers;

use App\Models\AccountAudit;
use App\Models\User;
use App\Services\StaffRecoveryService;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class StaffAuthController extends Controller
{
    public function __construct(private StaffRecoveryService $recovery) {}

    public function showLogin(Request $request)
    {
        if ($request->user()?->isStaff()) {
            return redirect()->to($this->staffHomeUrl($request->user()));
        }

        return $this->noStoreView('staff.auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $identifier = strtolower(trim($data['username']));
        $user = User::query()
            ->whereIn('account_type', ['owner', 'employee'])
            ->where(fn ($q) => $q->whereRaw('LOWER(username) = ?', [$identifier])->orWhereRaw('LOWER(email) = ?', [$identifier]))
            ->first();

        if (! $user || ! $user->active || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => __('staff_auth.errors.invalid_credentials'),
            ]);
        }

        if ($user->must_change_password && $user->temp_password_expires_at && $user->temp_password_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'username' => __('staff_auth.errors.temp_password_expired'),
            ]);
        }

        if ($user->hasTotpEnabled()) {
            $request->session()->regenerate();
            $request->session()->put('staff_pending_totp_user_id', $user->id);
            $request->session()->put('staff_pending_totp_at', now()->timestamp);

            return redirect()->route('staff.totp.challenge')
                ->header('Cache-Control', 'private, no-store')
                ->header('Referrer-Policy', 'no-referrer');
        }

        return $this->completeLogin($request, $user);
    }

    public function showTotpChallenge(Request $request)
    {
        $pendingId = $request->session()->get('staff_pending_totp_user_id');
        $pendingAt = (int) $request->session()->get('staff_pending_totp_at', 0);

        if (! $pendingId || (time() - $pendingAt) > 300) {
            $request->session()->forget(['staff_pending_totp_user_id', 'staff_pending_totp_at']);

            return redirect()->route('staff.login');
        }

        return $this->noStoreView('staff.auth.totp-challenge');
    }

    public function verifyTotpChallenge(Request $request)
    {
        $pendingId = $request->session()->get('staff_pending_totp_user_id');
        $pendingAt = (int) $request->session()->get('staff_pending_totp_at', 0);

        if (! $pendingId || (time() - $pendingAt) > 300) {
            $request->session()->forget(['staff_pending_totp_user_id', 'staff_pending_totp_at']);

            return redirect()->route('staff.login')
                ->withErrors(['code' => __('staff_auth.errors.totp_session_expired')]);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $user = User::query()->whereKey($pendingId)->first();
        if (! $user || ! $user->active || ! $user->isStaff() || ! $user->hasTotpEnabled()) {
            $request->session()->forget(['staff_pending_totp_user_id', 'staff_pending_totp_at']);

            return redirect()->route('staff.login');
        }

        $verified = false;
        $usedRecovery = false;

        if (Totp::verify((string) $user->totp_secret, $data['code'])) {
            $verified = true;
        } else {
            $codes = is_array($user->totp_recovery_codes) ? $user->totp_recovery_codes : [];
            $consumed = Totp::consumeRecoveryCode($codes, $data['code']);
            if ($consumed['matched']) {
                $user->totp_recovery_codes = $consumed['remaining'];
                $user->save();
                $verified = true;
                $usedRecovery = true;
            }
        }

        if (! $verified) {
            throw ValidationException::withMessages([
                'code' => __('staff_auth.errors.totp_invalid'),
            ]);
        }

        $request->session()->forget(['staff_pending_totp_user_id', 'staff_pending_totp_at']);

        AccountAudit::create([
            'actor_id' => $user->id,
            'target_id' => $user->id,
            'action' => $usedRecovery ? 'staff.totp_recovery_code_used' : 'staff.totp_verified',
            'changes' => ['verified' => true],
        ]);

        return $this->completeLogin($request, $user);
    }

    public function showForgot()
    {
        return $this->noStoreView('staff.auth.forgot', [
            'emailRecoveryEnabled' => $this->recovery->isEmailRecoveryEnabled(),
        ]);
    }

    public function sendForgot(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $this->recovery->requestAdminSelfRecovery($data['email'], app()->getLocale());

        $message = $this->recovery->isEmailRecoveryEnabled()
            ? __('staff_auth.forgot.generic_sent')
            : __('staff_auth.forgot.smtp_disabled');

        return back()->with('notice', $message)
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function exchangeResetToken(Request $request, string $token)
    {
        $record = $this->recovery->findUsableByPlainToken($token);

        if ($record !== null) {
            $request->session()->put('staff_recovery_token_hash', $record->token_hash);
        } else {
            $request->session()->forget('staff_recovery_token_hash');
        }

        return redirect()->route('staff.password.reset.form')
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function showReset(Request $request)
    {
        $hash = $request->session()->get('staff_recovery_token_hash');
        $record = $this->recovery->findUsableByHash(is_string($hash) ? $hash : null);

        if ($record === null) {
            $request->session()->forget('staff_recovery_token_hash');
        }

        return $this->noStoreView('staff.auth.reset', [
            'valid' => $record !== null,
            'expiresAt' => $record?->expires_at?->timezone('Asia/Hebron')->format('H:i'),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $hash = $request->session()->get('staff_recovery_token_hash');
        if (! is_string($hash)) {
            return redirect()->route('staff.password.reset.form')
                ->withErrors(['token' => __('staff_auth.errors.invalid_link')]);
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()],
        ]);

        $this->recovery->consumeAndReset($hash, $data['password']);

        $request->session()->forget('staff_recovery_token_hash');
        $request->session()->regenerateToken();

        return redirect()->route('staff.login')
            ->with('notice', __('staff_auth.reset.success'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function showForceChangePassword(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403);

        return $this->noStoreView('staff.auth.change-password');
    }

    public function forceChangePassword(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403);

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('staff_auth.errors.reauth_failed'),
            ]);
        }

        $user->password = $data['password'];
        $user->must_change_password = false;
        $user->temp_password_expires_at = null;
        $this->recovery->revokeSessionsLocked($user);
        $user->save();

        $request->session()->regenerate();
        $request->session()->put('account_session_version', $user->session_version);

        AccountAudit::create([
            'actor_id' => $user->id,
            'target_id' => $user->id,
            'action' => 'staff.forced_password_changed',
            'changes' => ['sessions_revoked' => true],
        ]);

        return redirect()->to($this->staffHomeUrl($user))
            ->with('notice', __('staff_auth.change_password.success'));
    }

    public function showTotpSettings(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403);

        $setupSecret = null;
        $otpauthUri = null;
        if (! $user->hasTotpEnabled()) {
            $setupSecret = $request->session()->get('staff_totp_setup_secret');
            if (! is_string($setupSecret) || strlen($setupSecret) < 16) {
                $setupSecret = Totp::generateSecret();
                $request->session()->put('staff_totp_setup_secret', $setupSecret);
            }
            $otpauthUri = Totp::otpauthUri(config('app.name', 'BLACK & WHITE'), $user->email ?: $user->username, $setupSecret);
        }

        return $this->noStoreView('staff.auth.totp-settings', [
            'user' => $user,
            'setupSecret' => $setupSecret,
            'otpauthUri' => $otpauthUri,
            'recoveryCodes' => $request->session()->pull('staff_new_recovery_codes'),
        ]);
    }

    public function enableTotp(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'staff_password' => ['required', 'string'],
        ]);

        if (! Hash::check($data['staff_password'], $user->password)) {
            throw ValidationException::withMessages(['staff_password' => __('staff_auth.errors.reauth_failed')]);
        }

        $secret = (string) $request->session()->get('staff_totp_setup_secret', '');
        if ($secret === '' || ! Totp::verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('staff_auth.errors.totp_invalid')]);
        }

        $codes = Totp::generateRecoveryCodes(8);
        $user->totp_secret = $secret;
        $user->totp_enabled_at = now();
        $user->totp_recovery_codes = $codes['hashed'];
        $user->save();

        $request->session()->forget('staff_totp_setup_secret');
        $request->session()->flash('staff_new_recovery_codes', $codes['plain']);

        AccountAudit::create([
            'actor_id' => $user->id,
            'target_id' => $user->id,
            'action' => 'staff.totp_enabled',
            'changes' => ['enabled' => true],
        ]);

        return redirect()->route('staff.totp.settings')
            ->with('notice', __('staff_auth.totp.enabled_notice'));
    }

    public function regenerateRecoveryCodes(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff() && $user->hasTotpEnabled(), 403);

        $data = $request->validate([
            'staff_password' => ['required', 'string'],
        ]);

        if (! Hash::check($data['staff_password'], $user->password)) {
            throw ValidationException::withMessages(['staff_password' => __('staff_auth.errors.reauth_failed')]);
        }

        $codes = Totp::generateRecoveryCodes(8);
        $user->totp_recovery_codes = $codes['hashed'];
        $user->save();

        $request->session()->flash('staff_new_recovery_codes', $codes['plain']);

        AccountAudit::create([
            'actor_id' => $user->id,
            'target_id' => $user->id,
            'action' => 'staff.totp_recovery_codes_regenerated',
            'changes' => ['count' => count($codes['plain'])],
        ]);

        return redirect()->route('staff.totp.settings')
            ->with('notice', __('staff_auth.totp.codes_regenerated'));
    }

    private function completeLogin(Request $request, User $user)
    {
        $user->forceFill(['last_login_at' => now()])->save();

        Auth::login($user, false);
        $request->session()->regenerate();
        $request->session()->put('account_session_version', $user->session_version);

        if ($user->must_change_password) {
            return redirect()->route('staff.password.change')
                ->header('Cache-Control', 'private, no-store');
        }

        return redirect()->to($this->staffHomeUrl($user))
            ->header('Cache-Control', 'private, no-store');
    }

    private function staffHomeUrl(User $user): string
    {
        if ($user->account_type === 'owner') {
            return route('admin.dashboard');
        }

        return $user->can('reports.view')
            ? route('admin.dashboard')
            : ($user->can('orders.view') ? route('admin.orders.index') : route('profile'));
    }

    private function noStoreView(string $view, array $data = [])
    {
        return response()
            ->view($view, $data)
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
