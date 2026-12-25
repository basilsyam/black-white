<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionalOfferBundleItem extends Model
{
    public const UPDATED_AT = null;

    public const ITEM_TYPES = ['product', 'variant'];

    protected $fillable = [
        'promotional_offer_id',
        'item_type',
        'product_id',
        'variant_id',
        'quantity',
        'sort_order',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function promotionalOffer(): BelongsTo
    {
        return $this->belongsTo(PromotionalOffer::class);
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
        if ($this->item_type === 'variant') {
            $productName = $this->variant?->product?->localized('name') ?? '';
            $variantLabel = $this->variant?->localized('label') ?? "#{$this->variant_id}";
            $sku = $this->variant?->sku ? " ({$this->variant->sku})" : '';

            return trim("{$productName} — {$variantLabel}{$sku}");
        }

        return $this->product?->localized('name') ?? "#{$this->product_id}";
    }
}
