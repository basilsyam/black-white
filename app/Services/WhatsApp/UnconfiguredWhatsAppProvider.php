<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsApp\OutboundWhatsAppMessage;
use App\Contracts\WhatsApp\WhatsAppProviderInterface;
use App\Contracts\WhatsApp\WhatsAppSendResult;

class UnconfiguredWhatsAppProvider implements WhatsAppProviderInterface
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function send(OutboundWhatsAppMessage $message): WhatsAppSendResult
    {
        return new WhatsAppSendResult(
            status: WhatsAppSendResult::STATUS_AWAITING_CONFIG,
            providerMessageId: null,
            sanitizedError: 'WhatsApp provider is disabled or unconfigured.',
        );
    }
}
