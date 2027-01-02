<?php

namespace App\Services;

use App\Models\OfferVariantAllocation;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Money;
use App\Support\PricingAudience;
use Carbon\CarbonInterface;

class PricingService
{
    public function __construct(private PricingAudience $audience) {}

    public function resolveAudience(?User $user): string
    {
        return $this->audience->resolve($user);
    }

    /**
     * Authoritative price calculation for a single product variant and audience.
     *
     * @return array<string, mixed>
     */
    public function priceVariant(ProductVariant $variant, string $audience, ?CarbonInterface $at = null): array
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        if (($audience === 'wholesale' && ! $variant->hasWholesalePrice())
            || ($audience === 'retail' && ! $variant->hasRetailPrice())
            || ($variant->product && ! in_array($variant->product->audience, [null, 'both', $audience], true))) {
            return [
                'audience' => $audience,
                'wholesale_unavailable' => $audience === 'wholesale',
                'retail_unavailable' => $audience === 'retail',
                'original_price_agorot' => 0,
                'original_price' => Money::fromAgorot(0),
                'final_price_agorot' => 0,
                'final_price' => Money::fromAgorot(0),
                'discount_amount_agorot' => 0,
                'discount_amount' => Money::fromAgorot(0),
                'discount_percentage' => 0,
                'has_discount' => false,
                'offer_id' => null,
                'offer_name' => null,
                'collection_type' => null,
                'offer_version' => 0,
                'offer_ends_at' => null,
                'offer_placement' => null,
                'currency' => 'ILS',
                'revision' => hash('sha256', implode('|', [$variant->id, $audience, 'unavailable'])),
            ];
        }

        $baseAgorot = $variant->priceForAudience($audience);
        $at ??= now();

        $allocation = $this->findActiveAllocation($variant, $audience);
        $offer = $allocation?->offer;

        $directBps = (int) $variant->{"{$audience}_discount_bps"};
        $directAgorot = Money::applyPercentageDiscount($baseAgorot, $directBps);
        $finalAgorot = $directAgorot;
        $appliedOfferId = null;
        $offerName = null;
        $collectionType = null;
        $offerVersion = 0;

        if ($offer !== null && $offer->isEligibleForAudience($audience, $at)) {
            $method = $offer->{"{$audience}_method"};
            $value = (int) $offer->{"{$audience}_value"};
            $withDirect = (bool) ($offer->{"{$audience}_with_direct_discount"} ?? true);
            $offerInputAgorot = $withDirect ? $directAgorot : $baseAgorot;

            $candidate = $this->promotionalPrice($offerInputAgorot, $method, $value);

            if ($candidate < $directAgorot) {
                $finalAgorot = $candidate;
                $appliedOfferId = $offer->id;
                $offerName = $offer->localized('name');
                $collectionType = $offer->collection_type;
                $offerVersion = $offer->version;
            }
        }

        $discountAgorot = max(0, $baseAgorot - $finalAgorot);
        $discountPercentage = ($baseAgorot > 0 && $discountAgorot > 0)
            ? (int) round(($discountAgorot * 100) / $baseAgorot)
            : 0;

        $revision = hash('sha256', implode('|', [
            $variant->id,
            $audience,
            $baseAgorot,
            $directBps,
            $appliedOfferId ?? 0,
            $offerVersion,
            $finalAgorot,
        ]));

        return [
            'audience' => $audience,
            'wholesale_unavailable' => false,
            'retail_unavailable' => false,
            'direct_discount_bps' => $directBps,
            'original_price_agorot' => $baseAgorot,
            'original_price' => Money::fromAgorot($baseAgorot),
            'final_price_agorot' => $finalAgorot,
            'final_price' => Money::fromAgorot($finalAgorot),
            'discount_amount_agorot' => $discountAgorot,
            'discount_amount' => Money::fromAgorot($discountAgorot),
            'discount_percentage' => $discountPercentage,
            'has_discount' => $discountAgorot > 0,
            'offer_id' => $appliedOfferId,
            'offer_name' => $offerName,
            'collection_type' => $collectionType,
            'offer_version' => $offerVersion,
            'offer_ends_at' => $appliedOfferId ? $offer->{"{$audience}_ends_at"}?->toIso8601String() : null,
            'offer_placement' => $appliedOfferId ? $offer->placement : null,
            'currency' => 'ILS',
            'revision' => $revision,
        ];
    }

    /**
     * Reusable server-side quote for cart, checkout, and future coupon integration (Prompt 06/07).
     *
     * @return array<string, mixed>
     */
    public function quoteLine(
        ProductVariant $variant,
        ?User $user,
        int $quantity,
        ?string $expectedRevision = null,
        ?int $manualOverrideAgorot = null
    ): array {
        $quantity = max(1, $quantity);
        $audience = $this->resolveAudience($user);
        $priced = $this->priceVariant($variant, $audience);

        $isManualOverride = $manualOverrideAgorot !== null;
        $unitAgorot = $isManualOverride ? max(0, $manualOverrideAgorot) : $priced['final_price_agorot'];
        $lineSubtotalAgorot = Money::multiply($unitAgorot, $quantity);
        $lineDiscountAgorot = Money::multiply(max(0, $priced['original_price_agorot'] - $unitAgorot), $quantity);

        return [
            'product_id' => $variant->product_id,
            'variant_id' => $variant->id,
            'audience' => $audience,
            'quantity' => $quantity,
            'original_unit_price_agorot' => $priced['original_price_agorot'],
            'original_unit_price' => $priced['original_price'],
            'promotional_unit_price_agorot' => $priced['final_price_agorot'],
            'promotional_unit_price' => $priced['final_price'],
            'final_unit_price_agorot' => $unitAgorot,
            'final_unit_price' => Money::fromAgorot($unitAgorot),
            'applied_offer_id' => $isManualOverride ? null : $priced['offer_id'],
            'offer_name' => $isManualOverride ? null : $priced['offer_name'],
            'offer_version' => $isManualOverride ? 0 : $priced['offer_version'],
            'offer_collection_type' => $isManualOverride ? null : $priced['collection_type'],
            'discount_amount_agorot' => $lineDiscountAgorot,
            'discount_amount' => Money::fromAgorot($lineDiscountAgorot),
            'line_subtotal_agorot' => $lineSubtotalAgorot,
            'line_subtotal' => Money::fromAgorot($lineSubtotalAgorot),
            'currency' => 'ILS',
            'manual_override' => $isManualOverride,
            'coupon_eligible' => ! $isManualOverride,
            'revision' => $priced['revision'],
            'revision_changed' => $expectedRevision !== null && ! hash_equals($expectedRevision, $priced['revision']),
        ];
    }

    /**
     * Determine product-level starting price for listings.
     *
     * @return array<string, mixed>|null
     */
    public function startingPriceForProduct(Product $product, string $audience): ?array
    {
        $variants = $product->relationLoaded('activeVariants')
            ? $product->activeVariants
            : $product->activeVariants()->get();

        if ($audience === 'wholesale') {
            $variants = $variants->filter(fn (ProductVariant $v) => $v->hasWholesalePrice());
        }

        if ($variants->isEmpty()) {
            return null;
        }

        $inStock = $variants->filter(fn (ProductVariant $v) => $v->stock_quantity > 0);
        $pool = $inStock->isNotEmpty() ? $inStock : $variants;

        return $pool
            ->map(fn (ProductVariant $v) => $this->priceVariant($v, $audience))
            ->sortBy('final_price_agorot')
            ->first();
    }

    public function promotionalPrice(int $baseAgorot, ?string $method, int $value): int
    {
        return match ($method) {
            'percentage' => Money::applyPercentageDiscount($baseAgorot, $value),
            'fixed_price' => $value <= $baseAgorot ? max(0, $value) : $baseAgorot,
            default => $baseAgorot,
        };
    }

    private function findActiveAllocation(ProductVariant $variant, string $audience): ?OfferVariantAllocation
    {
        if ($variant->relationLoaded('offerAllocations')) {
            return $variant->offerAllocations
                ->first(fn (OfferVariantAllocation $a) => $a->audience === $audience && $a->is_active);
        }

        return $variant->offerAllocations()
            ->where('audience', $audience)
            ->where('is_active', true)
            ->with('offer')
            ->first();
    }
}
