<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyPointMovement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'loyalty_account_id',
        'user_id',
        'order_id',
        'movement_type',
        'points_delta',
        'balance_before',
        'balance_after',
        'settlement_delta',
        'eligible_amount_agorot',
        'reason',
        'reference',
        'actor_id',
        'actor_type',
        'idempotency_key',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'points_delta' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'settlement_delta' => 'integer',
            'eligible_amount_agorot' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
