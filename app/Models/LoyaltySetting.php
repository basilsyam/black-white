<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltySetting extends Model
{
    protected $fillable = [
        'enabled',
        'activated_at',
        'show_retail',
        'show_wholesale',
        'points_per_ils',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'activated_at' => 'datetime',
            'show_retail' => 'boolean',
            'show_wholesale' => 'boolean',
            'points_per_ils' => 'integer',
        ];
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return static::query()->first() ?? new static([
            'enabled' => false,
            'activated_at' => null,
            'show_retail' => true,
            'show_wholesale' => false,
            'points_per_ils' => 1,
        ]);
    }

    public function isVisibleForAudience(string $audience): bool
    {
        if (! $this->enabled) {
            return false;
        }

        return $audience === 'wholesale' ? (bool) $this->show_wholesale : (bool) $this->show_retail;
    }
}
