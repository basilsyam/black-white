<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FinancialTransactionRecorded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $orderId,
        public readonly string $eventType,
        public readonly ?int $actorId = null,
        public readonly array $context = [],
    ) {}
}
