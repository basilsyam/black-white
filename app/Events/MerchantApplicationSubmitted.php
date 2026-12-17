<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final class MerchantApplicationSubmitted implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly int $merchantId) {}
}
