<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use App\Support\PricingAudience;
use App\Support\RequestSchema;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromotionalOffer extends Model
{
    use HasLocalizedAttributes;

    public const AUDIENCES = ['retail', 'wholesale', 'both'];

    public const TARGETING_MODES = ['audience', 'specific_merchants'];

    public const TYPES = [
        'quantity_fixed_price',
        'buy_x_get_y_gift',
        'fixed_price_bundle',
        'spend_threshold_gift',
    ];

    public const QUALIFYING_GROUPINGS = ['any_matching', 'per_variant'];

    public const STATUSES = ['draft', 'active', 'paused'];

    public const QUALIFYING_SCOPES = ['all', 'categories', 'brands', 'products', 'variants'];

    public const GIFT_SOURCES = ['same_as_qualifying', 'specific_targets'];

    public const GIFT_SCOPES = ['categories', 'brands', 'products', 'variants'];

    public const GIFT_SELECTION_MODES = ['automatic', 'customer_choice'];

    public const GIFT_PRICE_COMPARISON_BASES = ['original_price', 'after_product_discount'];

    public const GIFT_SELECTION_PRIORITIES = ['lowest_price', 'highest_price'];

    protected $fillable = [
        'name_ar',
        'name_en',
        'name_he',
        'description_ar',
        'description_en',
        'description_he',
        'audience',
        'targeting_mode',
        'offer_type',
        'qualifying_scope',
        'status',
        'placement',
        'starts_at',
        'ends_at',
        'rule_config',
        'max_total_uses',
        'max_uses_per_customer',
        'allow_with_coupons',
        'allow_with_other_offers',
        'allow_limit_exception',
        'exception_max_quantity',
        'created_by',
        'updated_by',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'rule_config' => 'array',
            'max_total_uses' => 'integer',
            'max_uses_per_customer' => 'integer',
            'allow_with_coupons' => 'boolean',
            'allow_with_other_offers' => 'boolean',
            'allow_limit_exception' => 'boolean',
            'exception_max_quantity' => 'integer',
            'version' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(PromotionalOfferTarget::class);
    }

    public function qualifyingTargets(): HasMany
    {
        return $this->hasMany(PromotionalOfferTarget::class)->where('role', 'qualifying');
    }

    public function giftTargets(): HasMany
    {
        return $this->hasMany(PromotionalOfferTarget::class)->where('role', 'gift');
    }

    public function bundleItems(): HasMany
    {
        return $this->hasMany(PromotionalOfferBundleItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(PromotionalOfferAudit::class)->latest('id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(PromotionalOfferReservation::class);
    }

    public function targetedMerchants(): HasMany
    {
        return $this->hasMany(PromotionalOfferMerchant::class);
    }

    public function isTargetedToMerchants(): bool
    {
        return ($this->targeting_mode ?? 'audience') === 'specific_merchants';
    }

    public function matchesAudience(string $audience): bool
    {
        if ($this->audience === $audience) {
            return true;
        }

        return $this->audience === 'both' && $this->offer_type === 'spend_threshold_gift';
    }

    public function isEligibleForAudience(string $audience, ?CarbonInterface $at = null): bool
    {
        if ($this->status !== 'active' || ! $this->matchesAudience($audience)) {
            return false;
        }

        $at ??= now();

        if ($this->starts_at !== null && $this->starts_at->gt($at)) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->lte($at)) {
            return false;
        }

        return true;
    }

    public function isEligibleForUser(?User $user, ?CarbonInterface $at = null): bool
    {
        $resolvedAudience = app(PricingAudience::class)->resolve($user);

        if (! $this->isEligibleForAudience($resolvedAudience, $at)) {
            return false;
        }

        if ($this->isTargetedToMerchants()) {
            if ($resolvedAudience !== 'wholesale' || $user === null) {
                return false;
            }

            if ($this->relationLoaded('targetedMerchants')) {
                return $this->targetedMerchants->contains('user_id', $user->id);
            }

            return $this->targetedMerchants()->where('user_id', $user->id)->exists();
        }

        return true;
    }

    public function displayStatus(?CarbonInterface $at = null): string
    {
        if ($this->status !== 'active') {
            return $this->status;
        }

        $at ??= now();

        if ($this->starts_at !== null && $this->starts_at->gt($at)) {
            return 'scheduled';
        }

        if ($this->ends_at !== null && $this->ends_at->lte($at)) {
            return 'expired';
        }

        return 'active';
    }

    public function scopeForAudience(Builder $query, string $audience): Builder
    {
        return $query->where(function (Builder $q) use ($audience): void {
            $q->where('audience', $audience)
                ->orWhere(function (Builder $both): void {
                    $both->where('audience', 'both')->where('offer_type', 'spend_threshold_gift');
                });
        });
    }

    public function scopeVisibleToUser(Builder $query, string $audience, ?User $user = null): Builder
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';

        $query->forAudience($audience);

        if (! RequestSchema::hasColumn('promotional_offers', 'targeting_mode')) {
            return $query;
        }

        return $query->where(function (Builder $target) use ($audience, $user): void {
            $target->where('targeting_mode', 'audience');

            if ($audience === 'wholesale' && $user !== null) {
                $target->orWhere(function (Builder $priv) use ($user): void {
                    $priv->where('targeting_mode', 'specific_merchants')
                        ->whereHas('targetedMerchants', fn (Builder $m) => $m->where('user_id', $user->id));
                });
            }
        });
    }

    public function scopeEligibleNow(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return $query->where('status', 'active')
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }

    public function scopeDisplayState(Builder $query, string $state, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return match ($state) {
            'draft', 'paused' => $query->where('status', $state),
            'active' => $query->eligibleNow($at),
            'scheduled' => $query->where('status', 'active')->whereNotNull('starts_at')->where('starts_at', '>', $at),
            'expired' => $query->where('status', 'active')->whereNotNull('ends_at')->where('ends_at', '<=', $at),
            default => $query,
        };
    }

    /**
     * Evaluate whether a product variant matches this offer's stored targeting rules for a role.
     * Supports dynamic category and brand membership so newly added matching products qualify automatically.
     */
    public function matchesVariant(ProductVariant $variant, string $role = 'qualifying'): bool
    {
        $product = $variant->relationLoaded('product') ? $variant->product : $variant->product()->first();
        if ($product === null || $product->trashed() || $variant->trashed()) {
            return false;
        }

        if ($this->offer_type === 'fixed_price_bundle') {
            $items = $this->relationLoaded('bundleItems') ? $this->bundleItems : $this->bundleItems()->get();

            return $items->contains(function (PromotionalOfferBundleItem $item) use ($product, $variant): bool {
                if ($item->item_type === 'variant') {
                    return $item->variant_id === $variant->id;
                }

                return $item->product_id === $product->id;
            });
        }

        $effectiveRole = $role;
        $scope = $this->qualifying_scope;

        if ($role === 'gift') {
            $giftSource = $this->rule_config['gift_source'] ?? 'same_as_qualifying';
            if ($giftSource === 'same_as_qualifying') {
                $effectiveRole = 'qualifying';
                $scope = $this->qualifying_scope;
            } else {
                $scope = $this->rule_config['gift_scope'] ?? null;
            }
        }

        if ($scope === 'all') {
            return true;
        }

        $targets = $this->relationLoaded('targets')
            ? $this->targets->where('role', $effectiveRole)
            : $this->targets()->where('role', $effectiveRole)->get();

        if ($targets->isEmpty()) {
            return false;
        }

        $categoryIds = null;

        return $targets->contains(function (PromotionalOfferTarget $target) use ($product, $variant, &$categoryIds): bool {
            return match ($target->target_type) {
                'variant' => $target->variant_id === $variant->id,
                'product' => $target->product_id === $product->id,
                'brand' => $product->brand_id !== null && $target->brand_id === $product->brand_id,
                'category' => (function () use ($product, $target, &$categoryIds): bool {
                    if ($categoryIds === null) {
                        $categoryIds = $product->relationLoaded('categories')
                            ? $product->categories->pluck('id')->all()
                            : $product->categories()->pluck('categories.id')->all();
                    }

                    return in_array($target->category_id, $categoryIds, true);
                })(),
                default => false,
            };
        });
    }

    public function ruleValue(string $key, mixed $default = null): mixed
    {
        return $this->rule_config[$key] ?? $default;
    }

    public function localized(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $locale = in_array($locale, ['ar', 'en', 'he'], true) ? $locale : 'ar';

        foreach (array_values(array_unique([$locale, 'ar', 'en', 'he'])) as $candidate) {
            $value = $this->{"{$field}_{$candidate}"} ?? null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }
}
