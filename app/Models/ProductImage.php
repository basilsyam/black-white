<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductImage extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    protected $fillable = [
        'product_id',
        'variant_id',
        'media_asset_id',
        'path',
        'width',
        'height',
        'alt_ar',
        'alt_en',
        'alt_he',
        'is_primary',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'is_primary' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class);
    }

    public function url(string $size = 'detail'): ?string
    {
        return $this->mediaAsset?->url($size);
    }

    public function srcset(): string
    {
        return $this->mediaAsset?->srcset() ?? '';
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
