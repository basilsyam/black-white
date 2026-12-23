<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permissions;

class AccountPolicy
{
    public function manageEmployee(User $actor, User $target, string $ability): bool
    {
        return $target->account_type === 'employee'
            && ! $actor->is($target)
            && Permissions::allows($actor, $ability)
            && ($actor->account_type === 'owner'
                || array_diff($target->permissions ?? [], $actor->permissions ?? []) === []);
    }

    public function manageMerchant(User $actor, User $target, string $ability): bool
    {
        if (! in_array($target->account_type, ['merchant', 'customer'], true)) {
            return false;
        }
        if ($target->account_type === 'customer' && $target->merchant_status === null) {
            return false;
        }
        // Owner-approved decision: only admin (owner) may approve/reject/suspend/reactivate merchant entitlement.
        if (in_array($ability, ['merchants.decide', 'merchants.set_activation'], true)) {
            return $actor->active && $actor->account_type === 'owner';
        }

        return Permissions::allows($actor, $ability);
    }

    public function manageCustomer(User $actor, User $target, string $ability): bool
    {
        return $target->account_type === 'customer' && Permissions::allows($actor, $ability);
    }
}
