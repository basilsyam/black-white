<?php

namespace App\Contracts\WhatsApp;

final readonly class WhatsAppSendResult
{
    public const STATUS_AWAITING_CONFIG = 'awaiting_provider_configuration';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_RETRYABLE_FAILURE = 'retryable_failure';

    public const STATUS_PERMANENT_FAILURE = 'permanent_failure';

    public const STATUS_UNKNOWN_OUTCOME = 'unknown_outcome';

    public function __construct(
        public string $status,
        public ?string $providerMessageId = null,
        public ?string $sanitizedError = null,
    ) {}
}
