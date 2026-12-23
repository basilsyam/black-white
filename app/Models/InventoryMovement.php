<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'variant_id',
        'order_id',
        'order_item_id',
        'previous_quantity',
        'quantity_change',
        'resulting_quantity',
        'movement_type',
        'reason',
        'idempotency_key',
        'user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_quantity' => 'integer',
            'quantity_change' => 'integer',
            'resulting_quantity' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
