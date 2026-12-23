<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MerchantApplication extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'suspended'];

    protected $fillable = [
        'reference',
        'user_id',
        'business_name',
        'responsible_name',
        'business_phone',
        'business_email',
        'country',
        'city',
        'business_address',
        'status',
        'rejection_reason',
        'suspension_reason',
        'decision_by',
        'decision_at',
        'version',
    ];

    protected $hidden = [
        'active_pending_slot',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $app): void {
            if (! $app->reference) {
                do {
                    $ref = 'BW-M-'.strtoupper(Str::random(6));
                } while (self::where('reference', $ref)->exists());
                $app->reference = $ref;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'decision_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_by');
    }

    public function profileChanges(): HasMany
    {
        return $this->hasMany(MerchantProfileChange::class, 'application_id');
    }
}
