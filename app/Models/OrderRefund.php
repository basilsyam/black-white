<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderRefund extends Model
{
    protected $fillable = [
        'refund_reference',
        'order_id',
        'refund_review_id',
        'classification',
        'amount_agorot',
        'currency',
        'method',
        'transfer_account_id',
        'transfer_account_snapshot',
        'external_reference',
        'reason',
        'notes',
        'refunded_at',
        'approved_by',
        'recorded_by',
        'idempotency_key',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'amount_agorot' => 'integer',
            'transfer_account_snapshot' => 'array',
            'refunded_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(RefundReview::class, 'refund_review_id');
    }

    public function transferAccount(): BelongsTo
    {
        return $this->belongsTo(TransferAccount::class)->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
