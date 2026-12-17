<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderStatus extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    public const SEMANTICS = ['pending', 'follow_up', 'no_agreement', 'confirmed', 'delivered', 'canceled'];

    protected $fillable = [
        'code',
        'is_core',
        'fulfillment_semantics',
        'name_ar',
        'name_en',
        'name_he',
        'sort_order',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'is_core' => 'boolean',
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }
}
