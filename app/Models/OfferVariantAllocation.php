<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferVariantAllocation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'variant_id',
        'audience',
        'offer_id',
        'is_active',
        'replaced_by_offer_id',
        'replaced_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'replaced_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(Offer::class, 'replaced_by_offer_id');
    }
}
