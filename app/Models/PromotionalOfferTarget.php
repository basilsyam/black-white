<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionalOfferTarget extends Model
{
    public const UPDATED_AT = null;

    public const ROLES = ['qualifying', 'gift'];

    public const TARGET_TYPES = ['category', 'brand', 'product', 'variant'];

    protected $fillable = [
        'promotional_offer_id',
        'role',
        'target_type',
        'category_id',
        'brand_id',
        'product_id',
        'variant_id',
        'created_at',
    ];

    public function promotionalOffer(): BelongsTo
    {
        return $this->belongsTo(PromotionalOffer::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id')->withTrashed();
    }

    public function displayLabel(): string
    {
        return match ($this->target_type) {
            'category' => $this->category?->localized('name') ?? "#{$this->category_id}",
            'brand' => $this->brand?->localized('name') ?? "#{$this->brand_id}",
            'product' => $this->product?->localized('name') ?? "#{$this->product_id}",
            'variant' => trim(($this->variant?->product?->localized('name') ?? '').' — '.($this->variant?->localized('label') ?? "#{$this->variant_id}").($this->variant?->sku ? " ({$this->variant->sku})" : '')),
            default => "#{$this->id}",
        };
    }
}
