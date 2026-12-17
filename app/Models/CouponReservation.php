<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponReservation extends Model
{
    public const STATES = ['reserved', 'consumed', 'released'];

    protected $fillable = [
        'coupon_id',
        'order_reference',
        'phone_normalized',
        'account_id',
        'state',
        'snapshot',
        'reserved_at',
        'consumed_at',
        'released_at',
        'release_reason',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'reserved_at' => 'datetime',
            'consumed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_id');
    }
}
