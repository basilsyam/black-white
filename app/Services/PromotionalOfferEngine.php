<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferReservation;
use App\Models\PromotionalOfferReservationAudit;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\RequestSchema;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromotionalOfferEngine
{
    public function __construct(
        private PricingService $pricing,
        private InventoryService $inventory,
    ) {}

    /**
     * Evaluate promotional offers against quoted purchased lines.
     *
     * @param  array<int, array<string, mixed>>  $baseLines
     * @param  array{
     *     gift_selections?: array<int, array{offer_id:int, variant_id:int, quantity:int}>,
     *     selected_offer_ids?: array<int, int>,
     *     declined_offer_ids?: array<int, int>
     * }  $options
     * @return array<string, mixed>
     */
    public function evaluate(
        array $baseLines,
        string $audience,
        ?User $user,
        ?string $phoneNormalized,
        array $options = [],
        ?CarbonInterface $at = null
    ): array {
        $at ??= now();
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $phoneNormalized = PhoneNumber::normalize($phoneNormalized);

        if (! config('promotions.cart_calculation_enabled', true)
            || ! RequestSchema::hasTable('promotional_offers')) {
            return $this->passthroughResult($baseLines);
        }

        $giftSelections = $this->normalizeGiftSelections($options['gift_selections'] ?? []);
        $selectedOfferIds = array_values(array_unique(array_map('intval', $options['selected_offer_ids'] ?? [])));
        $declinedOfferIds = array_values(array_unique(array_map('intval', $options['declined_offer_ids'] ?? [])));

        $activeOffers = PromotionalOffer::query()
            ->visibleToUser($audience, $user)
            ->where('offer_type', '!=', 'spend_threshold_gift')
            ->eligibleNow($at)
            ->with([
                'targets.category',
                'targets.brand',
                'targets.product',
                'targets.variant.product',
                'bundleItems.product',
                'bundleItems.variant.product',
            ])
            ->orderBy('id')
            ->get();

        if ($activeOffers->isEmpty()) {
            $allocated = [];
            foreach ($baseLines as $line) {
                $vid = (int) $line['variant_id'];
                $allocated[$vid] = ($allocated[$vid] ?? 0) + (int) $line['quantity'];
            }
            $res = $this->passthroughResult($baseLines, [], false);
            $res['allocated_stock'] = $allocated;

            return $res;
        }

        // Expand eligible purchased lines into individual unit slots.
        $slots = [];
        $allocatedStock = [];
        foreach ($baseLines as $lineIdx => $line) {
            $vid = (int) $line['variant_id'];
            $qty = (int) $line['quantity'];
            $allocatedStock[$vid] = ($allocatedStock[$vid] ?? 0) + $qty;

            if (! $line['available'] || ! empty($line['manual_override'])) {
                continue;
            }

            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            for ($u = 0; $u < $qty; $u++) {
                $slots[] = [
                    'slot_id' => count($slots),
                    'line_index' => $lineIdx,
                    'variant_id' => $vid,
                    'product_id' => (int) $line['product_id'],
                    'variant' => $variant,
                    'unit_price_agorot' => (int) $line['final_unit_price_agorot'],
                    'original_unit_price_agorot' => (int) $line['original_unit_price_agorot'],
                ];
            }
        }

        if ($slots === []) {
            $res = $this->passthroughResult($baseLines);
            $res['allocated_stock'] = $allocatedStock;

            return $res;
        }

        $usageMap = $this->loadUsageMap($activeOffers->pluck('id')->all(), $user, $phoneNormalized);

        $notices = [];
        $phoneDependent = false;
        $candidateOffers = [];

        foreach ($activeOffers as $offer) {
            if (in_array($offer->id, $declinedOfferIds, true)) {
                $notices[] = [
                    'offer_id' => $offer->id,
                    'offer_name' => $offer->localized('name'),
                    'reason' => 'offer_declined_by_customer',
                ];

                continue;
            }

            $maxUses = $offer->ruleValue('can_repeat', true) ? 10000 : 1;

            if ($offer->max_total_uses !== null) {
                $remTotal = max(0, $offer->max_total_uses - ($usageMap[$offer->id]['total'] ?? 0));
                if ($remTotal <= 0) {
                    if ($this->wouldQualifyOnSlots($offer, $slots)) {
                        $notices[] = [
                            'offer_id' => $offer->id,
                            'offer_name' => $offer->localized('name'),
                            'reason' => 'usage_limit_reached',
                        ];
                    }

                    continue;
                }
                $maxUses = min($maxUses, $remTotal);
            }

            if ($offer->max_uses_per_customer !== null) {
                if ($user === null && $phoneNormalized === null) {
                    if ($this->wouldQualifyOnSlots($offer, $slots)) {
                        $phoneDependent = true;
                    }
                    $maxUses = min($maxUses, $offer->max_uses_per_customer);
                } else {
                    $remCustomer = max(0, $offer->max_uses_per_customer - ($usageMap[$offer->id]['customer'] ?? 0));
                    if ($remCustomer <= 0) {
                        if ($this->wouldQualifyOnSlots($offer, $slots)) {
                            $notices[] = [
                                'offer_id' => $offer->id,
                                'offer_name' => $offer->localized('name'),
                                'reason' => 'customer_limit_reached',
                            ];
                        }

                        continue;
                    }
                    $maxUses = min($maxUses, $remCustomer);
                }
            }

            $previewEval = $this->evaluateSingleOfferOnSlots($offer, $slots, $maxUses);
            if ($previewEval !== null) {
                $candidateOffers[$offer->id] = [
                    'offer' => $offer,
                    'max_uses' => $maxUses,
                    'preview' => $previewEval,
                ];
            }
        }

        if ($candidateOffers === []) {
            $res = $this->passthroughResult($baseLines, $notices, $phoneDependent);
            $res['allocated_stock'] = $allocatedStock;

            return $res;
        }

        // Partition candidate offers into connected overlap components based on touched slot IDs.
        $components = $this->buildOverlapComponents($candidateOffers);

        $claimedSlots = [];
        $slotAllocations = [];
        $appliedOffers = [];
        $giftLines = [];
        $giftPrompts = [];
        $competingGroups = [];
        $blockingIssues = [];

        foreach ($components as $offerIdsInComponent) {
            $this->resolveComponent(
                $offerIdsInComponent,
                $candidateOffers,
                $slots,
                $selectedOfferIds,
                $giftSelections,
                $audience,
                $at,
                $allocatedStock,
                $claimedSlots,
                $slotAllocations,
                $appliedOffers,
                $giftLines,
                $giftPrompts,
                $competingGroups,
                $blockingIssues
            );
        }

        $result = $this->buildFinalLinesAndSummary(
            $baseLines,
            $slots,
            $slotAllocations,
            $appliedOffers,
            $giftLines,
            $giftPrompts,
            $competingGroups,
            $blockingIssues,
            $notices,
            $phoneDependent
        );
        $result['allocated_stock'] = $allocatedStock;

        return $result;
    }

    /**
     * Evaluate spend-threshold gift offers linearly after item-level offers and allowed coupon discounts.
     *
     * @param  array<string, mixed>  $promoResult
     * @param  array{gift_selections?: array<int, array{offer_id:int, variant_id:int, quantity:int}>, selected_offer_ids?: array<int, int>, declined_offer_ids?: array<int, int>}  $options
     * @return array<string, mixed>
     */
    public function evaluateSpendThresholdOffers(
        array $promoResult,
        int $netMerchandiseAfterDiscountsAgorot,
        string $audience,
        ?User $user,
        ?string $phoneNormalized,
        array $options = [],
        ?CarbonInterface $at = null
    ): array {
        $at ??= now();
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $phoneNormalized = PhoneNumber::normalize($phoneNormalized);

        if (! config('promotions.cart_calculation_enabled', true)
            || ! RequestSchema::hasTable('promotional_offers')) {
            $promoResult['spend_threshold_progress'] = [];

            return $promoResult;
        }

        $spendOffers = PromotionalOffer::query()
            ->visibleToUser($audience, $user)
            ->where('offer_type', 'spend_threshold_gift')
            ->eligibleNow($at)
            ->with(['targets.category', 'targets.brand', 'targets.product', 'targets.variant.product'])
            ->orderBy('id')
            ->get();

        if ($spendOffers->isEmpty()) {
            $promoResult['spend_threshold_progress'] = [];

            return $promoResult;
        }

        $giftSelections = $this->normalizeGiftSelections($options['gift_selections'] ?? []);
        $selectedOfferIds = array_values(array_unique(array_map('intval', $options['selected_offer_ids'] ?? [])));
        $declinedOfferIds = array_values(array_unique(array_map('intval', $options['declined_offer_ids'] ?? [])));
        $allocatedStock = $promoResult['allocated_stock'] ?? [];
        $appliedOffers = $promoResult['applied_offers'] ?? [];
        $usageMap = $this->loadUsageMap($spendOffers->pluck('id')->all(), $user, $phoneNormalized);

        $hasExclusiveApplied = collect($appliedOffers)->contains(function (array $applied): bool {
            $policy = (string) ($applied['rule_config']['stacking_policy'] ?? 'stack_different_items');

            return in_array($policy, ['exclusive_order', 'no_spend_threshold'], true);
        });

        $progress = [];
        $qualifiedSpendOffers = [];

        foreach ($spendOffers as $offer) {
            if (in_array($offer->id, $declinedOfferIds, true)) {
                continue;
            }

            if ($offer->max_total_uses !== null && ($usageMap[$offer->id]['total'] ?? 0) >= $offer->max_total_uses) {
                continue;
            }

            if ($offer->max_uses_per_customer !== null) {
                if ($user === null && $phoneNormalized === null) {
                    $promoResult['phone_dependent'] = true;
                } elseif (($usageMap[$offer->id]['customer'] ?? 0) >= $offer->max_uses_per_customer) {
                    continue;
                }
            }

            $minSpend = max(0, (int) ($offer->rule_config['spend_threshold_agorot'] ?? 0));
            if ($minSpend <= 0) {
                continue;
            }

            if ($netMerchandiseAfterDiscountsAgorot < $minSpend) {
                $progress[] = [
                    'offer_id' => $offer->id,
                    'offer_name' => $offer->localized('name'),
                    'threshold_agorot' => $minSpend,
                    'current_agorot' => $netMerchandiseAfterDiscountsAgorot,
                    'remaining_agorot' => $minSpend - $netMerchandiseAfterDiscountsAgorot,
                    'qualified' => false,
                ];

                continue;
            }

            $offerPolicy = (string) ($offer->rule_config['stacking_policy'] ?? 'stack_different_items');
            if ($appliedOffers !== [] && ($hasExclusiveApplied || $offerPolicy === 'exclusive_order' || ! $offer->allow_with_other_offers)) {
                $promoResult['notices'][] = [
                    'offer_id' => $offer->id,
                    'offer_name' => $offer->localized('name'),
                    'reason' => 'stacking_blocked_by_other_offer',
                ];

                continue;
            }

            $qualifiedSpendOffers[] = $offer;
        }

        // If multiple spend offers qualify and cannot stack, pick selected or first highest-threshold one
        if (count($qualifiedSpendOffers) > 1) {
            $nonStacking = collect($qualifiedSpendOffers)->contains(fn (PromotionalOffer $o) => ! $o->allow_with_other_offers);
            if ($nonStacking) {
                $chosen = collect($qualifiedSpendOffers)->first(fn (PromotionalOffer $o) => in_array($o->id, $selectedOfferIds, true));
                $qualifiedSpendOffers = [$chosen ?? collect($qualifiedSpendOffers)->sortByDesc(fn (PromotionalOffer $o) => (int) ($o->rule_config['spend_threshold_agorot'] ?? 0))->first()];
            }
        }

        foreach ($qualifiedSpendOffers as $offer) {
            $eval = [
                'applications' => 1,
                'discount_agorot' => 0,
                'claimed_slot_ids' => [],
                'slot_discounts' => [],
                'claimed_slots' => [],
            ];

            $giftResolution = $this->resolveGiftsForOffer(
                $offer,
                $eval,
                $giftSelections[$offer->id] ?? [],
                $audience,
                $at,
                $allocatedStock
            );

            if (! empty($giftResolution['prompt'])) {
                $promoResult['gift_prompts'][] = $giftResolution['prompt'];
            }

            if (! empty($giftResolution['blocking_issue'])) {
                $promoResult['blocking_issues'][] = $giftResolution['blocking_issue'];
                if ($giftResolution['abort_offer'] ?? false) {
                    continue;
                }
            }

            $resolvedGifts = $giftResolution['gifts'] ?? [];
            $totalGiftQty = 0;
            foreach ($resolvedGifts as $g) {
                $promoResult['gift_lines'][] = $g;
                $totalGiftQty += (int) $g['quantity'];
            }

            $promoResult['applied_offers'][] = [
                'offer_id' => $offer->id,
                'offer_version' => $offer->version,
                'name' => $offer->localized('name'),
                'name_ar' => $offer->name_ar,
                'name_en' => $offer->name_en,
                'name_he' => $offer->name_he,
                'offer_type' => $offer->offer_type,
                'offer_type_label' => __('promotional_offers.types.'.$offer->offer_type),
                'rule_config' => $offer->rule_config,
                'applications' => 1,
                'discount_agorot' => 0,
                'allow_with_coupons' => (bool) $offer->allow_with_coupons,
                'allow_with_other_offers' => (bool) $offer->allow_with_other_offers,
                'net_spend_agorot' => $netMerchandiseAfterDiscountsAgorot,
                'gift_quantity' => $totalGiftQty,
                'gifts' => array_map(fn (array $g) => [
                    'variant_id' => $g['variant_id'],
                    'product_id' => $g['product_id'],
                    'quantity' => $g['quantity'],
                    'unit_value_agorot' => $g['promotional_unit_price_agorot'],
                ], $resolvedGifts),
                'qualifying_items' => [],
            ];

            $progress[] = [
                'offer_id' => $offer->id,
                'offer_name' => $offer->localized('name'),
                'threshold_agorot' => (int) ($offer->rule_config['spend_threshold_agorot'] ?? 0),
                'current_agorot' => $netMerchandiseAfterDiscountsAgorot,
                'remaining_agorot' => 0,
                'qualified' => true,
            ];
        }

        $promoResult['allocated_stock'] = $allocatedStock;
        $promoResult['spend_threshold_progress'] = $progress;

        return $promoResult;
    }

    /**
     * Atomically reserve applied promotional offers inside an order transaction.
     *
     * @param  array<int, array<string, mixed>>  $appliedOffers
     * @param  array<int, array<string, mixed>>  $allQuotedLines
     * @param  array<int, array<string, mixed>>  $giftLines
     * @return Collection<int, PromotionalOfferReservation>
     */
    public function reserveForOrder(
        Order $order,
        array $appliedOffers,
        array $allQuotedLines,
        array $giftLines,
        ?User $account,
        ?string $phoneNormalized,
        ?CarbonInterface $at = null
    ): Collection {
        $at ??= now();

        if ($appliedOffers === []) {
            return collect();
        }

        // Lock all involved variants (purchased + gift) in sorted ID order to re-verify stock atomically.
        $variantNeed = [];
        foreach ($allQuotedLines as $line) {
            $vid = (int) $line['variant_id'];
            $variantNeed[$vid] = ($variantNeed[$vid] ?? 0) + (int) $line['quantity'];
        }
        foreach ($giftLines as $gLine) {
            $vid = (int) $gLine['variant_id'];
            $variantNeed[$vid] = ($variantNeed[$vid] ?? 0) + (int) $gLine['quantity'];
        }

        if ($variantNeed !== []) {
            $variantIds = array_keys($variantNeed);
            sort($variantIds);
            $lockedVariants = ProductVariant::query()
                ->with('product')
                ->whereIn('id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($variantNeed as $vid => $neededQty) {
                $v = $lockedVariants->get($vid);
                if ($v === null || ! $v->is_active || $v->product === null || ! $v->product->isPublishedNow() || $v->product->is_coming_soon || $v->stock_quantity < $neededQty) {
                    throw ValidationException::withMessages([
                        'lines' => __('promotional_offers.cart.stock_changed'),
                    ]);
                }
            }
        }

        $offerIds = collect($appliedOffers)->pluck('offer_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $lockedOffers = PromotionalOffer::query()
            ->whereIn('id', $offerIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($lockedOffers->count() !== count($offerIds)) {
            throw ValidationException::withMessages([
                'promotional_offers' => __('promotional_offers.cart.offer_no_longer_available'),
            ]);
        }

        $reservations = collect();
        $phoneNormalized = PhoneNumber::normalize($phoneNormalized);
        $accountId = ($account !== null && in_array($account->account_type, ['merchant', 'customer'], true) && $account->active)
            ? $account->id
            : null;

        foreach ($appliedOffers as $applied) {
            $offerId = (int) $applied['offer_id'];
            /** @var PromotionalOffer $offer */
            $offer = $lockedOffers->get($offerId);

            $existing = PromotionalOfferReservation::query()
                ->where('promotional_offer_id', $offerId)
                ->where('order_reference', $order->order_number)
                ->first();
            if ($existing !== null) {
                $reservations->push($existing);

                continue;
            }

            if (! $offer->isEligibleForAudience($order->customer_audience, $at)) {
                throw ValidationException::withMessages([
                    'promotional_offers' => __('promotional_offers.cart.offer_no_longer_available'),
                ]);
            }

            if (isset($applied['offer_version']) && (int) $applied['offer_version'] !== $offer->version) {
                throw ValidationException::withMessages([
                    'promotional_offers' => __('promotional_offers.cart.offer_terms_changed'),
                ]);
            }

            $usesNeeded = max(1, (int) ($applied['applications'] ?? 1));

            $activeRows = PromotionalOfferReservation::query()
                ->where('promotional_offer_id', $offerId)
                ->whereIn('state', ['reserved', 'consumed'])
                ->lockForUpdate()
                ->get(['id', 'account_id', 'phone_normalized', 'uses_count']);

            $activeTotal = (int) $activeRows->sum('uses_count');
            if ($offer->max_total_uses !== null && ($activeTotal + $usesNeeded) > $offer->max_total_uses) {
                throw ValidationException::withMessages([
                    'promotional_offers' => __('promotional_offers.cart.usage_limit_reached', ['offer' => $offer->localized('name')]),
                ]);
            }

            if ($offer->max_uses_per_customer !== null) {
                if ($accountId !== null) {
                    $customerUsed = (int) $activeRows->where('account_id', $accountId)->sum('uses_count');
                } elseif ($phoneNormalized !== null) {
                    $customerUsed = (int) $activeRows->where('phone_normalized', $phoneNormalized)->sum('uses_count');
                } else {
                    throw ValidationException::withMessages([
                        'phone' => __('promotional_offers.cart.phone_required_for_limit'),
                    ]);
                }

                if (($customerUsed + $usesNeeded) > $offer->max_uses_per_customer) {
                    throw ValidationException::withMessages([
                        'promotional_offers' => __('promotional_offers.cart.customer_limit_reached', ['offer' => $offer->localized('name')]),
                    ]);
                }
            }

            $snapshot = [
                'offer_id' => $offer->id,
                'offer_version' => $offer->version,
                'name_ar' => $offer->name_ar,
                'name_en' => $offer->name_en,
                'name_he' => $offer->name_he,
                'audience' => $offer->audience,
                'offer_type' => $offer->offer_type,
                'qualifying_scope' => $offer->qualifying_scope,
                'rule_config' => $offer->rule_config,
                'allow_with_coupons' => $offer->allow_with_coupons,
                'applications' => $usesNeeded,
                'discount_agorot' => (int) ($applied['discount_agorot'] ?? 0),
                'gift_quantity' => (int) ($applied['gift_quantity'] ?? 0),
                'gifts' => $applied['gifts'] ?? [],
                'qualifying_items' => $applied['qualifying_items'] ?? [],
                'reserved_at' => $at->toIso8601String(),
                'state_history' => [
                    ['state' => 'reserved', 'at' => $at->toIso8601String()],
                ],
            ];

            $reservation = PromotionalOfferReservation::create([
                'promotional_offer_id' => $offer->id,
                'order_id' => $order->id,
                'order_reference' => $order->order_number,
                'audience' => $order->customer_audience,
                'account_id' => $accountId,
                'phone_normalized' => $phoneNormalized,
                'uses_count' => $usesNeeded,
                'discount_agorot' => (int) ($applied['discount_agorot'] ?? 0),
                'gift_quantity' => (int) ($applied['gift_quantity'] ?? 0),
                'state' => 'reserved',
                'snapshot' => $snapshot,
                'reserved_at' => $at,
            ]);

            PromotionalOfferReservationAudit::create([
                'promotional_offer_id' => $offer->id,
                'reservation_id' => $reservation->id,
                'actor_id' => $account?->id,
                'action' => 'reservation_created',
                'changes' => [
                    'order_reference' => $order->order_number,
                    'uses_count' => $usesNeeded,
                    'state' => 'reserved',
                ],
                'created_at' => $at,
            ]);

            $reservations->push($reservation);
        }

        return $reservations;
    }

    public function consumeForOrder(Order $order, bool $fullyPaid, bool $delivered, ?User $actor = null): void
    {
        if (! $fullyPaid || ! $delivered || ! RequestSchema::hasTable('promotional_offer_reservations')) {
            return;
        }

        $reservations = PromotionalOfferReservation::query()
            ->where('order_reference', $order->order_number)
            ->where('state', 'reserved')
            ->get();

        foreach ($reservations as $reservation) {
            DB::transaction(function () use ($reservation, $actor): void {
                /** @var PromotionalOfferReservation $locked */
                $locked = PromotionalOfferReservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
                if ($locked->state !== 'reserved') {
                    return;
                }
                $at = now();
                $locked->update([
                    'state' => 'consumed',
                    'consumed_at' => $at,
                    'snapshot' => $this->appendStateHistory($locked->snapshot ?? [], 'consumed', $at),
                ]);
                $this->auditReservation($locked, $actor, 'reservation_consumed', ['state' => 'consumed']);
            });
        }
    }

    public function returnToReservedForOrder(Order $order, ?User $actor = null): void
    {
        if (! RequestSchema::hasTable('promotional_offer_reservations')) {
            return;
        }

        $reservations = PromotionalOfferReservation::query()
            ->where('order_reference', $order->order_number)
            ->where('state', 'consumed')
            ->get();

        foreach ($reservations as $reservation) {
            DB::transaction(function () use ($reservation, $actor): void {
                /** @var PromotionalOfferReservation $locked */
                $locked = PromotionalOfferReservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
                if ($locked->state !== 'consumed') {
                    return;
                }
                $at = now();
                $locked->update([
                    'state' => 'reserved',
                    'consumed_at' => null,
                    'snapshot' => $this->appendStateHistory($locked->snapshot ?? [], 'reserved', $at),
                ]);
                $this->auditReservation($locked, $actor, 'reservation_returned_to_reserved', ['state' => 'reserved']);
            });
        }
    }

    public function releaseForOrder(Order $order, string $reason, ?User $actor = null): void
    {
        if (! RequestSchema::hasTable('promotional_offer_reservations')) {
            return;
        }

        $reservations = PromotionalOfferReservation::query()
            ->where('order_reference', $order->order_number)
            ->whereIn('state', ['reserved', 'consumed'])
            ->get();

        foreach ($reservations as $reservation) {
            DB::transaction(function () use ($reservation, $reason, $actor): void {
                /** @var PromotionalOfferReservation $locked */
                $locked = PromotionalOfferReservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
                if ($locked->state === 'released') {
                    return;
                }
                $at = now();
                $snapshot = $locked->snapshot ?? [];
                if ($locked->state === 'consumed') {
                    $snapshot = $this->appendStateHistory($snapshot, 'reserved', $at);
                }
                $snapshot = $this->appendStateHistory($snapshot, 'released', $at);
                $locked->update([
                    'state' => 'released',
                    'consumed_at' => null,
                    'released_at' => $at,
                    'release_reason' => mb_substr($reason, 0, 255),
                    'snapshot' => $snapshot,
                ]);
                $this->auditReservation($locked, $actor, 'reservation_released', [
                    'state' => 'released',
                    'reason' => $reason,
                ]);
            });
        }
    }

    /**
     * Reconcile historical promotional offers & gifts on an edited order (within caller's locked order transaction).
     * Never grants new benefits from expired/modified offers; scales down or releases historical offers if quantities drop below requirements.
     *
     * @param  Collection<int, ProductVariant>  $lockedVariants
     * @return array<int, array<string, mixed>>
     */
    public function reconcileOrderAfterLineEdit(
        Order $order,
        User $actor,
        bool $isConfirmed,
        Collection $lockedVariants,
        array $restorationQuantities = [],
        array $discrepancyReasons = []
    ): array {
        $historicalOffers = $order->promotional_offers_snapshot ?? [];
        if ($historicalOffers === []) {
            return [];
        }

        $standardItems = $order->items()->where('line_type', 'standard')->orderBy('id')->lockForUpdate()->get()->keyBy('variant_id');
        $giftItems = $order->items()->where('line_type', 'gift')->orderBy('id')->lockForUpdate()->get();
        $reservations = RequestSchema::hasTable('promotional_offer_reservations')
            ? PromotionalOfferReservation::query()
                ->where('order_reference', $order->order_number)
                ->whereIn('state', ['reserved', 'consumed'])
                ->lockForUpdate()
                ->get()
                ->keyBy('promotional_offer_id')
            : collect();

        // Reset promotional discounts on standard items before re-applying surviving historical offers
        $linePromoDiscounts = [];
        $linePromoIds = [];
        $linePromoSnapshots = [];
        foreach ($standardItems as $vid => $item) {
            $linePromoDiscounts[$vid] = 0;
            $linePromoIds[$vid] = null;
            $linePromoSnapshots[$vid] = null;
        }

        $survivingSnapshots = [];
        $impacts = [];

        foreach ($historicalOffers as $hist) {
            $offerId = (int) ($hist['offer_id'] ?? 0);
            $offerType = (string) ($hist['offer_type'] ?? '');
            $oldApplications = max(1, (int) ($hist['applications'] ?? 1));
            $rule = $hist['rule_config'] ?? [];
            $qualifyingItems = $hist['qualifying_items'] ?? [];

            // Determine how many historical repetitions are still satisfied by non-manual surviving standard items
            $newApplications = 0;

            if ($offerType === 'fixed_price_bundle') {
                // Check historical qualifying_items ratios per application
                $possible = $oldApplications;
                foreach ($qualifyingItems as $qEntry) {
                    $vid = (int) $qEntry['variant_id'];
                    $perAppQty = max(1, intdiv((int) $qEntry['quantity'], $oldApplications));
                    $currentItem = $standardItems->get($vid);
                    $availQty = ($currentItem !== null && ! $currentItem->is_manual_price) ? $currentItem->quantity : 0;
                    $possible = min($possible, intdiv($availQty, $perAppQty));
                }
                $newApplications = max(0, $possible);
            } elseif ($offerType === 'quantity_fixed_price') {
                $reqQty = max(2, (int) ($rule['required_quantity'] ?? 2));
                $availTotal = 0;
                foreach ($qualifyingItems as $qEntry) {
                    $vid = (int) $qEntry['variant_id'];
                    $currentItem = $standardItems->get($vid);
                    if ($currentItem !== null && ! $currentItem->is_manual_price) {
                        $availTotal += min($currentItem->quantity, (int) $qEntry['quantity']);
                    }
                }
                $newApplications = min($oldApplications, intdiv($availTotal, $reqQty));
            } elseif ($offerType === 'buy_x_get_y_gift') {
                $buyQty = max(1, (int) ($rule['buy_quantity'] ?? 1));
                $grouping = (string) ($rule['qualifying_grouping'] ?? 'any_matching');
                if ($grouping === 'per_variant') {
                    $apps = 0;
                    foreach ($qualifyingItems as $qEntry) {
                        $vid = (int) $qEntry['variant_id'];
                        $currentItem = $standardItems->get($vid);
                        if ($currentItem !== null && ! $currentItem->is_manual_price) {
                            $apps += intdiv(min($currentItem->quantity, (int) $qEntry['quantity']), $buyQty);
                        }
                    }
                    $newApplications = min($oldApplications, $apps);
                } else {
                    $availTotal = 0;
                    foreach ($qualifyingItems as $qEntry) {
                        $vid = (int) $qEntry['variant_id'];
                        $currentItem = $standardItems->get($vid);
                        if ($currentItem !== null && ! $currentItem->is_manual_price) {
                            $availTotal += min($currentItem->quantity, (int) $qEntry['quantity']);
                        }
                    }
                    $newApplications = min($oldApplications, intdiv($availTotal, $buyQty));
                }
            } elseif ($offerType === 'spend_threshold_gift') {
                $threshold = max(1, (int) ($rule['spend_threshold_agorot'] ?? 0));
                $remainingMerchandise = $standardItems->sum(fn (OrderItem $i) => (int) $i->line_subtotal_agorot);
                $netRemaining = max(0, $remainingMerchandise - (int) $order->merchandise_coupon_discount_agorot);
                $newApplications = $netRemaining >= $threshold ? 1 : 0;
            }

            if ($newApplications <= 0) {
                // Offer broken completely: remove its gift items (restoring confirmed stock) and release its reservation!
                foreach ($giftItems->where('promotional_offer_id', $offerId) as $gItem) {
                    $this->removeOrReduceGiftItem($order, $actor, $gItem, 0, $isConfirmed, $lockedVariants, $restorationQuantities, $discrepancyReasons);
                }

                $res = $reservations->get($offerId);
                if ($res !== null) {
                    $at = now();
                    $snap = $res->snapshot ?? [];
                    if ($res->state === 'consumed') {
                        $snap = $this->appendStateHistory($snap, 'reserved', $at);
                    }
                    $snap = $this->appendStateHistory($snap, 'released', $at);
                    $res->update([
                        'state' => 'released',
                        'consumed_at' => null,
                        'released_at' => $at,
                        'release_reason' => 'Order edit invalidated promotional offer eligibility',
                        'snapshot' => $snap,
                    ]);
                    $this->auditReservation($res, $actor, 'reservation_released', [
                        'state' => 'released',
                        'reason' => 'Order edit invalidated promotional offer eligibility',
                    ]);
                }

                $impacts[] = [
                    'offer_id' => $offerId,
                    'offer_name' => $hist['name_'.app()->getLocale()] ?? $hist['name_ar'] ?? '',
                    'status' => 'removed',
                    'previous_applications' => $oldApplications,
                    'new_applications' => 0,
                ];

                continue;
            }

            // Offer survives (either unchanged or scaled down from oldApplications to newApplications)
            $newDiscountTotal = 0;
            $newQualifyingItems = [];

            if (in_array($offerType, ['quantity_fixed_price', 'fixed_price_bundle'], true)) {
                $targetFixedPerApp = $offerType === 'quantity_fixed_price'
                    ? (int) ($rule['fixed_total_price_agorot'] ?? 0)
                    : (int) ($rule['bundle_price_agorot'] ?? 0);
                $targetFixedTotal = $targetFixedPerApp * $newApplications;

                $unitsToClaim = $offerType === 'quantity_fixed_price'
                    ? max(2, (int) ($rule['required_quantity'] ?? 2)) * $newApplications
                    : 0;

                $participating = [];
                $subtotalSum = 0;
                foreach ($qualifyingItems as $qEntry) {
                    $vid = (int) $qEntry['variant_id'];
                    $currentItem = $standardItems->get($vid);
                    if ($currentItem === null || $currentItem->is_manual_price) {
                        continue;
                    }
                    if ($offerType === 'fixed_price_bundle') {
                        $perAppQty = max(1, intdiv((int) $qEntry['quantity'], $oldApplications));
                        $take = $perAppQty * $newApplications;
                    } else {
                        $take = min($unitsToClaim, $currentItem->quantity, (int) $qEntry['quantity']);
                        $unitsToClaim -= $take;
                    }
                    if ($take > 0) {
                        $sub = $currentItem->final_unit_price_agorot * $take;
                        $participating[] = ['variant_id' => $vid, 'quantity' => $take, 'subtotal' => $sub];
                        $subtotalSum += $sub;
                    }
                }

                $newDiscountTotal = max(0, $subtotalSum - $targetFixedTotal);
                $remDisc = $newDiscountTotal;
                $remSub = $subtotalSum;

                foreach ($participating as $idx => $part) {
                    $isLast = $idx === count($participating) - 1;
                    $d = ($remSub > 0)
                        ? ($isLast ? $remDisc : intdiv($remDisc * $part['subtotal'], $remSub))
                        : 0;
                    $d = min($remDisc, $part['subtotal'], max(0, $d));
                    $remDisc -= $d;
                    $remSub -= $part['subtotal'];

                    $vid = $part['variant_id'];
                    $linePromoDiscounts[$vid] = ($linePromoDiscounts[$vid] ?? 0) + $d;
                    $linePromoIds[$vid] = $offerId;
                    $linePromoSnapshots[$vid] = [
                        'offer_id' => $offerId,
                        'offer_type' => $offerType,
                        'qualifying_quantity' => $part['quantity'],
                        'discount_agorot' => $d,
                        'allow_with_coupons' => (bool) ($hist['allow_with_coupons'] ?? false),
                    ];
                    $newQualifyingItems[] = ['variant_id' => $vid, 'quantity' => $part['quantity'], 'discount_agorot' => $d];
                }
            } elseif ($offerType === 'buy_x_get_y_gift') {
                $buyQtyTotal = max(1, (int) ($rule['buy_quantity'] ?? 1)) * $newApplications;
                $remToClaim = $buyQtyTotal;
                foreach ($qualifyingItems as $qEntry) {
                    $vid = (int) $qEntry['variant_id'];
                    $currentItem = $standardItems->get($vid);
                    if ($currentItem === null || $currentItem->is_manual_price || $remToClaim <= 0) {
                        continue;
                    }
                    $take = min($remToClaim, $currentItem->quantity, (int) $qEntry['quantity']);
                    $remToClaim -= $take;
                    if ($take > 0) {
                        $linePromoIds[$vid] = $offerId;
                        $linePromoSnapshots[$vid] = [
                            'offer_id' => $offerId,
                            'offer_type' => $offerType,
                            'qualifying_quantity' => $take,
                            'discount_agorot' => 0,
                            'allow_with_coupons' => (bool) ($hist['allow_with_coupons'] ?? false),
                        ];
                        $newQualifyingItems[] = ['variant_id' => $vid, 'quantity' => $take, 'discount_agorot' => 0];
                    }
                }

                // Scale gift items if applications decreased
                if ($newApplications < $oldApplications) {
                    $allowedGiftTotal = max(1, (int) ($rule['gift_quantity'] ?? 1)) * $newApplications;
                    $remGift = $allowedGiftTotal;
                    foreach ($giftItems->where('promotional_offer_id', $offerId) as $gItem) {
                        $keep = min($remGift, $gItem->quantity);
                        $remGift -= $keep;
                        $this->removeOrReduceGiftItem($order, $actor, $gItem, $keep, $isConfirmed, $lockedVariants, $restorationQuantities, $discrepancyReasons);
                    }
                }
            }

            // Update reservation uses_count & discount if scaled down
            $res = $reservations->get($offerId);
            if ($res !== null && $newApplications !== $oldApplications) {
                $newGiftQty = $offerType === 'buy_x_get_y_gift'
                    ? max(1, (int) ($rule['gift_quantity'] ?? 1)) * $newApplications
                    : 0;
                $res->update([
                    'uses_count' => $newApplications,
                    'discount_agorot' => $newDiscountTotal,
                    'gift_quantity' => $newGiftQty,
                ]);
                $this->auditReservation($res, $actor, 'reservation_scaled_on_edit', [
                    'previous_uses' => $oldApplications,
                    'new_uses' => $newApplications,
                ]);

                $impacts[] = [
                    'offer_id' => $offerId,
                    'offer_name' => $hist['name_'.app()->getLocale()] ?? $hist['name_ar'] ?? '',
                    'status' => 'reduced',
                    'previous_applications' => $oldApplications,
                    'new_applications' => $newApplications,
                ];
            }

            $hist['applications'] = $newApplications;
            $hist['discount_agorot'] = $newDiscountTotal;
            $hist['qualifying_items'] = $newQualifyingItems;
            $survivingSnapshots[] = $hist;
        }

        // Persist updated standard item promotional discounts and subtotals
        foreach ($standardItems as $vid => $item) {
            $promoDisc = $linePromoDiscounts[$vid] ?? 0;
            $baseSubtotal = $item->final_unit_price_agorot * $item->quantity;
            $newSubtotal = max(0, $baseSubtotal - $promoDisc);
            $item->update([
                'promotional_offer_id' => $linePromoIds[$vid],
                'promotional_offer_discount_agorot' => $promoDisc,
                'promotional_offer_snapshot' => $linePromoSnapshots[$vid],
                'line_subtotal_agorot' => $newSubtotal,
                'final_line_total_agorot' => max(0, $newSubtotal - $item->coupon_discount_agorot),
            ]);
        }

        $totalPromoDiscount = array_sum($linePromoDiscounts);
        $order->update([
            'promotional_offer_discount_agorot' => $totalPromoDiscount,
            'promotional_offers_snapshot' => $survivingSnapshots !== [] ? $survivingSnapshots : null,
        ]);

        return $impacts;
    }

    private function removeOrReduceGiftItem(
        Order $order,
        User $actor,
        OrderItem $giftItem,
        int $newQty,
        bool $isConfirmed,
        Collection $lockedVariants,
        array $restorationQuantities,
        array $discrepancyReasons
    ): void {
        $oldConfirmed = $giftItem->confirmed_quantity;
        $targetConfirmed = min($oldConfirmed, $newQty);
        $restoreDelta = max(0, $oldConfirmed - $targetConfirmed);

        if ($isConfirmed && $restoreDelta > 0) {
            $key = $giftItem->id;
            $actualRestore = array_key_exists($key, $restorationQuantities)
                ? (int) $restorationQuantities[$key]
                : $restoreDelta;

            if ($actualRestore < 0 || $actualRestore > $restoreDelta) {
                throw ValidationException::withMessages([
                    "restoration_quantities.{$key}" => __('order.workflow.invalid_restoration_quantity', ['max' => $restoreDelta]),
                ]);
            }

            if ($actualRestore > 0) {
                $variant = $lockedVariants->get($giftItem->variant_id)
                    ?? ProductVariant::withTrashed()->whereKey($giftItem->variant_id)->lockForUpdate()->first();
                if ($variant !== null) {
                    $this->inventory->restoreForOrder(
                        $actor,
                        $variant,
                        $actualRestore,
                        "Order {$order->order_number} gift restoration on offer invalidation",
                        "order:{$order->id}:edit-gift-restore:v{$order->version}:item:{$giftItem->id}",
                        $order->id,
                        $giftItem->id,
                        'order_decrease_restoration'
                    );
                }
            }
        }

        if ($newQty <= 0) {
            $giftItem->delete();
        } else {
            $giftItem->update([
                'quantity' => $newQty,
                'confirmed_quantity' => $isConfirmed ? $targetConfirmed : 0,
                'promotional_offer_discount_agorot' => $giftItem->promotional_unit_price_agorot * $newQty,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidateOffers
     * @return list<list<int>>
     */
    private function buildOverlapComponents(array $candidateOffers): array
    {
        $offerSlotSets = [];
        $exclusiveIds = [];
        foreach ($candidateOffers as $offerId => $entry) {
            $offerSlotSets[$offerId] = $entry['preview']['possible_slot_ids'];
            $policy = (string) ($entry['offer']->rule_config['stacking_policy'] ?? 'stack_different_items');
            if ($policy === 'exclusive_order' || ($entry['offer']->allow_with_other_offers === false && $policy === 'exclusive_order')) {
                $exclusiveIds[$offerId] = true;
            }
        }

        $visited = [];
        $components = [];

        foreach (array_keys($candidateOffers) as $startId) {
            if (isset($visited[$startId])) {
                continue;
            }
            $queue = [$startId];
            $visited[$startId] = true;
            $component = [];

            while ($queue !== []) {
                $curr = array_shift($queue);
                $component[] = $curr;

                foreach ($candidateOffers as $otherId => $_) {
                    if (isset($visited[$otherId])) {
                        continue;
                    }
                    $sharesSlots = array_intersect($offerSlotSets[$curr], $offerSlotSets[$otherId]) !== [];
                    $hasExclusive = isset($exclusiveIds[$curr]) || isset($exclusiveIds[$otherId]);
                    if ($sharesSlots || $hasExclusive) {
                        $visited[$otherId] = true;
                        $queue[] = $otherId;
                    }
                }
            }

            sort($component);
            $components[] = $component;
        }

        return $components;
    }

    /**
     * @param  list<int>  $offerIds
     * @param  array<int, array<string, mixed>>  $candidateOffers
     * @param  array<int, array<string, mixed>>  $slots
     * @param  list<int>  $selectedOfferIds
     * @param  array<int, list<array{variant_id:int, quantity:int}>>  $giftSelections
     * @param  array<int, int>  $allocatedStock
     * @param  array<int, bool>  $claimedSlots
     * @param  array<int, array<string, mixed>>  $slotAllocations
     * @param  array<int, array<string, mixed>>  $appliedOffers
     * @param  array<int, array<string, mixed>>  $giftLines
     * @param  array<int, array<string, mixed>>  $giftPrompts
     * @param  array<int, array<string, mixed>>  $competingGroups
     * @param  array<int, array<string, mixed>>  $blockingIssues
     */
    private function resolveComponent(
        array $offerIds,
        array $candidateOffers,
        array $slots,
        array $selectedOfferIds,
        array $giftSelections,
        string $audience,
        CarbonInterface $at,
        array &$allocatedStock,
        array &$claimedSlots,
        array &$slotAllocations,
        array &$appliedOffers,
        array &$giftLines,
        array &$giftPrompts,
        array &$competingGroups,
        array &$blockingIssues
    ): void {
        $availableSlots = array_values(array_filter($slots, fn (array $s) => ! isset($claimedSlots[$s['slot_id']])));
        if ($availableSlots === []) {
            return;
        }

        // Re-filter offers in this component that actually qualify on currently unclaimed slots
        $qualifyingHere = [];
        foreach ($offerIds as $oid) {
            $entry = $candidateOffers[$oid];
            $eval = $this->evaluateSingleOfferOnSlots($entry['offer'], $availableSlots, $entry['max_uses']);
            if ($eval !== null) {
                $qualifyingHere[$oid] = [
                    'offer' => $entry['offer'],
                    'max_uses' => $entry['max_uses'],
                    'eval' => $eval,
                ];
            }
        }

        if ($qualifyingHere === []) {
            return;
        }

        if (count($qualifyingHere) === 1) {
            $single = reset($qualifyingHere);
            $this->commitOfferEvaluation(
                $single['offer'],
                $single['eval'],
                $slots,
                $giftSelections,
                $audience,
                $at,
                $allocatedStock,
                $claimedSlots,
                $slotAllocations,
                $appliedOffers,
                $giftLines,
                $giftPrompts,
                $blockingIssues
            );

            return;
        }

        // Check if any two qualifying offers here actually intersect on unclaimed slots right now
        $subComponents = $this->buildOverlapComponents(array_map(fn ($q) => [
            'offer' => $q['offer'],
            'max_uses' => $q['max_uses'],
            'preview' => $q['eval'],
        ], $qualifyingHere));

        if (count($subComponents) > 1) {
            foreach ($subComponents as $sub) {
                $this->resolveComponent(
                    $sub,
                    $candidateOffers,
                    $slots,
                    $selectedOfferIds,
                    $giftSelections,
                    $audience,
                    $at,
                    $allocatedStock,
                    $claimedSlots,
                    $slotAllocations,
                    $appliedOffers,
                    $giftLines,
                    $giftPrompts,
                    $competingGroups,
                    $blockingIssues
                );
            }

            return;
        }

        $hasGiftOffer = collect($qualifyingHere)->contains(fn ($q) => $q['offer']->offer_type === 'buy_x_get_y_gift');

        if ($hasGiftOffer) {
            $chosen = array_values(array_intersect(array_keys($qualifyingHere), $selectedOfferIds));
            if (count($chosen) === 1) {
                $chosenId = $chosen[0];
                $chosenEntry = $qualifyingHere[$chosenId];
                $this->commitOfferEvaluation(
                    $chosenEntry['offer'],
                    $chosenEntry['eval'],
                    $slots,
                    $giftSelections,
                    $audience,
                    $at,
                    $allocatedStock,
                    $claimedSlots,
                    $slotAllocations,
                    $appliedOffers,
                    $giftLines,
                    $giftPrompts,
                    $blockingIssues
                );

                // Re-evaluate remaining offers on any leftover unclaimed slots
                $remainingIds = array_values(array_diff(array_keys($qualifyingHere), [$chosenId]));
                if ($remainingIds !== []) {
                    $this->resolveComponent(
                        $remainingIds,
                        $candidateOffers,
                        $slots,
                        $selectedOfferIds,
                        $giftSelections,
                        $audience,
                        $at,
                        $allocatedStock,
                        $claimedSlots,
                        $slotAllocations,
                        $appliedOffers,
                        $giftLines,
                        $giftPrompts,
                        $competingGroups,
                        $blockingIssues
                    );
                }

                return;
            }

            // Customer decision required between competing offers involving a gift!
            $optionsList = [];
            foreach ($qualifyingHere as $oid => $q) {
                /** @var PromotionalOffer $o */
                $o = $q['offer'];
                $optionsList[] = [
                    'offer_id' => $o->id,
                    'name' => $o->localized('name'),
                    'offer_type' => $o->offer_type,
                    'offer_type_label' => __('promotional_offers.types.'.$o->offer_type),
                    'discount_agorot' => (int) ($q['eval']['discount_agorot'] ?? 0),
                    'gift_quantity' => $o->offer_type === 'buy_x_get_y_gift'
                        ? (int) $o->ruleValue('gift_quantity', 1) * (int) $q['eval']['applications']
                        : 0,
                ];
            }

            $groupKey = implode('-', array_keys($qualifyingHere));
            $competingGroups[] = [
                'group_key' => $groupKey,
                'offers' => $optionsList,
            ];
            $blockingIssues[] = [
                'type' => 'competing_offers_decision_required',
                'group_key' => $groupKey,
                'message' => __('promotional_offers.cart.competing_gift_decision_required'),
            ];

            return;
        }

        // All competing offers in this component are price-only: pick highest savings, tie-breaking by older offer ID!
        $bestPlan = $this->findBestPriceOfferPlan($qualifyingHere, $availableSlots);
        foreach ($bestPlan as $step) {
            $this->commitOfferEvaluation(
                $step['offer'],
                $step['eval'],
                $slots,
                $giftSelections,
                $audience,
                $at,
                $allocatedStock,
                $claimedSlots,
                $slotAllocations,
                $appliedOffers,
                $giftLines,
                $giftPrompts,
                $blockingIssues
            );
        }
    }

    /**
     * Find the sequence of price-only offers maximizing total customer savings (tie-break: smallest offer IDs).
     *
     * @param  array<int, array<string, mixed>>  $qualifyingHere
     * @param  array<int, array<string, mixed>>  $availableSlots
     * @return list<array{offer: PromotionalOffer, eval: array<string, mixed>}>
     */
    private function findBestPriceOfferPlan(array $qualifyingHere, array $availableSlots): array
    {
        $offerIds = array_keys($qualifyingHere);
        sort($offerIds);

        // Exact branching search over offer orderings (capped at depth 6 for safety; greedy fallback beyond)
        $bestSavings = -1;
        $bestTieKey = '';
        $bestSteps = [];

        $search = function (array $remainingOfferIds, array $remSlots, array $steps, int $savings, array $usedIds) use (
            &$search,
            $qualifyingHere,
            &$bestSavings,
            &$bestTieKey,
            &$bestSteps
        ): void {
            $progressed = false;
            foreach ($remainingOfferIds as $idx => $oid) {
                $entry = $qualifyingHere[$oid];
                $eval = $this->evaluateSingleOfferOnSlots($entry['offer'], $remSlots, $entry['max_uses']);
                if ($eval === null || $eval['discount_agorot'] <= 0) {
                    continue;
                }
                $progressed = true;
                $claimedSet = array_flip($eval['claimed_slot_ids']);
                $nextSlots = array_values(array_filter($remSlots, fn (array $s) => ! isset($claimedSet[$s['slot_id']])));
                $nextIds = $remainingOfferIds;
                unset($nextIds[$idx]);

                if (count($steps) < 5) {
                    $search(
                        array_values($nextIds),
                        $nextSlots,
                        [...$steps, ['offer' => $entry['offer'], 'eval' => $eval]],
                        $savings + $eval['discount_agorot'],
                        [...$usedIds, $oid]
                    );
                } else {
                    $totalS = $savings + $eval['discount_agorot'];
                    $tie = implode(',', [...$usedIds, $oid]);
                    if ($totalS > $bestSavings || ($totalS === $bestSavings && ($bestTieKey === '' || strcmp($tie, $bestTieKey) < 0))) {
                        $bestSavings = $totalS;
                        $bestTieKey = $tie;
                        $bestSteps = [...$steps, ['offer' => $entry['offer'], 'eval' => $eval]];
                    }
                }
            }

            if (! $progressed) {
                $tie = implode(',', $usedIds);
                if ($savings > $bestSavings || ($savings === $bestSavings && ($bestTieKey === '' || strcmp($tie, $bestTieKey) < 0))) {
                    $bestSavings = $savings;
                    $bestTieKey = $tie;
                    $bestSteps = $steps;
                }
            }
        };

        $search($offerIds, $availableSlots, [], 0, []);

        return $bestSteps;
    }

    /**
     * Evaluate a single offer on a set of available unit slots.
     *
     * @param  array<int, array<string, mixed>>  $availableSlots
     * @return array<string, mixed>|null
     */
    private function evaluateSingleOfferOnSlots(PromotionalOffer $offer, array $availableSlots, int $maxUses): ?array
    {
        if ($maxUses <= 0 || $availableSlots === []) {
            return null;
        }

        $type = $offer->offer_type;
        $rule = $offer->rule_config ?? [];

        if ($type === 'quantity_fixed_price') {
            $reqQty = max(2, (int) ($rule['required_quantity'] ?? 2));
            $fixedTotal = (int) ($rule['fixed_total_price_agorot'] ?? 0);

            $matching = array_values(array_filter(
                $availableSlots,
                fn (array $s) => $offer->matchesVariant($s['variant'], 'qualifying')
            ));

            if (count($matching) < $reqQty) {
                return null;
            }

            usort($matching, fn (array $a, array $b) => $b['unit_price_agorot'] <=> $a['unit_price_agorot'] ?: $a['slot_id'] <=> $b['slot_id']);

            $maxChunks = min($maxUses, intdiv(count($matching), $reqQty));
            $claimedIds = [];
            $slotDiscounts = [];
            $totalDiscount = 0;
            $applications = 0;

            for ($c = 0; $c < $maxChunks; $c++) {
                $chunk = array_slice($matching, $c * $reqQty, $reqQty);
                $chunkSub = array_sum(array_column($chunk, 'unit_price_agorot'));
                if ($chunkSub <= $fixedTotal) {
                    continue;
                }
                $chunkDisc = $chunkSub - $fixedTotal;
                $applications++;
                $totalDiscount += $chunkDisc;

                $this->distributeDiscountAcrossChunk($chunk, $chunkDisc, $slotDiscounts);
                foreach ($chunk as $s) {
                    $claimedIds[] = $s['slot_id'];
                }
            }

            if ($applications === 0) {
                return null;
            }

            return [
                'applications' => $applications,
                'discount_agorot' => $totalDiscount,
                'claimed_slot_ids' => $claimedIds,
                'possible_slot_ids' => array_column($matching, 'slot_id'),
                'slot_discounts' => $slotDiscounts,
            ];
        }

        if ($type === 'fixed_price_bundle') {
            $bundlePrice = (int) ($rule['bundle_price_agorot'] ?? 0);
            $bundleItems = $offer->bundleItems;
            if ($bundleItems->isEmpty()) {
                return null;
            }

            $possibleSlotIds = [];
            foreach ($availableSlots as $s) {
                if ($offer->matchesVariant($s['variant'], 'qualifying')) {
                    $possibleSlotIds[] = $s['slot_id'];
                }
            }

            $usedInBundle = [];
            $claimedIds = [];
            $slotDiscounts = [];
            $totalDiscount = 0;
            $applications = 0;

            for ($app = 0; $app < $maxUses; $app++) {
                $appSlots = [];
                $possible = true;

                // Match specific variant requirements first, then product requirements (picking highest priced available units)
                $orderedItems = $bundleItems->sortBy(fn ($item) => $item->item_type === 'variant' ? 0 : 1)->values();
                $tempUsed = $usedInBundle;

                foreach ($orderedItems as $bItem) {
                    $need = max(1, (int) $bItem->quantity);
                    $candidates = array_values(array_filter($availableSlots, function (array $s) use ($bItem, $tempUsed): bool {
                        if (isset($tempUsed[$s['slot_id']])) {
                            return false;
                        }
                        if ($bItem->item_type === 'variant') {
                            return $s['variant_id'] === (int) $bItem->variant_id;
                        }

                        return $s['product_id'] === (int) $bItem->product_id;
                    }));

                    if (count($candidates) < $need) {
                        $possible = false;
                        break;
                    }

                    usort($candidates, fn (array $a, array $b) => $b['unit_price_agorot'] <=> $a['unit_price_agorot'] ?: $a['slot_id'] <=> $b['slot_id']);
                    $picked = array_slice($candidates, 0, $need);
                    foreach ($picked as $pSlot) {
                        $tempUsed[$pSlot['slot_id']] = true;
                        $appSlots[] = $pSlot;
                    }
                }

                if (! $possible) {
                    break;
                }

                $bundleSubtotal = array_sum(array_column($appSlots, 'unit_price_agorot'));
                if ($bundleSubtotal <= $bundlePrice) {
                    break;
                }

                $usedInBundle = $tempUsed;
                $chunkDisc = $bundleSubtotal - $bundlePrice;
                $applications++;
                $totalDiscount += $chunkDisc;
                $this->distributeDiscountAcrossChunk($appSlots, $chunkDisc, $slotDiscounts);
                foreach ($appSlots as $s) {
                    $claimedIds[] = $s['slot_id'];
                }
            }

            if ($applications === 0) {
                return null;
            }

            return [
                'applications' => $applications,
                'discount_agorot' => $totalDiscount,
                'claimed_slot_ids' => $claimedIds,
                'possible_slot_ids' => $possibleSlotIds,
                'slot_discounts' => $slotDiscounts,
            ];
        }

        if ($type === 'buy_x_get_y_gift') {
            $buyQty = max(1, (int) ($rule['buy_quantity'] ?? 1));
            $grouping = (string) ($rule['qualifying_grouping'] ?? 'any_matching');
            $matching = array_values(array_filter(
                $availableSlots,
                fn (array $s) => $offer->matchesVariant($s['variant'], 'qualifying')
            ));

            if (count($matching) < $buyQty) {
                return null;
            }

            if ($grouping === 'per_variant') {
                $byVariant = [];
                foreach ($matching as $s) {
                    $byVariant[$s['variant_id']][] = $s;
                }

                $claimed = [];
                $slotDiscounts = [];
                $perVariantApps = [];
                $totalApps = 0;

                foreach ($byVariant as $vid => $vSlots) {
                    $remAllowed = $maxUses - $totalApps;
                    if ($remAllowed <= 0) {
                        break;
                    }
                    usort($vSlots, fn (array $a, array $b) => $b['unit_price_agorot'] <=> $a['unit_price_agorot'] ?: $a['slot_id'] <=> $b['slot_id']);
                    $vApps = min($remAllowed, intdiv(count($vSlots), $buyQty));
                    if ($vApps <= 0) {
                        continue;
                    }
                    $perVariantApps[(int) $vid] = $vApps;
                    $totalApps += $vApps;
                    $picked = array_slice($vSlots, 0, $vApps * $buyQty);
                    foreach ($picked as $s) {
                        $claimed[] = $s;
                        $slotDiscounts[$s['slot_id']] = 0;
                    }
                }

                if ($totalApps <= 0) {
                    return null;
                }

                return [
                    'applications' => $totalApps,
                    'discount_agorot' => 0,
                    'claimed_slot_ids' => array_column($claimed, 'slot_id'),
                    'possible_slot_ids' => array_column($matching, 'slot_id'),
                    'slot_discounts' => $slotDiscounts,
                    'claimed_slots' => $claimed,
                    'per_variant_applications' => $perVariantApps,
                ];
            }

            usort($matching, fn (array $a, array $b) => $b['unit_price_agorot'] <=> $a['unit_price_agorot'] ?: $a['slot_id'] <=> $b['slot_id']);
            $applications = min($maxUses, intdiv(count($matching), $buyQty));
            if ($applications <= 0) {
                return null;
            }

            $claimed = array_slice($matching, 0, $applications * $buyQty);
            $slotDiscounts = [];
            foreach ($claimed as $s) {
                $slotDiscounts[$s['slot_id']] = 0;
            }

            return [
                'applications' => $applications,
                'discount_agorot' => 0,
                'claimed_slot_ids' => array_column($claimed, 'slot_id'),
                'possible_slot_ids' => array_column($matching, 'slot_id'),
                'slot_discounts' => $slotDiscounts,
                'claimed_slots' => $claimed,
            ];
        }

        return null;
    }

    /**
     * Commit an offer's evaluation, resolving gifts (if any) and marking claimed slots.
     *
     * @param  array<string, mixed>  $eval
     * @param  array<int, array<string, mixed>>  $allSlots
     * @param  array<int, list<array{variant_id:int, quantity:int}>>  $giftSelections
     * @param  array<int, int>  $allocatedStock
     * @param  array<int, bool>  $claimedSlots
     * @param  array<int, array<string, mixed>>  $slotAllocations
     * @param  array<int, array<string, mixed>>  $appliedOffers
     * @param  array<int, array<string, mixed>>  $giftLines
     * @param  array<int, array<string, mixed>>  $giftPrompts
     * @param  array<int, array<string, mixed>>  $blockingIssues
     */
    private function commitOfferEvaluation(
        PromotionalOffer $offer,
        array $eval,
        array $allSlots,
        array $giftSelections,
        string $audience,
        CarbonInterface $at,
        array &$allocatedStock,
        array &$claimedSlots,
        array &$slotAllocations,
        array &$appliedOffers,
        array &$giftLines,
        array &$giftPrompts,
        array &$blockingIssues
    ): void {
        $resolvedGifts = [];
        $totalGiftQty = 0;

        if ($offer->offer_type === 'buy_x_get_y_gift') {
            $giftResolution = $this->resolveGiftsForOffer(
                $offer,
                $eval,
                $giftSelections[$offer->id] ?? [],
                $audience,
                $at,
                $allocatedStock
            );

            if (! empty($giftResolution['prompt'])) {
                $giftPrompts[] = $giftResolution['prompt'];
            }

            if (! empty($giftResolution['blocking_issue'])) {
                $blockingIssues[] = $giftResolution['blocking_issue'];
                if ($giftResolution['abort_offer'] ?? false) {
                    return;
                }
            }

            $resolvedGifts = $giftResolution['gifts'] ?? [];
            foreach ($resolvedGifts as $g) {
                $giftLines[] = $g;
                $totalGiftQty += (int) $g['quantity'];
            }
        }

        $qualifyingSummaryByVariant = [];
        $slotMap = collect($allSlots)->keyBy('slot_id');

        foreach ($eval['claimed_slot_ids'] as $slotId) {
            $disc = (int) ($eval['slot_discounts'][$slotId] ?? 0);
            $claimedSlots[$slotId] = true;
            $slotAllocations[$slotId] = [
                'offer_id' => $offer->id,
                'offer_name' => $offer->localized('name'),
                'offer_version' => $offer->version,
                'offer_type' => $offer->offer_type,
                'discount_agorot' => $disc,
                'allow_with_coupons' => (bool) $offer->allow_with_coupons,
            ];

            $slot = $slotMap->get($slotId);
            if ($slot !== null) {
                $vid = (int) $slot['variant_id'];
                if (! isset($qualifyingSummaryByVariant[$vid])) {
                    $qualifyingSummaryByVariant[$vid] = ['variant_id' => $vid, 'quantity' => 0, 'discount_agorot' => 0];
                }
                $qualifyingSummaryByVariant[$vid]['quantity']++;
                $qualifyingSummaryByVariant[$vid]['discount_agorot'] += $disc;
            }
        }

        $appliedOffers[] = [
            'offer_id' => $offer->id,
            'offer_version' => $offer->version,
            'name' => $offer->localized('name'),
            'name_ar' => $offer->name_ar,
            'name_en' => $offer->name_en,
            'name_he' => $offer->name_he,
            'offer_type' => $offer->offer_type,
            'offer_type_label' => __('promotional_offers.types.'.$offer->offer_type),
            'rule_config' => $offer->rule_config,
            'applications' => (int) $eval['applications'],
            'discount_agorot' => (int) $eval['discount_agorot'],
            'allow_with_coupons' => (bool) $offer->allow_with_coupons,
            'gift_quantity' => $totalGiftQty,
            'gifts' => array_map(fn (array $g) => [
                'variant_id' => $g['variant_id'],
                'product_id' => $g['product_id'],
                'quantity' => $g['quantity'],
                'unit_value_agorot' => $g['promotional_unit_price_agorot'],
            ], $resolvedGifts),
            'qualifying_items' => array_values($qualifyingSummaryByVariant),
        ];
    }

    /**
     * Resolve automatic or customer-chosen gift lines for a buy_x_get_y_gift offer.
     *
     * @param  array<string, mixed>  $eval
     * @param  list<array{variant_id:int, quantity:int}>  $submittedChoices
     * @param  array<int, int>  $allocatedStock
     * @return array<string, mixed>
     */
    private function resolveGiftsForOffer(
        PromotionalOffer $offer,
        array $eval,
        array $submittedChoices,
        string $audience,
        CarbonInterface $at,
        array &$allocatedStock
    ): array {
        $rule = $offer->rule_config ?? [];
        $applications = (int) $eval['applications'];
        $giftPerApp = max(1, (int) ($rule['gift_quantity'] ?? 1));
        $neededTotal = $applications * $giftPerApp;
        $mode = (string) ($rule['gift_selection_mode'] ?? 'automatic');
        $basis = (string) ($rule['gift_price_comparison_basis'] ?? 'original_price');
        $priority = (string) ($rule['gift_selection_priority'] ?? 'lowest_price');
        $minPrice = $offer->audience === 'both'
            ? ($rule[$audience.'_gift_min_price_agorot'] ?? $rule['gift_min_price_agorot'] ?? null)
            : ($rule['gift_min_price_agorot'] ?? null);
        $maxPrice = $offer->audience === 'both'
            ? ($rule[$audience.'_gift_max_price_agorot'] ?? $rule['gift_max_price_agorot'] ?? null)
            : ($rule['gift_max_price_agorot'] ?? null);
        $capAtBought = (bool) ($rule['gift_must_not_exceed_bought_price'] ?? false);

        $boughtCeiling = null;
        if ($capAtBought && ! empty($eval['claimed_slots'])) {
            $boughtPrices = array_map(
                fn (array $s) => $basis === 'after_product_discount' ? $s['unit_price_agorot'] : $s['original_unit_price_agorot'],
                $eval['claimed_slots']
            );
            $boughtCeiling = min($boughtPrices);
        }

        $candidates = $this->loadGiftCandidateVariants($offer, $audience, $at);
        $eligiblePool = [];

        foreach ($candidates as $variant) {
            if (! $offer->matchesVariant($variant, 'gift')) {
                continue;
            }
            $priced = $this->pricing->priceVariant($variant, $audience, $at);
            if (! empty($priced['wholesale_unavailable'])) {
                continue;
            }

            $comparisonPrice = $basis === 'after_product_discount'
                ? (int) $priced['final_price_agorot']
                : (int) $priced['original_price_agorot'];

            if ($minPrice !== null && $comparisonPrice < (int) $minPrice) {
                continue;
            }
            if ($maxPrice !== null && $comparisonPrice > (int) $maxPrice) {
                continue;
            }
            if ($boughtCeiling !== null && $comparisonPrice > $boughtCeiling) {
                continue;
            }

            $availStock = max(0, $variant->stock_quantity - ($allocatedStock[$variant->id] ?? 0));
            $eligiblePool[$variant->id] = [
                'variant' => $variant,
                'priced' => $priced,
                'comparison_price_agorot' => $comparisonPrice,
                'available_stock' => $availStock,
            ];
        }

        if (! empty($eval['per_variant_applications']) && ($rule['gift_source'] ?? 'same_as_qualifying') === 'same_as_qualifying') {
            $gifts = [];
            foreach ($eval['per_variant_applications'] as $vid => $vApps) {
                $needForVid = $vApps * $giftPerApp;
                if (! isset($eligiblePool[$vid]) || $eligiblePool[$vid]['available_stock'] < $needForVid) {
                    return [
                        'abort_offer' => true,
                        'blocking_issue' => [
                            'type' => 'gift_unavailable',
                            'offer_id' => $offer->id,
                            'offer_name' => $offer->localized('name'),
                            'message' => __('promotional_offers.cart.gift_out_of_stock', ['offer' => $offer->localized('name')]),
                        ],
                    ];
                }
                $entry = $eligiblePool[$vid];
                $allocatedStock[$vid] = ($allocatedStock[$vid] ?? 0) + $needForVid;
                $gifts[] = $this->formatGiftLine($offer, $entry['variant'], $entry['priced'], $needForVid);
            }

            return ['gifts' => $gifts];
        }

        $totalAvailableGiftStock = array_sum(array_column($eligiblePool, 'available_stock'));
        if ($totalAvailableGiftStock < $neededTotal) {
            return [
                'abort_offer' => true,
                'blocking_issue' => [
                    'type' => 'gift_unavailable',
                    'offer_id' => $offer->id,
                    'offer_name' => $offer->localized('name'),
                    'message' => __('promotional_offers.cart.gift_out_of_stock', ['offer' => $offer->localized('name')]),
                ],
            ];
        }

        if ($mode === 'automatic') {
            $inStockPool = array_values(array_filter($eligiblePool, fn (array $e) => $e['available_stock'] > 0));
            usort($inStockPool, function (array $a, array $b) use ($priority): int {
                $cmp = $priority === 'highest_price'
                    ? ($b['comparison_price_agorot'] <=> $a['comparison_price_agorot'])
                    : ($a['comparison_price_agorot'] <=> $b['comparison_price_agorot']);

                return $cmp !== 0 ? $cmp : ($a['variant']->id <=> $b['variant']->id);
            });

            $rem = $neededTotal;
            $gifts = [];
            foreach ($inStockPool as $entry) {
                if ($rem <= 0) {
                    break;
                }
                $take = min($rem, $entry['available_stock']);
                $rem -= $take;
                $v = $entry['variant'];
                $allocatedStock[$v->id] = ($allocatedStock[$v->id] ?? 0) + $take;
                $gifts[] = $this->formatGiftLine($offer, $v, $entry['priced'], $take);
            }

            return ['gifts' => $gifts];
        }

        // customer_choice mode
        $optionsForUi = [];
        foreach ($eligiblePool as $vid => $entry) {
            if ($entry['available_stock'] <= 0) {
                continue;
            }
            /** @var ProductVariant $v */
            $v = $entry['variant'];
            $optionsForUi[] = [
                'variant_id' => $v->id,
                'product_id' => $v->product_id,
                'product_name' => $v->product->localized('name'),
                'variant_name' => $v->localized('label'),
                'sku' => $v->sku,
                'image_url' => $v->product->images->first()?->url('card'),
                'available_stock' => $entry['available_stock'],
                'unit_value_agorot' => (int) $entry['priced']['final_price_agorot'],
            ];
        }

        $prompt = [
            'offer_id' => $offer->id,
            'offer_name' => $offer->localized('name'),
            'required_gift_quantity' => $neededTotal,
            'selected' => $submittedChoices,
            'options' => $optionsForUi,
        ];

        $chosenSum = 0;
        $validChoices = [];
        $choiceInvalid = false;

        foreach ($submittedChoices as $choice) {
            $vid = (int) $choice['variant_id'];
            $qty = (int) $choice['quantity'];
            if ($qty <= 0) {
                continue;
            }
            if (! isset($eligiblePool[$vid]) || $eligiblePool[$vid]['available_stock'] < $qty) {
                $choiceInvalid = true;
                break;
            }
            $chosenSum += $qty;
            $validChoices[] = ['entry' => $eligiblePool[$vid], 'quantity' => $qty];
        }

        if ($choiceInvalid) {
            return [
                'gifts' => [],
                'prompt' => $prompt,
                'blocking_issue' => [
                    'type' => 'gift_choice_unavailable',
                    'offer_id' => $offer->id,
                    'offer_name' => $offer->localized('name'),
                    'message' => __('promotional_offers.cart.chosen_gift_unavailable', ['offer' => $offer->localized('name')]),
                ],
            ];
        }

        if ($chosenSum !== $neededTotal) {
            return [
                'gifts' => [],
                'prompt' => $prompt,
                'blocking_issue' => [
                    'type' => 'gift_selection_required',
                    'offer_id' => $offer->id,
                    'offer_name' => $offer->localized('name'),
                    'required_gift_quantity' => $neededTotal,
                    'selected_gift_quantity' => $chosenSum,
                    'message' => __('promotional_offers.cart.gift_selection_required', [
                        'offer' => $offer->localized('name'),
                        'count' => $neededTotal,
                    ]),
                ],
            ];
        }

        $gifts = [];
        foreach ($validChoices as $vc) {
            /** @var ProductVariant $v */
            $v = $vc['entry']['variant'];
            $qty = $vc['quantity'];
            $allocatedStock[$v->id] = ($allocatedStock[$v->id] ?? 0) + $qty;
            $gifts[] = $this->formatGiftLine($offer, $v, $vc['entry']['priced'], $qty);
        }

        return [
            'gifts' => $gifts,
            'prompt' => $prompt,
        ];
    }

    /**
     * @param  array<string, mixed>  $priced
     * @return array<string, mixed>
     */
    private function formatGiftLine(PromotionalOffer $offer, ProductVariant $variant, array $priced, int $quantity): array
    {
        $unitValue = (int) $priced['final_price_agorot'];

        return [
            'line_type' => 'gift',
            'is_gift' => true,
            'variant_id' => $variant->id,
            'product_id' => $variant->product_id,
            'product' => $variant->product,
            'product_name' => $variant->product->localized('name'),
            'product_type' => $variant->product->product_type,
            'image_url' => $variant->product->images->first()?->url('card'),
            'sku' => $variant->sku,
            'variant_name' => $variant->localized('label'),
            'quantity' => $quantity,
            'original_unit_price_agorot' => (int) $priced['original_price_agorot'],
            'promotional_unit_price_agorot' => $unitValue,
            'final_unit_price_agorot' => 0,
            'line_subtotal_agorot' => 0,
            'promotional_offer_id' => $offer->id,
            'promotional_offer_name' => $offer->localized('name'),
            'promotional_offer_discount_agorot' => $unitValue * $quantity,
            'promotional_offer_snapshot' => [
                'offer_id' => $offer->id,
                'offer_version' => $offer->version,
                'offer_type' => $offer->offer_type,
                'is_gift' => true,
                'selection_mode' => $offer->ruleValue('gift_selection_mode', 'automatic'),
                'unit_value_agorot' => $unitValue,
            ],
            'coupon_eligible' => false,
            'coupon_eligible_subtotal_agorot' => 0,
            'coupon_eligible_quantity' => 0,
            'coupon_blocked_by_offer' => true,
            'manual_override' => false,
            'available' => true,
            'availability_reason' => null,
            'stock_quantity' => $variant->stock_quantity,
            'offer_id' => $priced['offer_id'],
            'offer_name' => $priced['offer_name'],
            'offer_version' => $priced['offer_version'],
            'offer_collection_type' => $priced['collection_type'],
        ];
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    private function loadGiftCandidateVariants(PromotionalOffer $offer, string $audience, CarbonInterface $at): Collection
    {
        $rule = $offer->rule_config ?? [];
        $giftSource = (string) ($rule['gift_source'] ?? 'same_as_qualifying');
        $effectiveRole = $giftSource === 'same_as_qualifying' ? 'qualifying' : 'gift';
        $scope = $giftSource === 'same_as_qualifying' ? $offer->qualifying_scope : ($rule['gift_scope'] ?? null);

        $query = ProductVariant::query()
            ->where('is_active', true)
            ->when($audience === 'wholesale', fn (Builder $q) => $q->whereNotNull('wholesale_price_agorot')->where('wholesale_price_agorot', '>', 0))
            ->whereHas('product', function (Builder $p) use ($at): void {
                $p->whereNull('deleted_at')
                    ->where('is_coming_soon', false)
                    ->where(function (Builder $pub) use ($at): void {
                        $pub->where('publication_status', 'published')
                            ->orWhere(function (Builder $s) use ($at): void {
                                $s->where('publication_status', 'scheduled')
                                    ->whereNotNull('published_at')
                                    ->where('published_at', '<=', $at);
                            });
                    });
            })
            ->with(['product.categories', 'product.images.mediaAsset', 'offerAllocations.offer']);

        $targets = $offer->targets->where('role', $effectiveRole);
        if ($scope === 'variants') {
            $query->whereIn('id', $targets->pluck('variant_id')->filter()->all() ?: [0]);
        } elseif ($scope === 'products') {
            $query->whereIn('product_id', $targets->pluck('product_id')->filter()->all() ?: [0]);
        } elseif ($scope === 'brands') {
            $brandIds = $targets->pluck('brand_id')->filter()->all() ?: [0];
            $query->whereHas('product', fn (Builder $p) => $p->whereIn('brand_id', $brandIds));
        } elseif ($scope === 'categories') {
            $catIds = $targets->pluck('category_id')->filter()->all() ?: [0];
            $query->whereHas('product.categories', fn (Builder $c) => $c->whereIn('categories.id', $catIds));
        }

        return $query->orderBy('id')->get();
    }

    /**
     * @param  array<int, array<string, mixed>>  $chunk
     * @param  array<int, int>  $slotDiscounts
     */
    private function distributeDiscountAcrossChunk(array $chunk, int $totalDiscount, array &$slotDiscounts): void
    {
        $remainingDiscount = $totalDiscount;
        $remainingSubtotal = array_sum(array_column($chunk, 'unit_price_agorot'));

        foreach ($chunk as $idx => $slot) {
            $isLast = $idx === count($chunk) - 1;
            $unitPrice = (int) $slot['unit_price_agorot'];
            $disc = ($remainingSubtotal > 0)
                ? ($isLast ? $remainingDiscount : intdiv($remainingDiscount * $unitPrice, $remainingSubtotal))
                : 0;
            $disc = min($remainingDiscount, $unitPrice, max(0, $disc));
            $remainingDiscount -= $disc;
            $remainingSubtotal -= $unitPrice;
            $slotDiscounts[$slot['slot_id']] = $disc;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $baseLines
     * @param  array<int, array<string, mixed>>  $slots
     * @param  array<int, array<string, mixed>>  $slotAllocations
     * @param  array<int, array<string, mixed>>  $appliedOffers
     * @param  array<int, array<string, mixed>>  $giftLines
     * @param  array<int, array<string, mixed>>  $giftPrompts
     * @param  array<int, array<string, mixed>>  $competingGroups
     * @param  array<int, array<string, mixed>>  $blockingIssues
     * @param  array<int, array<string, mixed>>  $notices
     * @return array<string, mixed>
     */
    private function buildFinalLinesAndSummary(
        array $baseLines,
        array $slots,
        array $slotAllocations,
        array $appliedOffers,
        array $giftLines,
        array $giftPrompts,
        array $competingGroups,
        array $blockingIssues,
        array $notices,
        bool $phoneDependent
    ): array {
        $slotsByLine = collect($slots)->groupBy('line_index');
        $updatedLines = [];
        $totalPriceDiscountAgorot = 0;

        foreach ($baseLines as $lineIdx => $line) {
            unset($line['variant']);
            $lineSlots = $slotsByLine->get($lineIdx, collect());

            if ($lineSlots->isEmpty()) {
                $line['line_type'] = 'standard';
                $line['is_gift'] = false;
                $line['pre_promotional_subtotal_agorot'] = $line['line_subtotal_agorot'];
                $line['promotional_offer_id'] = null;
                $line['promotional_offer_name'] = null;
                $line['promotional_offer_discount_agorot'] = 0;
                $line['promotional_offer_snapshot'] = null;
                $line['coupon_eligible_subtotal_agorot'] = $line['coupon_eligible'] ? $line['line_subtotal_agorot'] : 0;
                $line['coupon_eligible_quantity'] = $line['coupon_eligible'] ? $line['quantity'] : 0;
                $line['coupon_blocked_by_offer'] = false;
                $line['segments'] = [[
                    'kind' => 'regular',
                    'quantity' => $line['quantity'],
                    'subtotal_agorot' => $line['line_subtotal_agorot'],
                    'discount_agorot' => 0,
                    'offer_id' => null,
                    'offer_name' => null,
                    'coupon_eligible' => $line['coupon_eligible'],
                ]];
                $updatedLines[] = $line;

                continue;
            }

            $promoDiscount = 0;
            $couponEligibleSubtotal = 0;
            $couponEligibleQty = 0;
            $blockedByOffer = false;
            $segmentBuckets = [];
            $primaryOfferId = null;
            $primaryOfferName = null;

            foreach ($lineSlots as $slot) {
                $alloc = $slotAllocations[$slot['slot_id']] ?? null;
                $unitBase = (int) $slot['unit_price_agorot'];

                if ($alloc === null) {
                    $key = 'regular';
                    if (! isset($segmentBuckets[$key])) {
                        $segmentBuckets[$key] = [
                            'kind' => 'regular',
                            'quantity' => 0,
                            'subtotal_agorot' => 0,
                            'discount_agorot' => 0,
                            'offer_id' => null,
                            'offer_name' => null,
                            'coupon_eligible' => (bool) $line['coupon_eligible'],
                        ];
                    }
                    $segmentBuckets[$key]['quantity']++;
                    $segmentBuckets[$key]['subtotal_agorot'] += $unitBase;
                    if ($line['coupon_eligible']) {
                        $couponEligibleSubtotal += $unitBase;
                        $couponEligibleQty++;
                    }
                } else {
                    $disc = (int) $alloc['discount_agorot'];
                    $netUnit = max(0, $unitBase - $disc);
                    $promoDiscount += $disc;
                    $primaryOfferId ??= $alloc['offer_id'];
                    $primaryOfferName ??= $alloc['offer_name'];

                    $unitCouponEligible = $line['coupon_eligible'] && $alloc['allow_with_coupons'];
                    if ($line['coupon_eligible'] && ! $alloc['allow_with_coupons']) {
                        $blockedByOffer = true;
                    }
                    if ($unitCouponEligible) {
                        $couponEligibleSubtotal += $netUnit;
                        $couponEligibleQty++;
                    }

                    $key = 'offer:'.$alloc['offer_id'];
                    if (! isset($segmentBuckets[$key])) {
                        $segmentBuckets[$key] = [
                            'kind' => 'promotional',
                            'quantity' => 0,
                            'subtotal_agorot' => 0,
                            'discount_agorot' => 0,
                            'offer_id' => $alloc['offer_id'],
                            'offer_name' => $alloc['offer_name'],
                            'offer_version' => $alloc['offer_version'],
                            'offer_type' => $alloc['offer_type'],
                            'coupon_eligible' => $unitCouponEligible,
                        ];
                    }
                    $segmentBuckets[$key]['quantity']++;
                    $segmentBuckets[$key]['subtotal_agorot'] += $netUnit;
                    $segmentBuckets[$key]['discount_agorot'] += $disc;
                }
            }

            $totalPriceDiscountAgorot += $promoDiscount;
            $prePromoSubtotal = (int) $line['line_subtotal_agorot'];
            $newLineSubtotal = max(0, $prePromoSubtotal - $promoDiscount);
            $segments = array_values($segmentBuckets);

            $line['line_type'] = 'standard';
            $line['is_gift'] = false;
            $line['pre_promotional_subtotal_agorot'] = $prePromoSubtotal;
            $line['line_subtotal_agorot'] = $newLineSubtotal;
            $line['promotional_offer_id'] = $primaryOfferId;
            $line['promotional_offer_name'] = $primaryOfferName;
            $line['promotional_offer_discount_agorot'] = $promoDiscount;
            $line['promotional_offer_snapshot'] = $primaryOfferId !== null ? ['segments' => $segments] : null;
            $line['coupon_eligible'] = $couponEligibleQty > 0;
            $line['coupon_eligible_subtotal_agorot'] = $couponEligibleSubtotal;
            $line['coupon_eligible_quantity'] = $couponEligibleQty;
            $line['coupon_blocked_by_offer'] = $blockedByOffer;
            $line['segments'] = $segments;

            $updatedLines[] = $line;
        }

        return [
            'lines' => $updatedLines,
            'gift_lines' => $giftLines,
            'applied_offers' => $appliedOffers,
            'promotional_discount_agorot' => $totalPriceDiscountAgorot,
            'gift_prompts' => $giftPrompts,
            'competing_offer_groups' => $competingGroups,
            'blocking_issues' => $blockingIssues,
            'notices' => $notices,
            'phone_dependent' => $phoneDependent,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $baseLines
     * @param  array<int, array<string, mixed>>  $notices
     * @return array<string, mixed>
     */
    private function passthroughResult(array $baseLines, array $notices = [], bool $phoneDependent = false): array
    {
        $clean = array_map(function (array $line): array {
            unset($line['variant']);
            $line['line_type'] = 'standard';
            $line['is_gift'] = false;
            $line['pre_promotional_subtotal_agorot'] = $line['line_subtotal_agorot'];
            $line['promotional_offer_id'] = null;
            $line['promotional_offer_name'] = null;
            $line['promotional_offer_discount_agorot'] = 0;
            $line['promotional_offer_snapshot'] = null;
            $line['coupon_eligible_subtotal_agorot'] = $line['coupon_eligible'] ? $line['line_subtotal_agorot'] : 0;
            $line['coupon_eligible_quantity'] = $line['coupon_eligible'] ? $line['quantity'] : 0;
            $line['coupon_blocked_by_offer'] = false;
            $line['segments'] = [[
                'kind' => 'regular',
                'quantity' => $line['quantity'],
                'subtotal_agorot' => $line['line_subtotal_agorot'],
                'discount_agorot' => 0,
                'offer_id' => null,
                'offer_name' => null,
                'coupon_eligible' => $line['coupon_eligible'],
            ]];

            return $line;
        }, $baseLines);

        return [
            'lines' => $clean,
            'gift_lines' => [],
            'applied_offers' => [],
            'promotional_discount_agorot' => 0,
            'gift_prompts' => [],
            'competing_offer_groups' => [],
            'blocking_issues' => [],
            'notices' => $notices,
            'phone_dependent' => $phoneDependent,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $slots
     */
    private function wouldQualifyOnSlots(PromotionalOffer $offer, array $slots): bool
    {
        return $this->evaluateSingleOfferOnSlots($offer, $slots, 1) !== null;
    }

    /**
     * @param  list<int>  $offerIds
     * @return array<int, array{total:int, customer:int}>
     */
    private function loadUsageMap(array $offerIds, ?User $user, ?string $phoneNormalized): array
    {
        $map = [];
        foreach ($offerIds as $id) {
            $map[$id] = ['total' => 0, 'customer' => 0];
        }

        if ($offerIds === [] || ! RequestSchema::hasTable('promotional_offer_reservations')) {
            return $map;
        }

        $accountId = ($user !== null && in_array($user->account_type, ['merchant', 'customer'], true) && $user->active)
            ? $user->id
            : null;

        $rows = PromotionalOfferReservation::query()
            ->whereIn('promotional_offer_id', $offerIds)
            ->whereIn('state', ['reserved', 'consumed'])
            ->get(['promotional_offer_id', 'account_id', 'phone_normalized', 'uses_count']);

        foreach ($rows as $row) {
            $oid = (int) $row->promotional_offer_id;
            $uses = max(1, (int) $row->uses_count);
            $map[$oid]['total'] += $uses;

            if ($accountId !== null && (int) $row->account_id === $accountId) {
                $map[$oid]['customer'] += $uses;
            } elseif ($accountId === null && $phoneNormalized !== null && $row->phone_normalized === $phoneNormalized) {
                $map[$oid]['customer'] += $uses;
            }
        }

        return $map;
    }

    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, list<array{variant_id:int, quantity:int}>>
     */
    private function normalizeGiftSelections(array $raw): array
    {
        $grouped = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $offerId = (int) ($entry['offer_id'] ?? 0);
            $variantId = (int) ($entry['variant_id'] ?? 0);
            $quantity = (int) ($entry['quantity'] ?? 0);
            if ($offerId <= 0 || $variantId <= 0 || $quantity <= 0) {
                continue;
            }
            if (isset($grouped[$offerId][$variantId])) {
                $grouped[$offerId][$variantId]['quantity'] += $quantity;
            } else {
                $grouped[$offerId][$variantId] = ['variant_id' => $variantId, 'quantity' => $quantity];
            }
        }

        return array_map(fn (array $byVariant) => array_values($byVariant), $grouped);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function appendStateHistory(array $snapshot, string $state, CarbonInterface $at): array
    {
        $history = $snapshot['state_history'] ?? [];
        $history[] = ['state' => $state, 'at' => $at->toIso8601String()];
        $snapshot['state_history'] = $history;

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function auditReservation(
        PromotionalOfferReservation $reservation,
        ?User $actor,
        string $action,
        array $changes
    ): void {
        PromotionalOfferReservationAudit::create([
            'promotional_offer_id' => $reservation->promotional_offer_id,
            'reservation_id' => $reservation->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'changes' => $changes,
            'created_at' => now(),
        ]);
    }
}
