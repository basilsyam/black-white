<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RefundReview extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'completed'];

    protected $fillable = [
        'order_id',
        'status',
        'reason',
        'requested_amount_agorot',
        'approved_amount_agorot',
        'gross_received_snapshot_agorot',
        'net_received_snapshot_agorot',
        'order_financial_version',
        'requested_by',
        'requested_at',
        'decided_by',
        'decided_at',
        'decision_notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount_agorot' => 'integer',
            'approved_amount_agorot' => 'integer',
            'gross_received_snapshot_agorot' => 'integer',
            'net_received_snapshot_agorot' => 'integer',
            'order_financial_version' => 'integer',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function refund(): HasOne
    {
        return $this->hasOne(OrderRefund::class);
    }
}
