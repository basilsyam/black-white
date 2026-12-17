<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialAudit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'payment_id',
        'refund_review_id',
        'refund_id',
        'actor_id',
        'action',
        'previous_values',
        'new_values',
        'reason',
        'order_revision',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_values' => 'array',
            'new_values' => 'array',
            'order_revision' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
