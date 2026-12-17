<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Banner extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    public const DESTINATION_TYPES = ['none', 'product', 'category', 'brand', 'collection', 'url'];

    protected $fillable = [
        'desktop_media_id',
        'mobile_media_id',
        'title_ar',
        'title_en',
        'title_he',
        'description_ar',
        'description_en',
        'description_he',
        'button_text_ar',
        'button_text_en',
        'button_text_he',
        'destination_type',
        'destination_value',
        'sort_order',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function desktopMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'desktop_media_id');
    }

    public function mobileMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'mobile_media_id');
    }

    public function scopeCurrentlyActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            });
    }

    public function destinationUrl(): ?string
    {
        return match ($this->destination_type) {
            'product' => $this->destination_value ? route('catalog.product', $this->destination_value) : null,
            'category' => $this->destination_value ? route('catalog.index', ['category_id' => $this->destination_value]) : null,
            'brand' => $this->destination_value ? route('catalog.brand', $this->destination_value) : null,
            'collection' => match ($this->destination_value) {
                'perfumes' => route('catalog.perfumes'),
                'bakhoor' => route('catalog.bakhoor'),
                'gift_boxes' => route('catalog.gift_boxes'),
                'new_arrivals' => route('catalog.new_arrivals'),
                'coming_soon' => route('catalog.coming_soon'),
                'best_sellers' => route('catalog.best_sellers'),
                'offers' => route('catalog.offers'),
                'daily_offers' => route('catalog.daily_offers'),
                default => route('catalog.index'),
            },
            'url' => $this->safeExternalOrInternalUrl($this->destination_value),
            default => null,
        };
    }

    private function safeExternalOrInternalUrl(?string $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $trimmed : null;
    }
}
