<?php

namespace App\Services;

use App\Models\AccountAudit;
use App\Models\CustomerPasswordRecoveryToken;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CustomerRecoveryService
{
    public const TTL_MINUTES = 15;

    public const VERIFICATION_METHODS = [
        'established_whatsapp',
        'established_phone_call',
        'in_person_verified',
        'admin_manual_review',
    ];

    public function __construct(private CustomerAccountService $customerAccounts) {}

    /**
     * @return array{url: string, expires_at: Carbon, ttl_minutes: int}
     */
    public function issue(User $actor, User $target, array $data): array
    {
        $method = (string) ($data['verification_method'] ?? '');
        $outcome = (string) ($data['verification_outcome'] ?? '');
        $reason = trim((string) ($data['reason'] ?? ''));
        $staffPassword = (string) ($data['staff_password'] ?? '');

        if (! in_array($method, self::VERIFICATION_METHODS, true)) {
            throw ValidationException::withMessages(['verification_method' => __('f15.recovery.invalid_method')]);
        }
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('f15.recovery.reason_required')]);
        }

        $denied = null;
        $result = DB::transaction(function () use ($actor, $target, $method, $outcome, $reason, $staffPassword, &$denied) {
            $users = User::whereKey([$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedActor = $users->get($actor->id);
            $lockedTarget = $users->get($target->id);

            Gate::forUser($lockedActor)->authorize('manageCustomer', [$lockedTarget, 'customers.issue_recovery']);

            if (! Hash::check($staffPassword, $lockedActor->password)) {
                throw ValidationException::withMessages(['staff_password' => __('f16.staff.reauth_failed')]);
            }

            if (! $lockedTarget->active) {
                $this->audit($lockedActor, $lockedTarget, 'customer.recovery_denied', [
                    'verification_method' => $method,
                    'verification_outcome' => $outcome,
                    'reason' => 'account_suspended',
                ]);
                $denied = ['customer' => __('f15.recovery.account_suspended')];

                return null;
            }

            if ($outcome !== 'verified') {
                $this->audit($lockedActor, $lockedTarget, 'customer.recovery_denied', [
                    'verification_method' => $method,
                    'verification_outcome' => $outcome !== '' ? $outcome : 'unverified',
                    'reason' => $reason,
                ]);
                $denied = ['verification_outcome' => __('f15.recovery.ownership_required')];

                return null;
            }

            // Revoke all previously issued outstanding links for this customer.
            CustomerPasswordRecoveryToken::query()
                ->where('user_id', $lockedTarget->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $plainToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $plainToken);
            $expiresAt = now()->addMinutes(self::TTL_MINUTES);

            CustomerPasswordRecoveryToken::create([
                'user_id' => $lockedTarget->id,
                'token_hash' => $tokenHash,
                'purpose' => 'customer_recovery',
                'issued_by' => $lockedActor->id,
                'verification_method' => $method,
                'verification_outcome' => 'verified',
                'reason' => $reason,
                'expires_at' => $expiresAt,
            ]);

            // Never record the raw token or recovery URL in audit logs.
            $this->audit($lockedActor, $lockedTarget, 'customer.recovery_issued', [
                'verification_method' => $method,
                'verification_outcome' => 'verified',
                'reason' => $reason,
                'expires_at' => $expiresAt->toIso8601String(),
            ]);

            $baseUrl = rtrim((string) config('app.url'), '/');
            $path = route('password.reset.token', ['token' => $plainToken], false);

            return [
                'url' => $baseUrl.$path,
                'expires_at' => $expiresAt,
                'ttl_minutes' => self::TTL_MINUTES,
            ];
        }, 3);

        if ($denied !== null) {
            throw ValidationException::withMessages($denied);
        }

        return $result;
    }

    public function findUsableByPlainToken(string $plainToken): ?CustomerPasswordRecoveryToken
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $plainToken)) {
            return null;
        }

        return $this->findUsableByHash(hash('sha256', $plainToken));
    }

    public function findUsableByHash(?string $tokenHash): ?CustomerPasswordRecoveryToken
    {
        if (! is_string($tokenHash) || ! preg_match('/\A[a-f0-9]{64}\z/', $tokenHash)) {
            return null;
        }

        $record = CustomerPasswordRecoveryToken::query()
            ->with('user')
            ->where('token_hash', $tokenHash)
            ->where('purpose', 'customer_recovery')
            ->first();

        if (! $record || ! $record->isUsable()) {
            return null;
        }

        if (! $record->user || $record->user->account_type !== 'customer' || ! $record->user->active) {
            return null;
        }

        return $record;
    }

    public function consumeAndReset(string $tokenHash, string $newPassword): User
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $tokenHash)) {
            throw ValidationException::withMessages(['token' => __('f15.recovery.invalid_link')]);
        }

        return DB::transaction(function () use ($tokenHash, $newPassword) {
            $token = CustomerPasswordRecoveryToken::query()
                ->where('token_hash', $tokenHash)
                ->where('purpose', 'customer_recovery')
                ->lockForUpdate()
                ->first();

            if (! $token || ! $token->isUsable()) {
                throw ValidationException::withMessages(['token' => __('f15.recovery.invalid_link')]);
            }

            $user = User::whereKey($token->user_id)->lockForUpdate()->first();
            if (! $user || $user->account_type !== 'customer' || ! $user->active) {
                throw ValidationException::withMessages(['token' => __('f15.recovery.invalid_link')]);
            }

            $token->used_at = now();
            $token->save();

            $user->password = $newPassword;
            $this->customerAccounts->revokeAllSessionsAndTokens($user);
            $user->save();

            $this->audit($user, $user, 'customer.password_reset_completed', [
                'credential_rotated' => true,
            ]);

            return $user->refresh();
        }, 3);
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
