<?php

namespace App\Services;

use App\Events\MerchantApplicationSubmitted;
use App\Models\AccountAudit;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class Accounts
{
    public function create(array $data, string $type, ?User $actor = null): User
    {
        try {
            return DB::transaction(function () use ($data, $type, $actor) {
                if ($type === 'employee') {
                    $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
                    Gate::forUser($actor)->authorize('employees.create');
                }

                $user = new User;
                $user->forceFill([
                    'name' => $data['name'],
                    'username' => $data['username'],
                    'password' => $data['password'],
                    'phone' => $type === 'merchant' ? $data['phone'] : null,
                    'account_type' => $type,
                    'merchant_status' => $type === 'merchant' ? 'pending' : null,
                    'active' => true,
                ])->save();
                $this->audit($actor, $user, 'account.created', [
                    'account_type' => ['before' => null, 'after' => $type],
                    'merchant_status' => ['before' => null, 'after' => $user->merchant_status],
                ]);

                if ($type === 'merchant') {
                    event(new MerchantApplicationSubmitted($user->id));
                }

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if ($type === 'owner' && User::where('account_type', 'owner')->exists()) {
                throw ValidationException::withMessages(['username' => __('accounts.owner_exists')]);
            }

            throw ValidationException::withMessages(['username' => __('validation.unique', ['attribute' => __('accounts.username')])]);
        }
    }

    public function editEmployee(User $actor, User $target, array $data): void
    {
        try {
            $this->locked($actor, $target, function (User $actor, User $target) use ($data) {
                Gate::forUser($actor)->authorize('manageEmployee', [$target, 'employees.edit']);
                $target->fill(['name' => $data['name']])->forceFill(['username' => $data['username']]);
                $passwordChanged = ! empty($data['password']);
                if ($passwordChanged) {
                    $target->password = $data['password'];
                    $this->revoke($target);
                }
                $changed = array_intersect(['name', 'username'], array_keys($target->getDirty()));
                if ($changed || $passwordChanged) {
                    $target->save();
                    $this->audit($actor, $target, 'employee.edited', [
                        'profile_fields_changed' => array_values($changed),
                        'credential_rotated' => $passwordChanged,
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['username' => __('validation.unique', ['attribute' => __('accounts.username')])]);
        }
    }

    public function decide(User $actor, User $target, string $decision): void
    {
        $this->locked($actor, $target, function (User $actor, User $target) use ($decision) {
            Gate::forUser($actor)->authorize('manageMerchant', [$target, 'merchants.decide']);
            abort_unless($target->active && $target->merchant_status === 'pending', 409, __('accounts.conflict'));
            $target->forceFill(['merchant_status' => $decision, 'decision_by' => $actor->id, 'decision_at' => now()])->save();
            $this->audit($actor, $target, 'merchant.decided', [
                'merchant_status' => ['before' => 'pending', 'after' => $decision],
            ]);
        });
    }

    public function activation(User $actor, User $target, bool $active, bool $merchant): void
    {
        $this->locked($actor, $target, function (User $actor, User $target) use ($active, $merchant) {
            $group = $merchant ? 'merchants' : 'employees';
            Gate::forUser($actor)->authorize($merchant ? 'manageMerchant' : 'manageEmployee', [$target, "$group.set_activation"]);
            abort_if($target->active === $active, 409, __('accounts.conflict'));
            $target->active = $active;
            if (! $active) {
                $this->revoke($target);
            }
            $target->save();
            $this->audit($actor, $target, 'account.activation', ['active' => ['before' => ! $active, 'after' => $active]]);
        });
    }

    public function grants(User $actor, User $target, array $keys, int $version): void
    {
        $this->locked($actor, $target, function (User $actor, User $target) use ($keys, $version) {
            Gate::forUser($actor)->authorize('manageEmployee', [$target, 'employees.manage_permissions']);
            abort_if($target->permission_version !== $version, 409, __('accounts.conflict'));

            $before = $target->permissions ?? [];
            // Preserve existing owner-managed grants when a delegated editor changes ordinary grants.
            if ($actor->account_type !== 'owner') {
                abort_if(collect($keys)->contains(fn ($key) => Permissions::protected($key) || ! Permissions::allows($actor, $key)), 403);
                $keys = array_merge($keys, array_filter($before, Permissions::protected(...)));
            }
            foreach ($keys as $key) {
                $dependency = Permissions::dependency($key);
                if ($dependency && ! in_array($dependency, $keys, true)) {
                    throw ValidationException::withMessages(['permissions' => __('accounts.dependency_missing', [
                        'permission' => __("permissions.keys.$key"),
                        'dependency' => __("permissions.keys.$dependency"),
                    ])]);
                }
            }

            sort($keys);
            if ($before === $keys) {
                return;
            }
            $target->forceFill(['permissions' => $keys, 'permission_version' => $version + 1])->save();
            $this->audit($actor, $target, 'employee.permissions', [
                'permissions' => ['before' => $before, 'after' => $keys],
                'added' => array_values(array_diff($keys, $before)),
                'removed' => array_values(array_diff($before, $keys)),
            ]);
        });
    }

    private function locked(User $actor, User $target, callable $operation): void
    {
        DB::transaction(function () use ($actor, $target, $operation) {
            $users = User::query()->whereKey([$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $operation($users->get($actor->id), $users->get($target->id));
        }, 3);
    }

    private function revoke(User $target): void
    {
        $target->session_version++;
        $target->remember_token = null;
        if ($target->email !== null) {
            DB::table(config('auth.passwords.users.table'))->where('email', $target->email)->delete();
        }
        if (config('session.driver') === 'database' && ! config('session.connection')) {
            DB::table(config('session.table'))->where('user_id', $target->id)->delete();
        }
    }

    private function audit(?User $actor, User $target, string $action, array $changes): void
    {
        AccountAudit::create(['actor_id' => $actor?->id, 'target_id' => $target->id, 'action' => $action, 'changes' => $changes]);
    }
}
