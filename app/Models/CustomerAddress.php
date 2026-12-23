<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = [
        'label',
        'recipient_name',
        'phone',
        'delivery_region_id',
        'governorate',
        'street',
        'building_identifier',
        'additional_address',
        'delivery_instructions',
        'is_default',
    ];

    protected $hidden = [
        'default_slot',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
