<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantProfileChange extends Model
{
    protected $fillable = [
        'user_id',
        'application_id',
        'business_name',
        'responsible_name',
        'business_phone',
        'business_email',
        'country',
        'city',
        'business_address',
        'status',
        'review_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $hidden = [
        'pending_slot',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(MerchantApplication::class, 'application_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
