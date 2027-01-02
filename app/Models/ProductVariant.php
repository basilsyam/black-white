<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    protected $fillable = [
        'product_id',
        'sku',
        'barcode',
        'label_ar',
        'label_en',
        'label_he',
        'retail_price_agorot',
        'wholesale_price_agorot',
        'retail_discount_bps',
        'wholesale_discount_bps',
        'stock_quantity',
        'is_active',
        'sort_order',
        'stock_display_mode',
        'stock_display_quantity',
        'version',
    ];

    protected $hidden = [
        'wholesale_price_agorot',
    ];

    protected function casts(): array
    {
        return [
            'retail_price_agorot' => 'integer',
            'wholesale_price_agorot' => 'integer',
            'retail_discount_bps' => 'integer',
            'wholesale_discount_bps' => 'integer',
            'stock_quantity' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'stock_display_quantity' => 'integer',
            'version' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'variant_id')->latest('id');
    }

    public function offerAllocations(): HasMany
    {
        return $this->hasMany(OfferVariantAllocation::class, 'variant_id');
    }

    public function hasWholesalePrice(): bool
    {
        return $this->wholesale_price_agorot !== null && $this->wholesale_price_agorot > 0;
    }

    public function hasRetailPrice(): bool
    {
        return $this->retail_price_agorot !== null && $this->retail_price_agorot > 0;
    }

    public function priceForAudience(string $audience): ?int
    {
        return $audience === 'wholesale'
            ? $this->wholesale_price_agorot
            : $this->retail_price_agorot;
    }

    public function isPurchasable(?Product $product = null, string $audience = 'retail'): bool
    {
        $product ??= $this->product;

        return ! $this->trashed()
            && $this->is_active
            && $this->stock_quantity > 0
            && ($audience === 'wholesale' ? $this->hasWholesalePrice() : $this->hasRetailPrice())
            && $product !== null
            && ($product->audience === null || $product->audience === 'both' || $product->audience === $audience)
            && $product->isPublishedNow()
            && ! $product->is_coming_soon;
    }

    /**
     * @return array{mode: string, quantity: int|null, label_key: string|null}
     */
    public function stockDisplay(?Product $product = null): array
    {
        $product ??= $this->product;
        $mode = $this->stock_display_mode ?? $product?->stock_display_mode ?? 'available_label';

        if ($this->stock_quantity <= 0) {
            return ['mode' => $mode, 'quantity' => 0, 'label_key' => 'catalog.sold_out'];
        }

        if ($mode === 'actual') {
            return ['mode' => 'actual', 'quantity' => $this->stock_quantity, 'label_key' => null];
        }

        if ($mode === 'custom') {
            $configured = $this->stock_display_mode !== null
                ? ($this->stock_display_quantity ?? 0)
                : ($product?->stock_display_quantity ?? 0);

            return [
                'mode' => 'custom',
                'quantity' => min(max(0, $configured), $this->stock_quantity),
                'label_key' => null,
            ];
        }

        if ($mode === 'limited') {
            return ['mode' => 'limited', 'quantity' => null, 'label_key' => 'catalog.limited_quantity'];
        }

        if ($mode === 'hidden') {
            return ['mode' => 'hidden', 'quantity' => null, 'label_key' => null];
        }

        return ['mode' => 'available_label', 'quantity' => null, 'label_key' => 'catalog.available'];
    }
}
