<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassificationGroup extends Model
{
    use HasLocalizedAttributes;

    protected $fillable = [
        'code',
        'name_ar',
        'name_en',
        'name_he',
        'aliases',
        'sort_order',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(ClassificationValue::class, 'group_id')->orderBy('sort_order')->orderBy('id');
    }
}
