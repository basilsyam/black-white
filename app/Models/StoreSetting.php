<?php

namespace App\Models;

use App\Support\RequestSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreSetting extends Model
{
    protected $fillable = [
        'retail_perfume_limit',
        'search_suggestions_limit',
        'version',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'retail_perfume_limit' => 'integer',
            'search_suggestions_limit' => 'integer',
            'version' => 'integer',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        if (! RequestSchema::hasTable('store_settings')) {
            return new self([
                'retail_perfume_limit' => 2,
                'search_suggestions_limit' => 12,
                'version' => 1,
            ]);
        }

        return self::query()->orderBy('id')->first() ?? self::create([
            'retail_perfume_limit' => 2,
            'search_suggestions_limit' => 12,
            'version' => 1,
        ]);
    }

    public function effectiveRetailPerfumeLimit(): int
    {
        return max(1, (int) ($this->retail_perfume_limit ?: 2));
    }

    public function effectiveSearchSuggestionsLimit(): int
    {
        return max(1, min(30, (int) ($this->search_suggestions_limit ?: 12)));
    }
}
