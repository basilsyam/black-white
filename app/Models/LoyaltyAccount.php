<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoyaltyAccount extends Model
{
    protected $fillable = [
        'user_id',
        'audience',
        'balance_points',
        'total_earned_points',
        'total_used_points',
        'total_reversed_points',
        'pending_settlement_points',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'balance_points' => 'integer',
            'total_earned_points' => 'integer',
            'total_used_points' => 'integer',
            'total_reversed_points' => 'integer',
            'pending_settlement_points' => 'integer',
            'version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(LoyaltyPointMovement::class)->latest('id');
    }
}
