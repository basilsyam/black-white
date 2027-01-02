<?php

namespace App\Models;

use App\Support\PublicCatalogCache;
use Illuminate\Database\Eloquent\Model;

class StorefrontLink extends Model
{
    protected static function booted(): void
    {
        static::saved(static fn () => PublicCatalogCache::forgetStorefrontLinks());
        static::deleted(static fn () => PublicCatalogCache::forgetStorefrontLinks());
    }

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];
}
