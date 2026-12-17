<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderWorkflowOperation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'operation_type',
        'idempotency_key',
        'payload_hash',
        'actor_id',
        'result_payload',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'result_payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
