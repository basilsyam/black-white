<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    public const TYPES = ['perfume', 'bakhoor', 'gift_box'];

    public const PERFUME_GENDERS = ['men', 'women', 'unisex'];

    public const PUBLICATION_STATUSES = ['draft', 'published', 'scheduled'];

    public const STOCK_DISPLAY_MODES = ['actual', 'custom', 'available_label', 'limited', 'hidden'];

    public const SPECIFICATION_FIELDS = [
        'perfume' => [
            'volume',
            'concentration',
            'top_notes',
            'middle_notes',
            'base_notes',
            'longevity',
            'projection',
            'target_audience',
        ],
        'bakhoor' => [
            'weight',
            'scent',
            'composition',
            'country_of_origin',
        ],
        'gift_box' => [
            'box_size',
            'included_products_description',
            'included_items_count',
        ],
    ];

    protected $fillable = [
        'internal_code',
        'product_type',
        'perfume_gender',
        'brand_id',
        'name_ar',
        'name_en',
        'name_he',
        'slug_ar',
        'slug_en',
        'slug_he',
        'description_ar',
        'description_en',
        'description_he',
        'additional_info_ar',
        'additional_info_en',
        'additional_info_he',
        'seo_title_ar',
        'seo_title_en',
        'seo_title_he',
        'seo_description_ar',
        'seo_description_en',
        'seo_description_he',
        'specifications',
        'publication_status',
        'published_at',
        'sort_order',
        'is_coming_soon',
        'hide_when_sold_out',
        'allow_sold_out_page',
        'is_new_arrival',
        'new_arrival_until',
        'is_best_seller',
        'is_original',
        'is_featured_home',
        'stock_display_mode',
        'stock_display_quantity',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'specifications' => 'array',
            'published_at' => 'datetime',
            'sort_order' => 'integer',
            'is_coming_soon' => 'boolean',
            'hide_when_sold_out' => 'boolean',
            'allow_sold_out_page' => 'boolean',
            'is_new_arrival' => 'boolean',
            'new_arrival_until' => 'datetime',
            'is_best_seller' => 'boolean',
            'is_original' => 'boolean',
            'is_featured_home' => 'boolean',
            'stock_display_quantity' => 'integer',
            'version' => 'integer',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withTrashed();
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activeVariants(): HasMany
    {
        return $this->variants()->where('is_active', true);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('publication_status', 'published')
                ->orWhere(function (Builder $scheduled) {
                    $scheduled->where('publication_status', 'scheduled')
                        ->whereNotNull('published_at')
                        ->where('published_at', '<=', now());
                });
        });
    }

    public function scopeNewArrivalActive(Builder $query): Builder
    {
        return $query->where('is_new_arrival', true)
            ->where(function (Builder $q) {
                $q->whereNull('new_arrival_until')
                    ->orWhere('new_arrival_until', '>', now());
            });
    }

    public function scopeHasAvailableStock(Builder $query): Builder
    {
        return $query->whereHas('variants', fn (Builder $v) => $v->where('is_active', true)->where('stock_quantity', '>', 0));
    }

    public function isPublishedNow(): bool
    {
        if ($this->trashed()) {
            return false;
        }

        if ($this->publication_status === 'published') {
            return true;
        }

        return $this->publication_status === 'scheduled'
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    public function isNewArrivalActive(): bool
    {
        return $this->is_new_arrival
            && ($this->new_arrival_until === null || $this->new_arrival_until->gt(now()));
    }

    public function availabilityState(): string
    {
        if ($this->is_coming_soon) {
            return 'coming_soon';
        }

        if ($this->relationLoaded('activeVariants')) {
            $variants = $this->activeVariants;
        } elseif ($this->relationLoaded('variants')) {
            $variants = $this->variants;
        } else {
            $variants = $this->activeVariants()->get();
        }

        $hasStock = $variants->contains(fn (ProductVariant $v) => $v->is_active && $v->stock_quantity > 0);

        return $hasStock ? 'available' : 'sold_out';
    }

    /**
     * @return array<string, string|int>
     */
    public function visibleSpecifications(): array
    {
        $allowed = self::SPECIFICATION_FIELDS[$this->product_type] ?? [];
        $specs = $this->specifications ?? [];
        $visible = [];

        foreach ($allowed as $key) {
            $value = $specs[$key] ?? null;
            if ($value !== null && trim((string) $value) !== '') {
                $visible[$key] = $value;
            }
        }

        return $visible;
    }
}
