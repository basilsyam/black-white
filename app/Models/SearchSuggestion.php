<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SearchSuggestion extends Model
{
    use HasLocalizedAttributes;

    public const TARGET_TYPES = ['keyword', 'product', 'brand', 'category'];

    protected $fillable = [
        'term_ar',
        'term_en',
        'term_he',
        'target_type',
        'target_id',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
