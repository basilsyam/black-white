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
        return $target->account_type === 'merchant' && Permissions::allows($actor, $ability);
    }

    public function manageCustomer(User $actor, User $target, string $ability): bool
    {
        return $target->account_type === 'customer' && Permissions::allows($actor, $ability);
    }
}
