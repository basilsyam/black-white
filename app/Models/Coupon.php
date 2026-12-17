<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    use HasLocalizedAttributes;

    public const TYPES = ['merchandise', 'delivery'];

    public const AUDIENCES = ['retail', 'wholesale', 'both'];

    public const STATUSES = ['active', 'inactive', 'archived'];

    public const MERCHANDISE_METHODS = ['percentage', 'fixed_order', 'fixed_unit'];

    public const DELIVERY_METHODS = ['percentage', 'fixed', 'free'];

    public const MERCHANDISE_SCOPES = ['all', 'products', 'categories', 'product_types'];

    public const DELIVERY_SCOPES = ['all', 'regions'];

    protected $fillable = [
        'code',
        'name',
        'description_ar',
        'description_en',
        'description_he',
        'type',
        'audience',
        'retail_method',
        'retail_value',
        'wholesale_method',
        'wholesale_value',
        'scope_type',
        'scope_product_types',
        'scope_regions',
        'starts_at',
        'ends_at',
        'max_uses',
        'per_phone_limit',
        'minimum_merchandise_agorot',
        'status',
        'created_by',
        'version',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'retail_value' => 'integer',
            'wholesale_value' => 'integer',
            'scope_product_types' => 'array',
            'scope_regions' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'per_phone_limit' => 'integer',
            'minimum_merchandise_agorot' => 'integer',
            'version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'coupon_product');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'coupon_category');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(CouponReservation::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(CouponAudit::class);
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[\s\-]+/u', '', trim($code)) ?? '');
    }

    protected function setCodeAttribute(string $code): void
    {
        $this->attributes['code'] = self::normalizeCode($code);
    }

    public function methodForAudience(string $audience): ?string
    {
        return $this->{"{$audience}_method"};
    }

    public function valueForAudience(string $audience): ?int
    {
        return $this->{"{$audience}_value"};
    }

    public function isAvailableAt(string $audience, ?CarbonInterface $at = null): bool
    {
        $at ??= now();

        if ($this->status !== 'active' || $this->archived_at !== null) {
            return false;
        }

        if ($this->audience !== 'both' && $this->audience !== $audience) {
            return false;
        }

        if ($this->starts_at !== null && $this->starts_at->gt($at)) {
            return false;
        }

        return $this->ends_at === null || $this->ends_at->gte($at);
    }

    public function matchesMerchandiseLine(Product $product): bool
    {
        if ($this->scope_type === 'all') {
            return true;
        }

        if ($this->scope_type === 'product_types') {
            return in_array($product->product_type, $this->scope_product_types ?? [], true);
        }

        if ($this->scope_type === 'products') {
            $ids = $this->relationLoaded('products')
                ? $this->products->pluck('id')
                : $this->products()->pluck('products.id');

            return $ids->contains($product->id);
        }

        if ($this->scope_type === 'categories') {
            $ids = $this->relationLoaded('categories')
                ? $this->categories->pluck('id')
                : $this->categories()->pluck('categories.id');
            $categoryIds = $product->relationLoaded('categories')
                ? $product->categories->pluck('id')
                : $product->categories()->pluck('categories.id');

            return $ids->intersect($categoryIds)->isNotEmpty();
        }

        return false;
    }

    public function matchesDeliveryRegion(?string $region): bool
    {
        return $this->scope_type === 'all'
            || ($region !== null && in_array($region, $this->scope_regions ?? [], true));
    }
}
