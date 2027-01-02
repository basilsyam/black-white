<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyPeriodLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'action',
        'enabled',
        'show_retail',
        'show_wholesale',
        'actor_id',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'show_retail' => 'boolean',
            'show_wholesale' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
