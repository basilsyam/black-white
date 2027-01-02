<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'line_type',
        'product_id',
        'variant_id',
        'sku',
        'product_type',
        'product_name',
        'variant_name',
        'quantity',
        'confirmed_quantity',
        'original_unit_price_agorot',
        'promotional_unit_price_agorot',
        'final_unit_price_agorot',
        'is_manual_price',
        'previous_unit_price_agorot',
        'manual_price_reason',
        'manual_price_by',
        'manual_price_at',
        'line_subtotal_agorot',
        'offer_id',
        'offer_snapshot',
        'promotional_offer_id',
        'promotional_offer_discount_agorot',
        'promotional_offer_snapshot',
        'gift_exception_type',
        'gift_exception_reason',
        'gift_exception_by',
        'coupon_id',
        'coupon_snapshot',
        'coupon_discount_agorot',
        'final_line_total_agorot',
        'currency',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'confirmed_quantity' => 'integer',
            'original_unit_price_agorot' => 'integer',
            'promotional_unit_price_agorot' => 'integer',
            'final_unit_price_agorot' => 'integer',
            'is_manual_price' => 'boolean',
            'previous_unit_price_agorot' => 'integer',
            'manual_price_at' => 'datetime',
            'line_subtotal_agorot' => 'integer',
            'offer_snapshot' => 'array',
            'promotional_offer_discount_agorot' => 'integer',
            'promotional_offer_snapshot' => 'array',
            'coupon_snapshot' => 'array',
            'coupon_discount_agorot' => 'integer',
            'final_line_total_agorot' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class)->withTrashed();
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class)->withTrashed();
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function promotionalOffer(): BelongsTo
    {
        return $this->belongsTo(PromotionalOffer::class);
    }

    public function isGift(): bool
    {
        return $this->line_type === 'gift';
    }
}
