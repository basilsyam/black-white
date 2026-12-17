<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderIdempotency extends Model
{
    protected $table = 'order_idempotency';

    protected $fillable = [
        'scope_hash',
        'idempotency_key',
        'payload_hash',
        'state',
        'order_id',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
