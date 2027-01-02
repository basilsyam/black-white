<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderInvoiceVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'version_number',
        'actor_id',
        'is_post_fulfillment',
        'reason',
        'internal_note',
        'status_before',
        'status_after',
        'previous_total_agorot',
        'new_total_agorot',
        'financial_diff_agorot',
        'before_snapshot',
        'after_snapshot',
        'inventory_changes',
        'offer_gift_changes',
        'idempotency_key',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'is_post_fulfillment' => 'boolean',
            'previous_total_agorot' => 'integer',
            'new_total_agorot' => 'integer',
            'financial_diff_agorot' => 'integer',
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
            'inventory_changes' => 'array',
            'offer_gift_changes' => 'array',
            'created_at' => 'datetime',
        ];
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
