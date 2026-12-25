<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OutboundMessage;
use App\Services\TelegramOrderNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendTelegramOrderNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public int $orderId,
        public ?int $outboundMessageId = null,
    ) {}

    public function handle(TelegramOrderNotificationService $telegram): void
    {
        $order = Order::find($this->orderId);
        if ($order === null) {
            return;
        }

        $message = $this->outboundMessageId !== null
            ? OutboundMessage::find($this->outboundMessageId)
            : null;

        $telegram->deliver($order, $message, $this->attempts(), $this->tries);
    }
}
