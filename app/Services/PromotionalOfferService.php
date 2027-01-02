<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferAudit;
use App\Models\PromotionalOfferBundleItem;
use App\Models\PromotionalOfferMerchant;
use App\Models\PromotionalOfferTarget;
use App\Models\User;
use App\Support\Money;
use App\Support\RequestSchema;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PromotionalOfferService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(User $actor, array $payload): PromotionalOffer
    {
        return DB::transaction(function () use ($actor, $payload): PromotionalOffer {
            $attributes = $this->extractAttributes($payload, $actor, false);
            $offer = PromotionalOffer::create($attributes);

            $this->syncTargets($offer, $payload['targets'] ?? []);
            $this->syncBundleItems($offer, $payload['bundle_items'] ?? []);
            $this->syncTargetedMerchants($offer, $payload['targeted_merchant_ids'] ?? []);

            PromotionalOfferAudit::create([
                'promotional_offer_id' => $offer->id,
                'actor_id' => $actor->id,
                'action' => 'created',
                'changes' => [
                    'after' => $this->auditSnapshot($offer),
                ],
                'created_at' => now(),
            ]);

            return $offer->load($this->detailRelations());
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(User $actor, PromotionalOffer $offer, array $payload, ?int $expectedVersion = null): PromotionalOffer
    {
        return DB::transaction(function () use ($actor, $offer, $payload, $expectedVersion): PromotionalOffer {
            /** @var PromotionalOffer $locked */
            $locked = PromotionalOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                throw new ConflictHttpException(__('promotional_offers.errors.stale_update'));
            }

            $before = $this->auditSnapshot($locked);

            $attributes = $this->extractAttributes($payload, $actor, true);
            $attributes['version'] = $locked->version + 1;
            $locked->update($attributes);

            $this->syncTargets($locked, $payload['targets'] ?? []);
            $this->syncBundleItems($locked, $payload['bundle_items'] ?? []);
            $this->syncTargetedMerchants($locked, $payload['targeted_merchant_ids'] ?? []);

            $locked->refresh();

            PromotionalOfferAudit::create([
                'promotional_offer_id' => $locked->id,
                'actor_id' => $actor->id,
                'action' => 'updated',
                'changes' => [
                    'before' => $before,
                    'after' => $this->auditSnapshot($locked),
                ],
                'created_at' => now(),
            ]);

            return $locked->load($this->detailRelations());
        });
    }

    public function activate(User $actor, PromotionalOffer $offer, ?int $expectedVersion = null): PromotionalOffer
    {
        return $this->transitionStatus($actor, $offer, 'active', 'activated', $expectedVersion);
    }

    public function pause(User $actor, PromotionalOffer $offer, ?int $expectedVersion = null): PromotionalOffer
    {
        return $this->transitionStatus($actor, $offer, 'paused', 'paused', $expectedVersion);
    }

    /**
     * Build a human-readable localized summary of an offer (or unsaved validated payload) for admin preview & detail pages.
     *
     * @param  PromotionalOffer|array<string, mixed>  $source
     * @return array{headline: string, bullets: list<string>}
     */
    public function summarizeRule(PromotionalOffer|array $source): array
    {
        $isModel = $source instanceof PromotionalOffer;
        $type = $isModel ? $source->offer_type : (string) $source['offer_type'];
        $audience = $isModel ? $source->audience : (string) $source['audience'];
        $rule = $isModel ? ($source->rule_config ?? []) : ($source['rule_config'] ?? []);
        $qualifyingScope = $isModel ? $source->qualifying_scope : ($source['qualifying_scope'] ?? null);
        $startsAt = $isModel ? $source->starts_at : ($source['starts_at'] ?? null);
        $endsAt = $isModel ? $source->ends_at : ($source['ends_at'] ?? null);
        $maxTotal = $isModel ? $source->max_total_uses : ($source['max_total_uses'] ?? null);
        $maxPerCustomer = $isModel ? $source->max_uses_per_customer : ($source['max_uses_per_customer'] ?? null);
        $allowCoupons = $isModel ? $source->allow_with_coupons : (bool) ($source['allow_with_coupons'] ?? false);

        $bullets = [];
        $bullets[] = __('promotional_offers.preview.audience_line', [
            'audience' => __("promotional_offers.audiences.{$audience}"),
        ]);

        if ($type === 'quantity_fixed_price') {
            $qty = (int) ($rule['required_quantity'] ?? 0);
            $price = Money::fromAgorot((int) ($rule['fixed_total_price_agorot'] ?? 0));
            $headline = __('promotional_offers.preview.quantity_headline', ['qty' => $qty, 'price' => $price]);
            $bullets[] = __('promotional_offers.preview.qualifying_line', [
                'scope' => $this->describeTargets($source, 'qualifying', $qualifyingScope),
            ]);
            $bullets[] = ! empty($rule['can_repeat'])
                ? __('promotional_offers.preview.repeatable_yes')
                : __('promotional_offers.preview.repeatable_no');
        } elseif ($type === 'buy_x_get_y_gift') {
            $buyQty = (int) ($rule['buy_quantity'] ?? 0);
            $giftQty = (int) ($rule['gift_quantity'] ?? 0);
            $headline = __('promotional_offers.preview.gift_headline', ['buy' => $buyQty, 'gift' => $giftQty]);
            $bullets[] = __('promotional_offers.preview.qualifying_line', [
                'scope' => $this->describeTargets($source, 'qualifying', $qualifyingScope),
            ]);

            $giftSource = (string) ($rule['gift_source'] ?? 'same_as_qualifying');
            $giftScopeLabel = $giftSource === 'same_as_qualifying'
                ? __('promotional_offers.gift_sources.same_as_qualifying')
                : $this->describeTargets($source, 'gift', $rule['gift_scope'] ?? null);
            $bullets[] = __('promotional_offers.preview.gift_pool_line', ['pool' => $giftScopeLabel]);

            $bullets[] = __('promotional_offers.preview.gift_selection_line', [
                'mode' => __('promotional_offers.gift_selection_modes.'.($rule['gift_selection_mode'] ?? 'automatic')),
                'basis' => __('promotional_offers.gift_price_bases.'.($rule['gift_price_comparison_basis'] ?? 'original_price')),
                'priority' => __('promotional_offers.gift_priorities.'.($rule['gift_selection_priority'] ?? 'lowest_price')),
            ]);

            $minAgorot = $rule['gift_min_price_agorot'] ?? null;
            $maxAgorot = $rule['gift_max_price_agorot'] ?? null;
            if ($minAgorot !== null || $maxAgorot !== null) {
                $bullets[] = __('promotional_offers.preview.gift_price_range_line', [
                    'min' => $minAgorot !== null ? Money::fromAgorot((int) $minAgorot).' ₪' : '—',
                    'max' => $maxAgorot !== null ? Money::fromAgorot((int) $maxAgorot).' ₪' : '—',
                ]);
            }
            if (! empty($rule['gift_must_not_exceed_bought_price'])) {
                $bullets[] = __('promotional_offers.preview.gift_cap_bought_price');
            }
            $bullets[] = ! empty($rule['can_repeat'])
                ? __('promotional_offers.preview.repeatable_yes')
                : __('promotional_offers.preview.repeatable_no');
        } else {
            $price = Money::fromAgorot((int) ($rule['bundle_price_agorot'] ?? 0));
            $headline = __('promotional_offers.preview.bundle_headline', ['price' => $price]);
            $bullets[] = __('promotional_offers.preview.bundle_items_line', [
                'items' => $this->describeBundleItems($source),
            ]);
            $bullets[] = ! empty($rule['can_repeat'])
                ? __('promotional_offers.preview.repeatable_yes')
                : __('promotional_offers.preview.repeatable_no');
        }

        $tz = config('app.business_timezone', 'Asia/Hebron');
        $startStr = $startsAt ? Carbon::parse($startsAt)->timezone($tz)->format('Y-m-d H:i') : __('promotional_offers.preview.immediate');
        $endStr = $endsAt ? Carbon::parse($endsAt)->timezone($tz)->format('Y-m-d H:i') : __('promotional_offers.preview.no_end');
        $bullets[] = __('promotional_offers.preview.schedule_line', ['start' => $startStr, 'end' => $endStr, 'tz' => $tz]);

        $bullets[] = __('promotional_offers.preview.limits_line', [
            'total' => $maxTotal !== null ? (string) $maxTotal : __('promotional_offers.unlimited'),
            'customer' => $maxPerCustomer !== null ? (string) $maxPerCustomer : __('promotional_offers.unlimited'),
        ]);

        $bullets[] = $allowCoupons
            ? __('promotional_offers.preview.coupons_allowed')
            : __('promotional_offers.preview.coupons_blocked');

        return [
            'headline' => $headline,
            'bullets' => $bullets,
        ];
    }

    private function transitionStatus(
        User $actor,
        PromotionalOffer $offer,
        string $newStatus,
        string $auditAction,
        ?int $expectedVersion
    ): PromotionalOffer {
        return DB::transaction(function () use ($actor, $offer, $newStatus, $auditAction, $expectedVersion): PromotionalOffer {
            /** @var PromotionalOffer $locked */
            $locked = PromotionalOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                throw new ConflictHttpException(__('promotional_offers.errors.stale_update'));
            }

            $previousStatus = $locked->status;
            $locked->update([
                'status' => $newStatus,
                'updated_by' => $actor->id,
                'version' => $locked->version + 1,
            ]);

            PromotionalOfferAudit::create([
                'promotional_offer_id' => $locked->id,
                'actor_id' => $actor->id,
                'action' => $auditAction,
                'changes' => [
                    'previous_status' => $previousStatus,
                    'status' => $newStatus,
                ],
                'created_at' => now(),
            ]);

            return $locked->refresh()->load($this->detailRelations());
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function extractAttributes(array $payload, User $actor, bool $isUpdate): array
    {
        $attrs = [
            'name_ar' => $payload['name_ar'],
            'name_en' => $payload['name_en'],
            'name_he' => $payload['name_he'],
            'description_ar' => $payload['description_ar'],
            'description_en' => $payload['description_en'],
            'description_he' => $payload['description_he'],
            'audience' => $payload['audience'],
            'targeting_mode' => $payload['targeting_mode'] ?? 'audience',
            'offer_type' => $payload['offer_type'],
            'qualifying_scope' => $payload['qualifying_scope'] ?? null,
            'status' => $payload['status'] ?? 'draft',
            'starts_at' => $payload['starts_at'] ?? null,
            'ends_at' => $payload['ends_at'] ?? null,
            'rule_config' => $payload['rule_config'] ?? [],
            'max_total_uses' => $payload['max_total_uses'] ?? null,
            'max_uses_per_customer' => $payload['max_uses_per_customer'] ?? null,
            'allow_with_coupons' => (bool) ($payload['allow_with_coupons'] ?? false),
            'allow_with_other_offers' => (bool) ($payload['allow_with_other_offers'] ?? true),
            'allow_limit_exception' => (bool) ($payload['allow_limit_exception'] ?? false),
            'exception_max_quantity' => $payload['exception_max_quantity'] ?? null,
            'updated_by' => $actor->id,
        ];

        if (! $isUpdate) {
            $attrs['created_by'] = $actor->id;
        }

        if (! empty($payload['placement'])) {
            $attrs['placement'] = $payload['placement'];
        }

        return $attrs;
    }

    /**
     * @param  list<array<string, mixed>>  $targets
     */
    private function syncTargets(PromotionalOffer $offer, array $targets): void
    {
        $offer->targets()->delete();

        if ($targets === []) {
            return;
        }

        $now = now();
        $rows = array_map(fn (array $row) => [
            'promotional_offer_id' => $offer->id,
            'role' => $row['role'],
            'target_type' => $row['target_type'],
            'category_id' => $row['category_id'] ?? null,
            'brand_id' => $row['brand_id'] ?? null,
            'product_id' => $row['product_id'] ?? null,
            'variant_id' => $row['variant_id'] ?? null,
            'created_at' => $now,
        ], $targets);

        PromotionalOfferTarget::insert($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $bundleItems
     */
    private function syncBundleItems(PromotionalOffer $offer, array $bundleItems): void
    {
        $offer->bundleItems()->delete();

        if ($bundleItems === []) {
            return;
        }

        $now = now();
        $rows = array_map(fn (array $row) => [
            'promotional_offer_id' => $offer->id,
            'item_type' => $row['item_type'],
            'product_id' => $row['product_id'] ?? null,
            'variant_id' => $row['variant_id'] ?? null,
            'quantity' => $row['quantity'],
            'sort_order' => $row['sort_order'] ?? 0,
            'created_at' => $now,
        ], $bundleItems);

        PromotionalOfferBundleItem::insert($rows);
    }

    private function syncTargetedMerchants(PromotionalOffer $offer, array $merchantIds): void
    {
        if (! RequestSchema::hasTable('promotional_offer_merchants')) {
            return;
        }

        $offer->targetedMerchants()->delete();

        if (($offer->targeting_mode ?? 'audience') !== 'specific_merchants' || $merchantIds === []) {
            return;
        }

        $now = now();
        $rows = array_map(fn (int $uid) => [
            'promotional_offer_id' => $offer->id,
            'user_id' => $uid,
            'created_at' => $now,
        ], array_values(array_unique(array_map('intval', $merchantIds))));

        PromotionalOfferMerchant::insert($rows);
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(PromotionalOffer $offer): array
    {
        $offer->loadMissing(['targets', 'bundleItems']);

        return [
            'name_ar' => $offer->name_ar,
            'name_en' => $offer->name_en,
            'name_he' => $offer->name_he,
            'audience' => $offer->audience,
            'offer_type' => $offer->offer_type,
            'qualifying_scope' => $offer->qualifying_scope,
            'status' => $offer->status,
            'placement' => $offer->placement,
            'starts_at' => $offer->starts_at?->toIso8601String(),
            'ends_at' => $offer->ends_at?->toIso8601String(),
            'rule_config' => $offer->rule_config,
            'max_total_uses' => $offer->max_total_uses,
            'max_uses_per_customer' => $offer->max_uses_per_customer,
            'allow_with_coupons' => $offer->allow_with_coupons,
            'targets' => $offer->targets->map(fn (PromotionalOfferTarget $t) => [
                'role' => $t->role,
                'target_type' => $t->target_type,
                'category_id' => $t->category_id,
                'brand_id' => $t->brand_id,
                'product_id' => $t->product_id,
                'variant_id' => $t->variant_id,
            ])->values()->all(),
            'bundle_items' => $offer->bundleItems->map(fn (PromotionalOfferBundleItem $i) => [
                'item_type' => $i->item_type,
                'product_id' => $i->product_id,
                'variant_id' => $i->variant_id,
                'quantity' => $i->quantity,
            ])->values()->all(),
        ];
    }

    /**
     * @param  PromotionalOffer|array<string, mixed>  $source
     */
    private function describeTargets(PromotionalOffer|array $source, string $role, ?string $scope): string
    {
        if ($scope === 'all') {
            return __('promotional_offers.scopes.all');
        }

        if ($source instanceof PromotionalOffer) {
            $source->loadMissing(['targets.category', 'targets.brand', 'targets.product', 'targets.variant.product']);
            $labels = $source->targets
                ->where('role', $role)
                ->map(fn (PromotionalOfferTarget $t) => $t->displayLabel())
                ->values()
                ->all();
        } else {
            $rows = array_values(array_filter($source['targets'] ?? [], fn (array $row) => $row['role'] === $role));
            $labels = $this->resolveTargetLabelsFromRows($rows);
        }

        $scopeLabel = $scope ? __("promotional_offers.scopes.{$scope}") : '—';

        return $labels === [] ? $scopeLabel : $scopeLabel.': '.implode('، ', $labels);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function resolveTargetLabelsFromRows(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $catIds = array_filter(array_column($rows, 'category_id'));
        $brandIds = array_filter(array_column($rows, 'brand_id'));
        $productIds = array_filter(array_column($rows, 'product_id'));
        $variantIds = array_filter(array_column($rows, 'variant_id'));

        $categories = $catIds !== [] ? Category::whereIn('id', $catIds)->get()->keyBy('id') : collect();
        $brands = $brandIds !== [] ? Brand::whereIn('id', $brandIds)->get()->keyBy('id') : collect();
        $products = $productIds !== [] ? Product::whereIn('id', $productIds)->get()->keyBy('id') : collect();
        $variants = $variantIds !== [] ? ProductVariant::with('product')->whereIn('id', $variantIds)->get()->keyBy('id') : collect();

        $labels = [];
        foreach ($rows as $row) {
            if (! empty($row['category_id'])) {
                $labels[] = $categories->get($row['category_id'])?->localized('name') ?? '#'.$row['category_id'];
            } elseif (! empty($row['brand_id'])) {
                $labels[] = $brands->get($row['brand_id'])?->localized('name') ?? '#'.$row['brand_id'];
            } elseif (! empty($row['product_id'])) {
                $labels[] = $products->get($row['product_id'])?->localized('name') ?? '#'.$row['product_id'];
            } elseif (! empty($row['variant_id'])) {
                $v = $variants->get($row['variant_id']);
                $labels[] = $v ? trim(($v->product?->localized('name') ?? '').' — '.$v->localized('label')." ({$v->sku})") : '#'.$row['variant_id'];
            }
        }

        return $labels;
    }

    /**
     * @param  PromotionalOffer|array<string, mixed>  $source
     */
    private function describeBundleItems(PromotionalOffer|array $source): string
    {
        if ($source instanceof PromotionalOffer) {
            $source->loadMissing(['bundleItems.product', 'bundleItems.variant.product']);
            $parts = $source->bundleItems
                ->map(fn (PromotionalOfferBundleItem $i) => "{$i->quantity} × {$i->displayLabel()}")
                ->values()
                ->all();

            return implode(' + ', $parts);
        }

        $rows = $source['bundle_items'] ?? [];
        $productIds = array_filter(array_column($rows, 'product_id'));
        $variantIds = array_filter(array_column($rows, 'variant_id'));
        $products = $productIds !== [] ? Product::whereIn('id', $productIds)->get()->keyBy('id') : collect();
        $variants = $variantIds !== [] ? ProductVariant::with('product')->whereIn('id', $variantIds)->get()->keyBy('id') : collect();

        $parts = [];
        foreach ($rows as $row) {
            $qty = (int) ($row['quantity'] ?? 1);
            if ($row['item_type'] === 'variant') {
                $v = $variants->get($row['variant_id']);
                $label = $v ? trim(($v->product?->localized('name') ?? '').' — '.$v->localized('label')." ({$v->sku})") : '#'.$row['variant_id'];
            } else {
                $label = $products->get($row['product_id'])?->localized('name') ?? '#'.$row['product_id'];
            }
            $parts[] = "{$qty} × {$label}";
        }

        return implode(' + ', $parts);
    }

    /**
     * @return list<string>
     */
    private function detailRelations(): array
    {
        return [
            'creator',
            'updater',
            'targets.category',
            'targets.brand',
            'targets.product',
            'targets.variant.product',
            'bundleItems.product',
            'bundleItems.variant.product',
            'targetedMerchants.user',
            'audits.actor',
        ];
    }
}
