<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminNotification extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'recipient_id',
        'notification_type',
        'event_key',
        'translation_key',
        'translation_params',
        'entity_type',
        'entity_id',
        'required_permission',
        'priority',
        'read_at',
        'dismissed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'translation_params' => 'array',
            'entity_id' => 'integer',
            'read_at' => 'datetime',
            'dismissed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function targetUrl(): ?string
    {
        if ($this->entity_id === null) {
            return null;
        }

        return match ($this->entity_type) {
            'order' => route('admin.orders.show', $this->entity_id),
            'merchant' => route('admin.merchants.show', $this->entity_id),
            'outbound_message' => route('admin.outbound-messages.show', $this->entity_id),
            default => null,
        };
    }

    public function localizedMessage(): string
    {
        return __($this->translation_key, $this->translation_params ?? []);
    }
}
