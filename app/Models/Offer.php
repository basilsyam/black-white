<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Offer extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    public const COLLECTION_TYPES = ['offer', 'daily_offer', 'promotional'];

    public const SCOPE_TYPES = ['all', 'product_types', 'categories', 'brands', 'products', 'variants'];

    public const METHODS = ['percentage', 'fixed_price'];

    protected $fillable = [
        'name_ar',
        'name_en',
        'name_he',
        'collection_type',
        'scope_type',
        'scope_product_types',
        'retail_enabled',
        'retail_method',
        'retail_value',
        'retail_with_direct_discount',
        'retail_active',
        'retail_starts_at',
        'retail_ends_at',
        'wholesale_enabled',
        'wholesale_method',
        'wholesale_value',
        'wholesale_with_direct_discount',
        'wholesale_active',
        'wholesale_starts_at',
        'wholesale_ends_at',
        'status',
        'created_by',
        'version',
        'placement',
        'creation_key',
        'creation_hash',
    ];

    protected function casts(): array
    {
        return [
            'scope_product_types' => 'array',
            'retail_enabled' => 'boolean',
            'retail_value' => 'integer',
            'retail_with_direct_discount' => 'boolean',
            'retail_active' => 'boolean',
            'retail_starts_at' => 'datetime',
            'retail_ends_at' => 'datetime',
            'wholesale_enabled' => 'boolean',
            'wholesale_value' => 'integer',
            'wholesale_with_direct_discount' => 'boolean',
            'wholesale_active' => 'boolean',
            'wholesale_starts_at' => 'datetime',
            'wholesale_ends_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'offer_category');
    }

    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'offer_brand');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'offer_product');
    }

    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(ProductVariant::class, 'offer_variant', 'offer_id', 'variant_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(OfferVariantAllocation::class);
    }

    public function isEligibleForAudience(string $audience, ?CarbonInterface $at = null): bool
    {
        if ($this->trashed() || $this->status !== 'active') {
            return false;
        }

        $at ??= now();
        $enabled = $this->{"{$audience}_enabled"};
        $active = $this->{"{$audience}_active"};
        $startsAt = $this->{"{$audience}_starts_at"};
        $endsAt = $this->{"{$audience}_ends_at"};

        if (! $enabled || ! $active) {
            return false;
        }

        if ($startsAt !== null && $startsAt->gt($at)) {
            return false;
        }

        if ($endsAt !== null && $endsAt->lte($at)) {
            return false;
        }

        return true;
    }

    public function displayStatus(): string
    {
        if ($this->status !== 'active') {
            return $this->status;
        }

        $hasEligibleAudience = false;
        foreach (['retail', 'wholesale'] as $audience) {
            if ($this->isEligibleForAudience($audience)) {
                $hasEligibleAudience = true;
                break;
            }
        }

        if ($hasEligibleAudience) {
            $activeCount = $this->getAttribute('active_allocations_count');
            $replacedCount = $this->getAttribute('replaced_allocations_count');

            if ($activeCount === null || $replacedCount === null) {
                if ($this->relationLoaded('allocations')) {
                    $activeCount = $this->allocations->where('is_active', true)->count();
                    $replacedCount = $this->allocations->where('is_active', false)->whereNotNull('replaced_by_offer_id')->count();
                } else {
                    $activeCount = $this->allocations()->where('is_active', true)->count();
                    $replacedCount = $this->allocations()->where('is_active', false)->whereNotNull('replaced_by_offer_id')->count();
                }
            }

            if ((int) $replacedCount > 0 && (int) $activeCount === 0) {
                return 'fully_replaced';
            }
            if ((int) $replacedCount > 0 && (int) $activeCount > 0) {
                return 'partially_replaced';
            }

            return 'active';
        }

        foreach (['retail', 'wholesale'] as $audience) {
            if ($this->{"{$audience}_enabled"} && $this->{"{$audience}_active"} && $this->{"{$audience}_starts_at"}?->gt(now())) {
                return 'scheduled';
            }
        }

        return 'expired';
    }

    public function scopeEligibleNow(Builder $query): void
    {
        $query->where('status', 'active')->where(function (Builder $any) {
            foreach (['retail', 'wholesale'] as $audience) {
                $any->orWhere(fn (Builder $q) => $q->where($audience.'_enabled', true)->where($audience.'_active', true)
                    ->where(fn (Builder $s) => $s->whereNull($audience.'_starts_at')->orWhere($audience.'_starts_at', '<=', now()))
                    ->where(fn (Builder $e) => $e->whereNull($audience.'_ends_at')->orWhere($audience.'_ends_at', '>', now())));
            }
        });
    }

    public function scopeDiscoveryState(Builder $query, string $state): void
    {
        if (in_array($state, ['draft', 'stopped'], true)) {
            $query->where('status', $state);

            return;
        }
        if ($state === 'active') {
            $query->eligibleNow();

            return;
        }
        $query->where('status', 'active')->whereNot(fn (Builder $q) => $q->eligibleNow());
        $future = function (Builder $q) {
            foreach (['retail', 'wholesale'] as $audience) {
                $q->orWhere(fn (Builder $s) => $s->where($audience.'_enabled', true)->where($audience.'_active', true)->where($audience.'_starts_at', '>', now()));
            }
        };
        if ($state === 'scheduled') {
            $query->where($future);
        } else {
            $query->whereNot($future);
        }
    }
}
