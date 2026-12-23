<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class WholesaleSetting extends Model
{
    protected $fillable = [
        'is_enabled',
        'min_order_agorot',
        'currency',
        'version',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'min_order_agorot' => 'integer',
            'version' => 'integer',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        if (! Schema::hasTable('wholesale_settings')) {
            return new self([
                'is_enabled' => false,
                'min_order_agorot' => 0,
                'currency' => 'ILS',
                'version' => 1,
            ]);
        }

        return self::query()->orderBy('id')->first() ?? self::create([
            'is_enabled' => false,
            'min_order_agorot' => 0,
            'currency' => 'ILS',
            'version' => 1,
        ]);
    }

    public function effectiveMinimumAgorot(): int
    {
        return ($this->is_enabled && $this->min_order_agorot > 0)
            ? (int) $this->min_order_agorot
            : 0;
    }
}
