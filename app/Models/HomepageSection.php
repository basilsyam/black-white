<?php

namespace App\Models;

use App\Support\PublicCatalogCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class HomepageSection extends Model
{
    public const DEVICES = ['desktop', 'tablet', 'mobile', 'dark_desktop', 'dark_tablet', 'dark_mobile'];

    public const CORE = ['perfumes', 'bakhoor', 'gift_boxes'];

    protected $fillable = [
        'system_key', 'name_ar', 'name_en', 'name_he',
        'banner_tagline_ar', 'banner_tagline_en', 'banner_tagline_he',
        'source', 'product_type',
        'banner_mode', 'show_title', 'is_active', 'product_limit', 'product_sort',
        'filters', 'sort_order', 'starts_at', 'ends_at',
        'desktop_media_id', 'tablet_media_id', 'mobile_media_id',
        'dark_desktop_media_id', 'dark_tablet_media_id', 'dark_mobile_media_id',
    ];

    protected function casts(): array
    {
        return ['filters' => 'array', 'show_title' => 'boolean', 'is_active' => 'boolean',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'product_limit' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(static fn () => PublicCatalogCache::forgetHomeSections());
        static::deleted(static fn () => PublicCatalogCache::forgetHomeSections());
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'homepage_section_product', 'section_id', 'product_id')
            ->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function isCore(): bool
    {
        return in_array($this->system_key, self::CORE, true);
    }

    public function media(string $device): BelongsTo
    {
        abort_unless(in_array($device, self::DEVICES, true), 404);

        return $this->belongsTo(MediaAsset::class, "{$device}_media_id");
    }

    public function desktopMedia(): BelongsTo
    {
        return $this->media('desktop');
    }

    public function tabletMedia(): BelongsTo
    {
        return $this->media('tablet');
    }

    public function mobileMedia(): BelongsTo
    {
        return $this->media('mobile');
    }

    public function darkDesktopMedia(): BelongsTo
    {
        return $this->media('dark_desktop');
    }

    public function darkTabletMedia(): BelongsTo
    {
        return $this->media('dark_tablet');
    }

    public function darkMobileMedia(): BelongsTo
    {
        return $this->media('dark_mobile');
    }

    public function title(): string
    {
        $locale = in_array(app()->getLocale(), ['ar', 'en', 'he'], true) ? app()->getLocale() : 'ar';

        return (string) $this->{"name_{$locale}"};
    }

    public function tagline(): string
    {
        $locale = in_array(app()->getLocale(), ['ar', 'en', 'he'], true) ? app()->getLocale() : 'ar';

        return trim((string) ($this->{"banner_tagline_{$locale}"} ?? ''));
    }

    public function statusKey(): string
    {
        if (! $this->is_active) {
            return 'hidden';
        }
        $now = now();
        if (($this->starts_at && $this->starts_at->gt($now)) || ($this->ends_at && $this->ends_at->lt($now))) {
            return 'scheduled';
        }

        return 'visible';
    }
}
