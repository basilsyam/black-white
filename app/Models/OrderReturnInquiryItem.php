<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReturnInquiryItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'inquiry_id',
        'order_item_id',
        'quantity',
        'received_quantity',
        'resalable_quantity',
        'damaged_quantity',
        'inspection_disposition',
        'inspection_notes',
        'replacement_variant_id',
        'replacement_quantity',
        'replacement_status',
        'replacement_notes',
        'replacement_fulfilled_at',
        'replacement_fulfilled_by',
        'replacement_idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'received_quantity' => 'integer',
            'resalable_quantity' => 'integer',
            'damaged_quantity' => 'integer',
            'replacement_quantity' => 'integer',
            'replacement_fulfilled_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function replacementVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'replacement_variant_id')->withTrashed();
    }

    public function replacementFulfiller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replacement_fulfilled_by');
    }
}
