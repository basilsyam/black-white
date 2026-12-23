<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReturnInquiryItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['inquiry_id', 'order_item_id', 'quantity'];

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
