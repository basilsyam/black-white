<?php

namespace App\Support;

use App\Models\User;

final class PricingAudience
{
    public function resolve(?User $user): string
    {
        return $user?->active
            && in_array($user->account_type, ['merchant', 'customer'], true)
            && $user->merchant_status === 'approved'
            ? 'wholesale'
            : 'retail';
    }
}
