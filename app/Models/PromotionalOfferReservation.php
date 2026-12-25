<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromotionalOfferReservation extends Model
{
    public const STATES = ['reserved', 'consumed', 'released'];

    protected $fillable = [
        'promotional_offer_id',
        'order_id',
        'order_reference',
        'audience',
        'account_id',
        'phone_normalized',
        'uses_count',
        'discount_agorot',
        'gift_quantity',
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
            'uses_count' => 'integer',
            'discount_agorot' => 'integer',
            'gift_quantity' => 'integer',
            'snapshot' => 'array',
            'reserved_at' => 'datetime',
            'consumed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function promotionalOffer(): BelongsTo
    {
        return $this->belongsTo(PromotionalOffer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_id');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(PromotionalOfferReservationAudit::class, 'reservation_id');
    }
}
