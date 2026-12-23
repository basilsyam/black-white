<?php

namespace App\Services;

use App\Models\AccountAudit;
use App\Models\CustomerPasswordRecoveryToken;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CustomerAccountService
{
    public function register(array $data): User
    {
        $email = strtolower(trim((string) $data['email']));
        $phone = PhoneNumber::normalizeWithCallingCode(
            $data['country_calling_code'] ?? null,
            $data['phone'] ?? null,
            $data['phone_region'] ?? null,
        );

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('accounts.phone_format')]);
        }

        try {
            return DB::transaction(function () use ($data, $email, $phone) {
                $user = new User;
                $user->forceFill([
                    'name' => trim((string) $data['name']),
                    'email' => $email,
                    'email_verified_at' => null,
                    'phone' => $phone,
                    'phone_canonical' => $phone,
                    'phone_verified_at' => null,
                    'username' => null,
                    'password' => $data['password'],
                    'account_type' => 'customer',
                    'merchant_status' => null,
                    'active' => true,
                    'terms_accepted_at' => now(),
                    'terms_version' => (string) config('policy.versions.terms'),
                    'privacy_version' => (string) config('policy.versions.privacy'),
                ])->save();

                $this->audit(null, $user, 'customer.registered', [
                    'account_type' => ['before' => null, 'after' => 'customer'],
                    'terms_version' => $user->terms_version,
                    'privacy_version' => $user->privacy_version,
                ]);

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $errors = [];
            if (User::where('email', $email)->exists()) {
                $errors['email'] = __('f15.errors.email_taken');
            }
            if (User::where('phone_canonical', $phone)->exists()) {
                $errors['phone'] = __('f15.errors.phone_taken');
            }
            if ($errors === []) {
                $errors['email'] = __('f15.errors.registration_conflict');
            }

            throw ValidationException::withMessages($errors);
        }
    }

    public function authenticate(string $identifier, string $password): ?User
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        $user = null;
        if (str_contains($trimmed, '@')) {
            $user = User::where('email', strtolower($trimmed))->first();
        } else {
            $e164 = PhoneNumber::normalizeE164($trimmed);
            if ($e164 !== null) {
                $user = User::where('phone_canonical', $e164)->first();
            }
            if ($user === null) {
                $user = User::where('username', strtolower($trimmed))->first();
            }
        }

        if ($user === null) {
            // Constant-work verification to reduce timing oracle between unknown and wrong password.
            Hash::check($password, '$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

            return null;
        }

        if (! Hash::check($password, $user->password)) {
            return null;
        }

        if (! $user->active) {
            return null;
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        return $user;
    }

    public function updateProfileName(User $customer, string $name): User
    {
        return DB::transaction(function () use ($customer, $name) {
            $locked = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $clean = trim($name);
            if ($locked->name !== $clean) {
                $before = $locked->name;
                $locked->name = $clean;
                $locked->save();
                $this->audit($locked, $locked, 'customer.profile_updated', [
                    'profile_fields_changed' => ['name'],
                    'name' => ['before' => $before, 'after' => $clean],
                ]);
            }

            return $locked->refresh();
        }, 3);
    }

    public function changePassword(User $customer, string $currentPassword, string $newPassword, ?string $keepSessionId = null): User
    {
        return DB::transaction(function () use ($customer, $currentPassword, $newPassword, $keepSessionId) {
            $locked = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if (! $locked->active) {
                throw ValidationException::withMessages(['current_password' => __('accounts.invalid_credentials')]);
            }
            if (! Hash::check($currentPassword, $locked->password)) {
                throw ValidationException::withMessages(['current_password' => __('f16.errors.current_password_invalid')]);
            }

            $locked->password = $newPassword;
            $locked->session_version++;
            $locked->remember_token = null;
            $locked->save();

            $this->revokeRecoveryTokens($locked);
            $this->revokeDatabaseSessions($locked, $keepSessionId);

            $this->audit($locked, $locked, 'customer.password_changed', [
                'credential_rotated' => true,
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function staffUpdateProfile(User $actor, User $target, array $data): User
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $users = User::whereKey([$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedActor = $users->get($actor->id);
            $lockedTarget = $users->get($target->id);

            Gate::forUser($lockedActor)->authorize('manageCustomer', [$lockedTarget, 'customers.edit']);

            $cleanName = trim((string) $data['name']);
            if ($lockedTarget->name !== $cleanName) {
                $before = $lockedTarget->name;
                $lockedTarget->name = $cleanName;
                $lockedTarget->save();

                $this->audit($lockedActor, $lockedTarget, 'customer.staff_edited', [
                    'profile_fields_changed' => ['name'],
                    'name' => ['before' => $before, 'after' => $cleanName],
                ]);
            }

            return $lockedTarget->refresh();
        }, 3);
    }

    public function staffSetActivation(User $actor, User $target, bool $active, string $reason, string $staffPassword): User
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => __('f16.staff.reason_required')]);
        }

        return DB::transaction(function () use ($actor, $target, $active, $cleanReason, $staffPassword) {
            $users = User::whereKey([$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedActor = $users->get($actor->id);
            $lockedTarget = $users->get($target->id);

            Gate::forUser($lockedActor)->authorize('manageCustomer', [$lockedTarget, 'customers.set_activation']);

            if (! Hash::check($staffPassword, $lockedActor->password)) {
                throw ValidationException::withMessages(['staff_password' => __('f16.staff.reauth_failed')]);
            }

            abort_if($lockedTarget->active === $active, 409, __('accounts.conflict'));

            $lockedTarget->active = $active;
            if (! $active) {
                $lockedTarget->suspended_reason = $cleanReason;
                $lockedTarget->suspended_at = now();
                $lockedTarget->suspended_by = $lockedActor->id;
                $this->revokeAllSessionsAndTokens($lockedTarget);
            } else {
                $lockedTarget->suspended_reason = null;
                $lockedTarget->suspended_at = null;
                $lockedTarget->suspended_by = null;
            }
            $lockedTarget->save();

            $this->audit($lockedActor, $lockedTarget, 'customer.activation', [
                'active' => ['before' => ! $active, 'after' => $active],
                'reason' => $cleanReason,
            ]);

            return $lockedTarget->refresh();
        }, 3);
    }

    public function revokeAllSessionsAndTokens(User $target): void
    {
        $target->session_version++;
        $target->remember_token = null;
        if ($target->email !== null) {
            DB::table(config('auth.passwords.users.table'))->where('email', $target->email)->delete();
        }
        $this->revokeRecoveryTokens($target);
        $this->revokeDatabaseSessions($target, null);
    }

    private function revokeRecoveryTokens(User $target): void
    {
        CustomerPasswordRecoveryToken::query()
            ->where('user_id', $target->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    private function revokeDatabaseSessions(User $target, ?string $exceptSessionId): void
    {
        if (config('session.driver') === 'database' && ! config('session.connection')) {
            $query = DB::table(config('session.table'))->where('user_id', $target->id);
            if ($exceptSessionId !== null) {
                $query->where('id', '!=', $exceptSessionId);
            }
            $query->delete();
        }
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
