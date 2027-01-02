<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionalOfferMerchant extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'promotional_offer_id',
        'user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'promotional_offer_id' => 'integer',
            'user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function promotionalOffer(): BelongsTo
    {
        return $this->belongsTo(PromotionalOffer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
