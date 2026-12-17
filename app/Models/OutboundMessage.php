<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboundMessage extends Model
{
    public const STATUSES = [
        'awaiting_provider_configuration',
        'pending',
        'processing',
        'submitted',
        'delivered',
        'retryable_failure',
        'permanent_failure',
        'unknown_outcome',
        'skipped',
    ];

    protected $fillable = [
        'message_uuid',
        'order_id',
        'purpose',
        'channel',
        'recipient_phone',
        'language',
        'template_key',
        'template_revision',
        'rendered_body',
        'payload_snapshot',
        'status',
        'attempt_count',
        'last_attempt_at',
        'next_retry_at',
        'provider_message_id',
        'last_error',
        'requires_review',
        'approved_for_historical_send',
    ];

    protected function casts(): array
    {
        return [
            'payload_snapshot' => 'array',
            'attempt_count' => 'integer',
            'last_attempt_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'requires_review' => 'boolean',
            'approved_for_historical_send' => 'boolean',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
