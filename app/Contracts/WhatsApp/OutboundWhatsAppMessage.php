<?php

namespace App\Contracts\WhatsApp;

final readonly class OutboundWhatsAppMessage
{
    /**
     * @param  array<string, mixed>  $templateParameters
     */
    public function __construct(
        public string $messageUuid,
        public string $recipientPhone,
        public string $language,
        public string $purpose,
        public string $templateKey,
        public string $templateRevision,
        public string $renderedBody,
        public array $templateParameters,
        public string $idempotencyKey,
    ) {}
}
