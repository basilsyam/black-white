<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionalOfferReservationAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'promotional_offer_id',
        'reservation_id',
        'actor_id',
        'action',
        'changes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function promotionalOffer(): BelongsTo
    {
        return $this->belongsTo(PromotionalOffer::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(PromotionalOfferReservation::class, 'reservation_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
