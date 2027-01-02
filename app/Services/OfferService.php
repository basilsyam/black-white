<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\OfferVariantAllocation;
use App\Models\PricingAudit;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OfferService
{
    /**
     * Resolve all unique target variants from an offer scope definition.
     *
     * @return Collection<int, ProductVariant>
     */
    public function resolveTargetVariants(array $data): Collection
    {
        return $this->targetQuery($data)->with('product')->get()->unique('id')->values();
    }

    public function targetQuery(array $data): Builder
    {
        $scopeType = $data['scope_type'] ?? 'all';

        $query = ProductVariant::query()
            ->whereHas('product', fn (Builder $p) => $p->whereNull('deleted_at'));

        match ($scopeType) {
            'variants' => $query->whereIn('id', array_map('intval', $data['variant_ids'] ?? [])),
            'products' => $query->whereIn('product_id', array_map('intval', $data['product_ids'] ?? [])),
            'brands' => $query->whereHas('product', fn (Builder $p) => $p->whereIn('brand_id', array_map('intval', $data['brand_ids'] ?? []))),
            'categories' => $query->whereHas('product.categories', fn (Builder $c) => $c->whereIn('categories.id', array_map('intval', $data['category_ids'] ?? []))),
            'product_types' => $query->whereHas('product', fn (Builder $p) => $p->whereIn('product_type', $data['scope_product_types'] ?? [])),
            default => null,
        };

        return $query;
    }

    /**
     * Preview affected variants and conflicting active offers per audience before saving.
     *
     * @return array<string, mixed>
     */
    public function previewTargets(array $data, ?int $excludeOfferId = null): array
    {
        $baseQuery = $this->targetQuery($data);
        $count = (clone $baseQuery)->count();
        $productCount = (int) (clone $baseQuery)->distinct('product_id')->count('product_id');
        $variants = (clone $baseQuery)->with(['product.images.mediaAsset'])->orderBy('id')->limit(20)->get();
        $variantIds = $variants->pluck('id')->all();
        $conflicts = ['retail' => collect(), 'wholesale' => collect()];

        foreach (['retail', 'wholesale'] as $audience) {
            if (! ($data["{$audience}_enabled"] ?? false) || $variantIds === []) {
                continue;
            }

            $conflicts[$audience] = OfferVariantAllocation::query()
                ->whereIn('variant_id', $variantIds)
                ->where('audience', $audience)
                ->where('is_active', true)
                ->when($excludeOfferId !== null, fn (Builder $q) => $q->where('offer_id', '!=', $excludeOfferId))
                ->with(['offer', 'variant.product'])
                ->get();
        }

        return [
            'variants' => $variants,
            'variant_count' => $count,
            'product_count' => $productCount,
            'conflicts' => $conflicts,
        ];
    }

    public function createOffer(User $actor, array $data): Offer
    {
        return DB::transaction(function () use ($actor, $data) {
            $variants = $this->resolveTargetVariants($data);
            $variants = ProductVariant::whereIn('id', $variants->pluck('id'))->with('product')->orderBy('id')->lockForUpdate()->get();
            $commandKey = empty($data['command_key']) ? null : hash('sha256', $actor->id.'|'.$data['command_key']);
            $commandHash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            if ($commandKey !== null) {
                $existing = Offer::where('creation_key', $commandKey)->lockForUpdate()->first();
                if ($existing !== null) {
                    if (! hash_equals($existing->creation_hash, $commandHash)) {
                        throw new ConflictHttpException(__('pricing.stale_update'));
                    }

                    return $existing;
                }
            }
            $this->validateFixedPricesAgainstVariants($data, $variants);
            $this->validateReplacementReview($data, $variants);

            $offer = Offer::create([...$this->extractOfferAttributes($data, $actor), 'creation_key' => $commandKey, 'creation_hash' => $commandKey ? $commandHash : null]);
            $this->syncScopeRelations($offer, $data);
            $this->allocateVariants($actor, $offer, $variants, 'offer_created');

            return $offer->load(['categories', 'brands', 'products', 'variants']);
        });
    }

    public function updateOffer(User $actor, Offer $offer, array $data, ?int $expectedVersion = null): Offer
    {
        return DB::transaction(function () use ($actor, $offer, $data, $expectedVersion) {
            /** @var Offer $locked */
            $locked = Offer::withTrashed()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                throw new ConflictHttpException(__('pricing.stale_update'));
            }

            $variants = $this->resolveTargetVariants($data);
            $variants = ProductVariant::whereIn('id', $variants->pluck('id'))->with('product')->orderBy('id')->lockForUpdate()->get();
            $this->validateFixedPricesAgainstVariants($data, $variants);
            $this->validateReplacementReview($data, $variants, $locked->id);

            $attrs = $this->extractOfferAttributes($data, $actor, true);
            $before = $locked->only(array_keys($attrs));
            $attrs['version'] = $locked->version + 1;
            $locked->update($attrs);

            $this->syncScopeRelations($locked, $data);

            // Deactivate this offer's previous allocations before reallocating
            OfferVariantAllocation::where('offer_id', $locked->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $this->allocateVariants($actor, $locked, $variants, 'offer_updated');
            PricingAudit::create(['actor_id' => $actor->id, 'action' => 'offer_configuration_updated', 'offer_id' => $locked->id, 'changes' => ['before' => $before, 'after' => $attrs], 'created_at' => now()]);

            return $locked->refresh()->load(['categories', 'brands', 'products', 'variants']);
        });
    }

    public function stopOffer(User $actor, Offer $offer, ?int $expectedVersion = null): Offer
    {
        return DB::transaction(function () use ($actor, $offer, $expectedVersion) {
            /** @var Offer $locked */
            $locked = Offer::withTrashed()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                throw new ConflictHttpException(__('pricing.stale_update'));
            }

            $locked->update([
                'status' => 'stopped',
                'version' => $locked->version + 1,
            ]);

            OfferVariantAllocation::where('offer_id', $locked->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            PricingAudit::create([
                'actor_id' => $actor->id,
                'action' => 'offer_stopped',
                'offer_id' => $locked->id,
                'changes' => ['status' => 'stopped'],
                'created_at' => now(),
            ]);

            return $locked->refresh();
        });
    }

    public function updateVariantBasePrices(
        User $actor,
        ProductVariant $variant,
        ?int $newRetailAgorot,
        ?int $newWholesaleAgorot,
        bool $deactivateInvalidFixedOffers = false,
        ?int $expectedVersion = null
    ): ProductVariant {
        return DB::transaction(function () use ($actor, $variant, $newRetailAgorot, $newWholesaleAgorot, $deactivateInvalidFixedOffers, $expectedVersion) {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::withTrashed()->whereKey($variant->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                throw new ConflictHttpException(__('pricing.stale_update'));
            }

            $newPrices = ['retail' => $newRetailAgorot, 'wholesale' => $newWholesaleAgorot];
            $activeAllocations = OfferVariantAllocation::where('variant_id', $locked->id)
                ->where('is_active', true)
                ->with('offer')
                ->lockForUpdate()
                ->get();

            foreach ($activeAllocations as $allocation) {
                $offer = $allocation->offer;
                if ($offer === null || $offer->status !== 'active') {
                    continue;
                }

                $audience = $allocation->audience;
                $method = $offer->{"{$audience}_method"};
                $value = (int) $offer->{"{$audience}_value"};

                if ($newPrices[$audience] === null) {
                    throw ValidationException::withMessages([
                        "{$audience}_price" => __('pricing.audience_required').' — '.$offer->localized('name'),
                    ]);
                }

                if ($method === 'fixed_price' && $value > $newPrices[$audience]) {
                    if (! $deactivateInvalidFixedOffers) {
                        throw ValidationException::withMessages([
                            "{$audience}_price" => __('pricing.fixed_offer_exceeds_new_base', [
                                'offer' => $offer->localized('name'),
                                'promo' => Money::fromAgorot($value),
                                'base' => Money::fromAgorot($newPrices[$audience]),
                            ]),
                        ]);
                    }

                    $allocation->update(['is_active' => false]);
                    PricingAudit::create([
                        'actor_id' => $actor->id,
                        'action' => 'offer_deactivated_on_base_change',
                        'product_id' => $locked->product_id,
                        'variant_id' => $locked->id,
                        'offer_id' => $offer->id,
                        'changes' => [
                            'audience' => $audience,
                            'fixed_promo_agorot' => $value,
                            'new_base_agorot' => $newPrices[$audience],
                        ],
                        'created_at' => now(),
                    ]);
                }
            }

            $previous = [
                'retail_price_agorot' => $locked->retail_price_agorot,
                'wholesale_price_agorot' => $locked->wholesale_price_agorot,
            ];

            $locked->update([
                'retail_price_agorot' => $newRetailAgorot,
                'wholesale_price_agorot' => $newWholesaleAgorot,
                'version' => $locked->version + 1,
            ]);

            PricingAudit::create([
                'actor_id' => $actor->id,
                'action' => 'base_price_updated',
                'product_id' => $locked->product_id,
                'variant_id' => $locked->id,
                'changes' => [
                    'previous' => $previous,
                    'new' => $newPrices,
                ],
                'created_at' => now(),
            ]);

            return $locked->refresh();
        });
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     */
    private function validateFixedPricesAgainstVariants(array $data, Collection $variants): void
    {
        foreach (['retail', 'wholesale'] as $audience) {
            if (! ($data["{$audience}_enabled"] ?? false)) {
                continue;
            }
            if (($data["{$audience}_method"] ?? null) !== 'fixed_price') {
                continue;
            }

            $fixedAgorot = (int) ($data["{$audience}_value"] ?? 0);
            foreach ($variants as $variant) {
                $baseAgorot = $variant->priceForAudience($audience);
                if ($fixedAgorot > $baseAgorot) {
                    throw ValidationException::withMessages([
                        "{$audience}_value" => __('pricing.fixed_price_exceeds_base', [
                            'sku' => $variant->sku,
                            'base' => Money::fromAgorot($baseAgorot),
                        ]),
                    ]);
                }
            }
        }
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     */
    private function validateReplacementReview(array $data, Collection $variants, ?int $exclude = null): void
    {
        if (empty($data['f07_contract']) || ! empty($data['review_replacements']) || ($data['status'] ?? 'active') !== 'active') {
            return;
        }
        $conflictCount = 0;
        foreach (['retail', 'wholesale'] as $audience) {
            if (empty($data[$audience.'_enabled']) || ! ($data[$audience.'_active'] ?? true)) {
                continue;
            }
            $conflictCount += OfferVariantAllocation::whereIn('variant_id', $variants->pluck('id'))
                ->where('audience', $audience)
                ->where('is_active', true)
                ->when($exclude, fn ($q) => $q->where('offer_id', '!=', $exclude))
                ->count();
        }
        if ($conflictCount > 0) {
            throw ValidationException::withMessages([
                'review_replacements' => __('f07.replacement_required_error', ['count' => $conflictCount]),
            ]);
        }
    }

    private function allocateVariants(User $actor, Offer $offer, Collection $variants, string $auditAction): void
    {
        $variantIds = $variants->pluck('id')->all();
        $replacedCount = 0;

        if ($offer->status === 'active' && $variantIds !== []) {
            foreach (['retail', 'wholesale'] as $audience) {
                if (! $offer->{"{$audience}_enabled"} || ! $offer->{"{$audience}_active"}) {
                    continue;
                }

                $overlapping = OfferVariantAllocation::query()
                    ->whereIn('variant_id', $variantIds)
                    ->where('audience', $audience)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get();

                if ($overlapping->isNotEmpty()) {
                    $replacedCount += $overlapping->count();
                    OfferVariantAllocation::whereIn('id', $overlapping->pluck('id')->all())
                        ->update([
                            'is_active' => false,
                            'replaced_by_offer_id' => $offer->id,
                            'replaced_at' => now(),
                        ]);
                }

                $now = now();
                $rows = array_map(fn (int $vid) => [
                    'variant_id' => $vid,
                    'audience' => $audience,
                    'offer_id' => $offer->id,
                    'is_active' => true,
                    'created_at' => $now,
                ], $variantIds);

                OfferVariantAllocation::insert($rows);
            }
        }

        PricingAudit::create([
            'actor_id' => $actor->id,
            'action' => $replacedCount > 0 ? 'offer_replaced' : $auditAction,
            'offer_id' => $offer->id,
            'changes' => [
                'scope_type' => $offer->scope_type,
                'variant_count' => count($variantIds),
                'replaced_allocations' => $replacedCount,
                'configuration' => $offer->only(['status', 'placement', 'retail_enabled', 'retail_method', 'retail_value', 'retail_starts_at', 'retail_ends_at', 'wholesale_enabled', 'wholesale_method', 'wholesale_value', 'wholesale_starts_at', 'wholesale_ends_at']),
            ],
            'created_at' => now(),
        ]);
    }

    public function copyAsDraft(User $actor, Offer $offer): Offer
    {
        $data = $this->configuration($offer);
        $data['status'] = 'draft';
        foreach (['retail', 'wholesale'] as $audience) {
            $data["{$audience}_starts_at"] = null;
            $data["{$audience}_ends_at"] = null;
        }

        return DB::transaction(function () use ($actor, $offer, $data) {
            $copy = $this->createOffer($actor, $data);
            PricingAudit::create(['actor_id' => $actor->id, 'action' => 'offer_copied_as_draft', 'offer_id' => $copy->id, 'changes' => ['source_offer_id' => $offer->id], 'created_at' => now()]);

            return $copy;
        });
    }

    public function resumeOffer(User $actor, Offer $offer, int $version): Offer
    {
        if ($offer->status !== 'stopped') {
            throw ValidationException::withMessages(['status' => __('f07.review_draft')]);
        }
        $data = $this->configuration($offer);
        foreach (['retail', 'wholesale'] as $audience) {
            if ($offer->{"{$audience}_enabled"} && $offer->{"{$audience}_ends_at"}?->lte(now())) {
                throw ValidationException::withMessages(['status' => __('f07.reschedule')]);
            }
        }
        $data['status'] = 'active';

        return $this->updateOffer($actor, $offer, $data, $version);
    }

    private function configuration(Offer $offer): array
    {
        $data = $offer->only($offer->getFillable());
        foreach (['categories' => 'category_ids', 'brands' => 'brand_ids', 'products' => 'product_ids', 'variants' => 'variant_ids'] as $relation => $key) {
            $data[$key] = $offer->{$relation}()->pluck($relation === 'variants' ? 'product_variants.id' : "{$relation}.id")->all();
        }

        return $data;
    }

    private function extractOfferAttributes(array $data, User $actor, bool $isUpdate = false): array
    {
        $attrs = [
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'name_he' => $data['name_he'],
            'collection_type' => $data['collection_type'] ?? 'offer',
            'scope_type' => $data['scope_type'],
            'scope_product_types' => $data['scope_type'] === 'product_types' ? ($data['scope_product_types'] ?? []) : null,
            'retail_enabled' => (bool) ($data['retail_enabled'] ?? false),
            'retail_method' => $data['retail_method'] ?? null,
            'retail_value' => $data['retail_value'] ?? null,
            'retail_with_direct_discount' => (bool) ($data['retail_with_direct_discount'] ?? false),
            'retail_active' => (bool) ($data['retail_active'] ?? true),
            'retail_starts_at' => $data['retail_starts_at'] ?? null,
            'retail_ends_at' => $data['retail_ends_at'] ?? null,
            'wholesale_enabled' => (bool) ($data['wholesale_enabled'] ?? false),
            'wholesale_method' => $data['wholesale_method'] ?? null,
            'wholesale_value' => $data['wholesale_value'] ?? null,
            'wholesale_with_direct_discount' => (bool) ($data['wholesale_with_direct_discount'] ?? false),
            'wholesale_active' => (bool) ($data['wholesale_active'] ?? true),
            'wholesale_starts_at' => $data['wholesale_starts_at'] ?? null,
            'wholesale_ends_at' => $data['wholesale_ends_at'] ?? null,
            'status' => $data['status'] ?? 'active',
            'placement' => $data['placement'] ?? 'offers_only',
        ];

        if (! $isUpdate) {
            $attrs['created_by'] = $actor->id;
        }

        return $attrs;
    }

    private function syncScopeRelations(Offer $offer, array $data): void
    {
        $scopeType = $data['scope_type'];
        $offer->categories()->sync($scopeType === 'categories' ? ($data['category_ids'] ?? []) : []);
        $offer->brands()->sync($scopeType === 'brands' ? ($data['brand_ids'] ?? []) : []);
        $offer->products()->sync($scopeType === 'products' ? ($data['product_ids'] ?? []) : []);
        $offer->variants()->sync($scopeType === 'variants' ? ($data['variant_ids'] ?? []) : []);
    }
}
