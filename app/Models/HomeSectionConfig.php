<?php

namespace App\Models;

use App\Support\PublicCatalogCache;
use Illuminate\Database\Eloquent\Model;

class HomeSectionConfig extends Model
{
    protected static function booted(): void
    {
        static::saved(static fn () => PublicCatalogCache::forgetHomeSections());
        static::deleted(static fn () => PublicCatalogCache::forgetHomeSections());
    }

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'is_enabled',
        'version',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'version' => 'integer',
        ];
    }
}
