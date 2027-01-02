<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use App\Support\PublicCatalogCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Brand extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saved(static fn () => PublicCatalogCache::forgetBrands());
        static::deleted(static fn () => PublicCatalogCache::forgetBrands());
        static::restored(static fn () => PublicCatalogCache::forgetBrands());
    }

    protected $fillable = [
        'internal_code',
        'name_ar',
        'name_en',
        'name_he',
        'slug_ar',
        'slug_en',
        'slug_he',
        'description_ar',
        'description_en',
        'description_he',
        'seo_title_ar',
        'seo_title_en',
        'seo_title_he',
        'seo_description_ar',
        'seo_description_en',
        'seo_description_he',
        'sort_order',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }
}
