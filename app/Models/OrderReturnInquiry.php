<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturnInquiry extends Model
{
    protected $fillable = ['order_id', 'idempotency_key', 'payload_hash', 'request_type', 'status', 'description', 'reported_at', 'recorded_by', 'recorded_at', 'decision_reason', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['reported_at' => 'datetime', 'recorded_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderReturnInquiryItem::class, 'inquiry_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
