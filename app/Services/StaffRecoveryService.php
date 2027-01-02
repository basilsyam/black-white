<?php

namespace App\Services;

use App\Mail\StaffPasswordResetMail;
use App\Models\AccountAudit;
use App\Models\StaffPasswordRecoveryToken;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffRecoveryService
{
    public function ttlMinutes(): int
    {
        return max(5, (int) config('auth.staff_recovery.token_ttl_minutes', 15));
    }

    public function tempPasswordTtlHours(): int
    {
        return max(1, (int) config('auth.staff_recovery.temp_password_ttl_hours', 24));
    }

    public function isEmailRecoveryEnabled(): bool
    {
        return (bool) config('auth.staff_recovery.email_recovery_enabled', false);
    }

    /**
     * Admin-only self-service email recovery.
     * Never reveals whether the account exists or is eligible (Account Enumeration protection).
     */
    public function requestAdminSelfRecovery(string $email, string $locale = 'ar'): bool
    {
        if (! $this->isEmailRecoveryEnabled()) {
            return false;
        }

        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail === '' || ! filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $issued = DB::transaction(function () use ($normalizedEmail) {
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->lockForUpdate()
                ->first();

            if ($user === null
                || ! $user->active
                || $user->account_type !== 'owner'
                || empty($user->email)
                || $user->email_verified_at === null) {
                return null;
            }

            $tokenData = $this->createTokenLocked(
                $user,
                StaffPasswordRecoveryToken::PURPOSE_ADMIN_SELF,
                null
            );

            $this->audit($user, $user, 'staff.admin_recovery_requested', [
                'purpose' => StaffPasswordRecoveryToken::PURPOSE_ADMIN_SELF,
                'expires_at' => $tokenData['expires_at']->toIso8601String(),
            ]);

            return [
                'email' => $user->email,
                'url' => $tokenData['url'],
                'expires_at' => $tokenData['expires_at'],
            ];
        }, 3);

        if ($issued === null) {
            return false;
        }

        Mail::to($issued['email'])->send(new StaffPasswordResetMail(
            $issued['url'],
            $this->ttlMinutes(),
            in_array($locale, ['ar', 'en', 'he'], true) ? $locale : 'ar',
        ));

        return true;
    }

    /**
     * Admin generates a one-time reset link for a sales employee (optionally emailed if verified).
     *
     * @return array{url: string, expires_at: Carbon, emailed: bool}
     */
    public function issueLinkForEmployee(
        User $actor,
        User $target,
        string $actorPassword,
        bool $sendEmail = false,
        string $locale = 'ar'
    ): array {
        if ($actor->account_type !== 'owner' || ! $actor->active) {
            abort(403);
        }
        if ($target->account_type !== 'employee' || ! $target->active) {
            throw ValidationException::withMessages(['employee' => __('staff_auth.errors.invalid_staff_target')]);
        }
        if (! Hash::check($actorPassword, $actor->password)) {
            throw ValidationException::withMessages(['staff_password' => __('staff_auth.errors.reauth_failed')]);
        }

        $result = DB::transaction(function () use ($actor, $target) {
            $users = User::whereKey([$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedActor = $users->get($actor->id);
            $lockedTarget = $users->get($target->id);

            if (! $lockedActor || $lockedActor->account_type !== 'owner' || ! $lockedActor->active) {
                abort(403);
            }
            if (! $lockedTarget || $lockedTarget->account_type !== 'employee' || ! $lockedTarget->active) {
                throw ValidationException::withMessages(['employee' => __('staff_auth.errors.invalid_staff_target')]);
            }

            $tokenData = $this->createTokenLocked(
                $lockedTarget,
                StaffPasswordRecoveryToken::PURPOSE_ADMIN_ISSUED_STAFF,
                $lockedActor
            );

            $this->audit($lockedActor, $lockedTarget, 'staff.employee_recovery_link_issued', [
                'purpose' => StaffPasswordRecoveryToken::PURPOSE_ADMIN_ISSUED_STAFF,
                'expires_at' => $tokenData['expires_at']->toIso8601String(),
            ]);

            return [
                'url' => $tokenData['url'],
                'expires_at' => $tokenData['expires_at'],
                'email' => $lockedTarget->email,
                'email_verified_at' => $lockedTarget->email_verified_at,
            ];
        }, 3);

        $emailed = false;
        if ($sendEmail && $this->isEmailRecoveryEnabled() && ! empty($result['email']) && $result['email_verified_at'] !== null) {
            Mail::to($result['email'])->send(new StaffPasswordResetMail(
                $result['url'],
                $this->ttlMinutes(),
                in_array($locale, ['ar', 'en', 'he'], true) ? $locale : 'ar',
            ));
            $emailed = true;
        }

        return [
            'url' => $result['url'],
            'expires_at' => $result['expires_at'],
            'emailed' => $emailed,
        ];
    }

    /**
     * Admin assigns a temporary password to a sales employee (never stored plaintext, forced change on next login).
     *
     * @return array{temp_password: string, expires_at: Carbon}
     */
    public function setTemporaryPassword(
        User $actor,
        User $target,
        string $actorPassword,
        ?string $customPassword = null
    ): array {
        if ($actor->account_type !== 'owner' || ! $actor->active) {
            abort(403);
        }
        if ($target->account_type !== 'employee') {
            throw ValidationException::withMessages(['employee' => __('staff_auth.errors.invalid_staff_target')]);
        }
        if (! Hash::check($actorPassword, $actor->password)) {
            throw ValidationException::withMessages(['staff_password' => __('staff_auth.errors.reauth_failed')]);
        }

        $plainPassword = $customPassword !== null && $customPassword !== ''
            ? $customPassword
            : Str::password(14, letters: true, numbers: true, symbols: true, spaces: false);

        $expiresAt = now()->addHours($this->tempPasswordTtlHours());

        DB::transaction(function () use ($actor, $target, $plainPassword, $expiresAt) {
            $lockedTarget = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ($lockedTarget->account_type !== 'employee') {
                throw ValidationException::withMessages(['employee' => __('staff_auth.errors.invalid_staff_target')]);
            }

            $lockedTarget->password = $plainPassword;
            $lockedTarget->must_change_password = true;
            $lockedTarget->temp_password_expires_at = $expiresAt;
            $this->revokeSessionsLocked($lockedTarget);
            $lockedTarget->save();

            // Revoke outstanding reset tokens too.
            StaffPasswordRecoveryToken::query()
                ->where('user_id', $lockedTarget->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $this->audit($actor, $lockedTarget, 'staff.temp_password_set', [
                'expires_at' => $expiresAt->toIso8601String(),
                'sessions_revoked' => true,
            ]);
        }, 3);

        return [
            'temp_password' => $plainPassword,
            'expires_at' => $expiresAt,
        ];
    }

    public function findUsableByPlainToken(string $plainToken): ?StaffPasswordRecoveryToken
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $plainToken)) {
            return null;
        }

        return $this->findUsableByHash(hash('sha256', $plainToken));
    }

    public function findUsableByHash(?string $tokenHash): ?StaffPasswordRecoveryToken
    {
        if (! is_string($tokenHash) || ! preg_match('/\A[a-f0-9]{64}\z/', $tokenHash)) {
            return null;
        }

        $record = StaffPasswordRecoveryToken::query()
            ->with('user')
            ->where('token_hash', $tokenHash)
            ->first();

        if (! $record || ! $record->isUsable()) {
            return null;
        }

        $user = $record->user;
        if (! $user || ! $user->active || ! $this->userMatchesPurpose($user, $record->purpose)) {
            return null;
        }

        return $record;
    }

    /**
     * Atomically consume token and rotate password without disabling 2FA.
     */
    public function consumeAndReset(string $tokenHash, string $newPassword): User
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $tokenHash)) {
            throw ValidationException::withMessages(['token' => __('staff_auth.errors.invalid_link')]);
        }

        return DB::transaction(function () use ($tokenHash, $newPassword) {
            $token = StaffPasswordRecoveryToken::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $token || ! $token->isUsable()) {
                throw ValidationException::withMessages(['token' => __('staff_auth.errors.invalid_link')]);
            }

            $user = User::whereKey($token->user_id)->lockForUpdate()->first();
            if (! $user || ! $user->active || ! $this->userMatchesPurpose($user, $token->purpose)) {
                throw ValidationException::withMessages(['token' => __('staff_auth.errors.invalid_link')]);
            }

            $token->used_at = now();
            $token->save();

            // Revoke all other outstanding tokens for this user.
            StaffPasswordRecoveryToken::query()
                ->where('user_id', $user->id)
                ->whereKeyNot($token->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $user->password = $newPassword;
            $user->must_change_password = false;
            $user->temp_password_expires_at = null;
            $this->revokeSessionsLocked($user);
            $user->save();

            $this->audit($user, $user, 'staff.password_reset_completed', [
                'purpose' => $token->purpose,
                'totp_preserved' => $user->hasTotpEnabled(),
            ]);

            return $user->refresh();
        }, 3);
    }

    public function forceRevokeSessions(User $actor, User $target): void
    {
        if ($actor->account_type !== 'owner' || ! $actor->active) {
            abort(403);
        }

        DB::transaction(function () use ($actor, $target) {
            $lockedTarget = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $this->revokeSessionsLocked($lockedTarget);
            $lockedTarget->save();

            $this->audit($actor, $lockedTarget, 'staff.sessions_revoked', [
                'by_owner' => true,
            ]);
        }, 3);
    }

    public function revokeSessionsLocked(User $user): void
    {
        $user->session_version = ((int) $user->session_version) + 1;
        $user->remember_token = null;
    }

    private function userMatchesPurpose(User $user, string $purpose): bool
    {
        return match ($purpose) {
            StaffPasswordRecoveryToken::PURPOSE_ADMIN_SELF => $user->account_type === 'owner',
            StaffPasswordRecoveryToken::PURPOSE_ADMIN_ISSUED_STAFF => $user->account_type === 'employee',
            default => false,
        };
    }

    /**
     * @return array{url: string, expires_at: Carbon}
     */
    private function createTokenLocked(User $user, string $purpose, ?User $issuer): array
    {
        StaffPasswordRecoveryToken::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $plainToken = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes($this->ttlMinutes());

        StaffPasswordRecoveryToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainToken),
            'purpose' => $purpose,
            'issued_by' => $issuer?->id,
            'expires_at' => $expiresAt,
        ]);

        // Strictly use configured APP_URL (never untrusted Host header).
        $baseUrl = rtrim((string) config('app.url'), '/');
        $path = route('staff.password.reset.token', ['token' => $plainToken], false);

        return [
            'url' => $baseUrl.$path,
            'expires_at' => $expiresAt,
        ];
    }

    private function audit(?User $actor, User $target, string $action, array $changes): void
    {
        AccountAudit::create([
            'actor_id' => $actor?->id,
            'target_id' => $target->id,
            'action' => $action,
            'changes' => $changes,
        ]);
    }
}
