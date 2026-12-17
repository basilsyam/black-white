<?php

namespace App\Contracts\WhatsApp;

interface WhatsAppProviderInterface
{
    public function isConfigured(): bool;

    public function send(OutboundWhatsAppMessage $message): WhatsAppSendResult;
}
