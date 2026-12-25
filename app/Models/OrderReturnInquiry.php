<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturnInquiry extends Model
{
    protected $fillable = [
        'order_id',
        'idempotency_key',
        'payload_hash',
        'request_type',
        'reason_category',
        'status',
        'description',
        'unopened_confirmed',
        'shipping_bearer',
        'gift_return_required',
        'gift_requires_manual_review',
        'gift_handling_note',
        'agreed_refund_amount_agorot',
        'refund_review_id',
        'reported_at',
        'recorded_by',
        'recorded_at',
        'decision_reason',
        'decided_by',
        'decided_at',
        'received_at',
        'received_by',
        'inspected_at',
        'inspected_by',
        'inspection_notes',
        'inspection_idempotency_key',
        'inspection_payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'unopened_confirmed' => 'boolean',
            'gift_return_required' => 'boolean',
            'gift_requires_manual_review' => 'boolean',
            'agreed_refund_amount_agorot' => 'integer',
            'reported_at' => 'datetime',
            'recorded_at' => 'datetime',
            'decided_at' => 'datetime',
            'received_at' => 'datetime',
            'inspected_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderReturnInquiryItem::class, 'inquiry_id');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(OrderReturnAudit::class, 'inquiry_id')->orderBy('id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function refundReview(): BelongsTo
    {
        return $this->belongsTo(RefundReview::class, 'refund_review_id');
    }
}
