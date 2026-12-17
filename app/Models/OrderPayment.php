<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderPayment extends Model
{
    public const METHODS = ['cash', 'transfer'];

    protected $fillable = [
        'payment_reference',
        'order_id',
        'amount_agorot',
        'currency',
        'method',
        'transfer_account_id',
        'transfer_account_snapshot',
        'paid_at',
        'recorded_by',
        'external_reference',
        'notes',
        'excess_acknowledged',
        'status',
        'voided_by',
        'voided_at',
        'void_reason',
        'idempotency_key',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'amount_agorot' => 'integer',
            'transfer_account_snapshot' => 'array',
            'paid_at' => 'datetime',
            'excess_acknowledged' => 'boolean',
            'voided_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function transferAccount(): BelongsTo
    {
        return $this->belongsTo(TransferAccount::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
