<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponAudit;
use App\Models\CouponReservation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\PromotionalOffer;
use App\Models\StoreSetting;
use App\Models\User;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Support\PricingAudience;
use App\Support\RequestSchema;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CouponService
{
    public function __construct(
        private PricingService $pricing,
        private PricingAudience $audience,
        private PromotionalOfferEngine $promotionalOffers,
    ) {}

    public function createCoupon(User $actor, array $data): Coupon
    {
        return DB::transaction(function () use ($actor, $data) {
            $coupon = Coupon::create($this->couponAttributes($data, $actor));
            $this->syncScope($coupon, $data);
            $this->auditCoupon($coupon, $actor, 'coupon_created', ['status' => $coupon->status]);

            return $coupon->load(['products', 'categories']);
        });
    }

    public function updateCoupon(User $actor, Coupon $coupon, array $data, ?int $expectedVersion = null): Coupon
    {
        return DB::transaction(function () use ($actor, $coupon, $data, $expectedVersion) {
            /** @var Coupon $locked */
            $locked = Coupon::whereKey($coupon->id)->lockForUpdate()->firstOrFail();
            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                throw new ConflictHttpException(__('coupon.stale_update'));
            }

            $locked->update($this->couponAttributes($data, $actor, true));
            $locked->update(['version' => $locked->version + 1]);
            $this->syncScope($locked, $data);
            $this->auditCoupon($locked, $actor, 'coupon_updated', ['version' => $locked->version]);

            return $locked->refresh()->load(['products', 'categories']);
        });
    }

    public function setStatus(User $actor, Coupon $coupon, string $status): Coupon
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw new \InvalidArgumentException('Invalid coupon status.');
        }

        return DB::transaction(function () use ($actor, $coupon, $status) {
            /** @var Coupon $locked */
            $locked = Coupon::whereKey($coupon->id)->lockForUpdate()->firstOrFail();
            $locked->update(['status' => $status, 'version' => $locked->version + 1]);
            $this->auditCoupon($locked, $actor, 'coupon_status_changed', ['status' => $status]);

            return $locked->refresh();
        });
    }

    public function archive(User $actor, Coupon $coupon): Coupon
    {
        return DB::transaction(function () use ($actor, $coupon) {
            /** @var Coupon $locked */
            $locked = Coupon::whereKey($coupon->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'status' => 'archived',
                'archived_at' => now(),
                'version' => $locked->version + 1,
            ]);
            $this->auditCoupon($locked, $actor, 'coupon_archived', ['status' => 'archived']);

            return $locked->refresh();
        });
    }

    /**
     * @param  array<int, array{variant_id:int, quantity?:int, manual_override_agorot?:int|null}>  $lines
     * @param  array<int, string>  $codes
     * @param  array<string, mixed>  $promoOptions
     * @return array<string, mixed>
     */
    public function quote(
        array $lines,
        array $codes,
        ?User $user,
        ?string $phone = null,
        int $deliveryFeeAgorot = 0,
        ?string $deliveryRegion = null,
        ?CarbonInterface $at = null,
        array $promoOptions = []
    ): array {
        $at ??= now();
        $audience = $this->audience->resolve($user);
        $normalizedCodes = $this->normalizeCodes($codes);
        $phoneNormalized = PhoneNumber::normalize($phone);
        $rawLines = $this->quoteLines($lines, $user);
        $promoResult = $this->promotionalOffers->evaluate($rawLines, $audience, $user, $phoneNormalized, $promoOptions, $at);
        $lineData = $promoResult['lines'];
        $giftLines = $promoResult['gift_lines'];

        $coupons = $this->loadCoupons($normalizedCodes);
        $usage = $this->usageCounts($coupons->pluck('id')->all());
        $identity = $this->resolveIdentityKeys($user, $phoneNormalized);
        $merchandiseSubtotal = array_sum(array_column($lineData, 'line_subtotal_agorot'));

        $eligible = collect();
        $ineligible = collect();
        $provisional = collect();

        foreach ($normalizedCodes as $code) {
            $coupon = $coupons->get($code);
            if ($coupon === null) {
                $ineligible->push(['code' => $code, 'reason' => 'invalid_coupon']);

                continue;
            }

            $reason = $this->eligibilityReason($coupon, $audience, $at, $usage, $identity, $merchandiseSubtotal);
            if ($reason !== null) {
                $ineligible->push(['code' => $code, 'reason' => $reason]);

                continue;
            }

            if ($coupon->per_phone_limit !== null && $phoneNormalized === null) {
                $provisional->push([
                    'code' => $code,
                    'reason' => 'phone_required',
                    'phone_dependent' => true,
                ]);
            }

            $eligible->push($coupon);
        }

        if ($promoResult['phone_dependent'] && $phoneNormalized === null) {
            $provisional->push([
                'code' => null,
                'reason' => 'offer_phone_limit_check',
                'phone_dependent' => true,
            ]);
        }

        $allocation = $this->allocateMerchandise($eligible, $lineData, $audience, $at);
        $delivery = $this->allocateDelivery($eligible, $deliveryFeeAgorot, $deliveryRegion, $audience, $at);
        $applied = $allocation['applied']->concat($delivery['applied']);
        $noBenefit = $allocation['no_benefit']->concat($delivery['no_benefit']);
        $superseded = $allocation['superseded']->concat($delivery['superseded']);

        $merchandiseDiscount = $allocation['discount_agorot'];
        $deliveryDiscount = $delivery['discount_agorot'];
        $netMerchandiseAfterDiscounts = max(0, $merchandiseSubtotal - $merchandiseDiscount);

        $promoResult = $this->promotionalOffers->evaluateSpendThresholdOffers(
            $promoResult,
            $netMerchandiseAfterDiscounts,
            $audience,
            $user,
            $phoneNormalized,
            $promoOptions,
            $at
        );
        $giftLines = $promoResult['gift_lines'];

        $limitViolations = $this->evaluateRetailPerfumeLimits(
            $rawLines,
            $promoResult,
            $audience,
            $at,
            ! (bool) ($promoOptions['allow_buildup_exception'] ?? false)
        );

        if ($limitViolations !== [] && empty($promoOptions['allow_limit_warning'])) {
            throw ValidationException::withMessages([
                'lines' => $limitViolations[0]['message'] ?? __('catalog.perfume_limit'),
            ]);
        }

        $fingerprintData = [
            'audience' => $audience,
            'codes' => $normalizedCodes,
            'lines' => collect($lineData)->map(fn (array $line) => [
                'variant_id' => $line['variant_id'],
                'quantity' => $line['quantity'],
                'line_subtotal_agorot' => $line['line_subtotal_agorot'],
                'promotional_offer_discount_agorot' => $line['promotional_offer_discount_agorot'] ?? 0,
                'coupon_eligible_subtotal_agorot' => $line['coupon_eligible_subtotal_agorot'] ?? 0,
                'coupon_eligible' => $line['coupon_eligible'],
            ])->values()->all(),
            'promotional_offers' => collect($promoResult['applied_offers'])->map(fn (array $o) => [
                'offer_id' => $o['offer_id'],
                'offer_version' => $o['offer_version'],
                'applications' => $o['applications'],
                'discount_agorot' => $o['discount_agorot'],
                'gifts' => $o['gifts'],
            ])->values()->all(),
            'blocking_issues' => $promoResult['blocking_issues'],
            'delivery_region' => $deliveryRegion,
            'delivery_fee_agorot' => max(0, $deliveryFeeAgorot),
            'merchandise_discount_agorot' => $merchandiseDiscount,
            'delivery_discount_agorot' => $deliveryDiscount,
            'final_order_total_agorot' => $merchandiseSubtotal - $merchandiseDiscount + max(0, $deliveryFeeAgorot - $deliveryDiscount),
            'applied' => $applied->values()->all(),
            'ineligible' => $ineligible->values()->all(),
            'no_benefit' => $noBenefit->values()->all(),
            'superseded' => $superseded->values()->all(),
        ];

        $displayIneligible = $ineligible->map(function (array $item) use ($coupons, $merchandiseSubtotal): array {
            if ($item['reason'] !== 'minimum_order_not_satisfied') {
                return $item;
            }

            $minimum = (int) $coupons->get($item['code'])->minimum_merchandise_agorot;
            $item['minimum_merchandise_agorot'] = $minimum;
            $item['current_merchandise_agorot'] = $merchandiseSubtotal;
            $item['remaining_merchandise_agorot'] = max(0, $minimum - $merchandiseSubtotal);
            $item['message'] = __('coupon.minimum_order_details', [
                'minimum' => Money::fromAgorot($minimum),
                'current' => Money::fromAgorot($merchandiseSubtotal),
                'remaining' => Money::fromAgorot($item['remaining_merchandise_agorot']),
            ]);

            return $item;
        })->values()->all();

        return [
            'audience' => $audience,
            'currency' => 'ILS',
            'lines' => $lineData,
            'gift_lines' => $giftLines,
            'promotional_offers' => $promoResult['applied_offers'],
            'promotional_discount_agorot' => $promoResult['promotional_discount_agorot'],
            'gift_prompts' => $promoResult['gift_prompts'],
            'competing_offer_groups' => $promoResult['competing_offer_groups'],
            'spend_threshold_progress' => $promoResult['spend_threshold_progress'] ?? [],
            'promotional_blocking_issues' => $promoResult['blocking_issues'],
            'promotional_notices' => $promoResult['notices'],
            'limit_violations' => $limitViolations,
            'has_limit_violations' => $limitViolations !== [],
            'has_blocking_promotional_issues' => $promoResult['blocking_issues'] !== [] || $limitViolations !== [],
            'merchandise_subtotal_agorot' => $merchandiseSubtotal,
            'merchandise_discount_agorot' => $merchandiseDiscount,
            'delivery_fee_agorot' => max(0, $deliveryFeeAgorot),
            'delivery_discount_agorot' => $deliveryDiscount,
            'final_delivery_fee_agorot' => max(0, $deliveryFeeAgorot - $deliveryDiscount),
            'final_order_total_agorot' => $merchandiseSubtotal - $merchandiseDiscount + max(0, $deliveryFeeAgorot - $deliveryDiscount),
            'applied' => $applied->values()->all(),
            'ineligible' => $displayIneligible,
            'no_benefit' => $noBenefit->values()->all(),
            'superseded' => $superseded->values()->all(),
            'provisional' => $provisional->values()->all(),
            'has_unavailable_lines' => collect($lineData)->contains(fn (array $line) => ! $line['available']),
            'fingerprint' => hash('sha256', json_encode($fingerprintData, JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * Atomically reserve selected coupons for an order reference.
     *
     * @param  array<int, string>  $codes
     * @param  array<string, mixed>  $snapshot
     * @return Collection<int, CouponReservation>
     */
    public function reserve(
        array $codes,
        string $orderReference,
        array $snapshot,
        ?User $account = null,
        ?string $phone = null,
        ?CarbonInterface $at = null
    ): Collection {
        $at ??= now();
        $normalizedCodes = $this->normalizeCodes($codes);
        $phoneNormalized = PhoneNumber::normalize($phone);

        return DB::transaction(function () use ($normalizedCodes, $orderReference, $snapshot, $account, $phoneNormalized, $at) {
            $coupons = Coupon::query()
                ->whereIn('code', $normalizedCodes)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($coupons->count() !== count($normalizedCodes)) {
                throw ValidationException::withMessages(['coupon' => 'One or more coupons are unavailable.']);
            }

            $results = collect();
            foreach ($coupons as $coupon) {
                $existing = CouponReservation::where('coupon_id', $coupon->id)
                    ->where('order_reference', $orderReference)
                    ->first();

                if ($existing !== null) {
                    $results->push($existing);

                    continue;
                }

                $audience = $snapshot['audience'] ?? 'retail';
                if (! $coupon->isAvailableAt($audience, $at)) {
                    throw ValidationException::withMessages(['coupon' => "Coupon {$coupon->code} is unavailable."]);
                }

                $activeCount = CouponReservation::where('coupon_id', $coupon->id)
                    ->whereIn('state', ['reserved', 'consumed'])
                    ->lockForUpdate()->pluck('id')->count();

                if ($coupon->max_uses !== null && $activeCount >= $coupon->max_uses) {
                    throw ValidationException::withMessages(['coupon' => "Coupon {$coupon->code} has reached its usage limit."]);
                }

                if ($coupon->per_phone_limit !== null) {
                    if ($phoneNormalized === null) {
                        throw ValidationException::withMessages(['phone' => 'A normalized phone number is required for this coupon.']);
                    }

                    $identity = $this->resolveIdentityKeys($account, $phoneNormalized);
                    $phoneCount = CouponReservation::where('coupon_id', $coupon->id)
                        ->whereIn('state', ['reserved', 'consumed'])
                        ->where(function ($q) use ($identity) {
                            $q->whereIn('phone_normalized', $identity['phones']);
                            if ($identity['account_ids'] !== []) {
                                $q->orWhereIn('account_id', $identity['account_ids']);
                            }
                        })
                        ->lockForUpdate()->pluck('id')->count();

                    if ($phoneCount >= $coupon->per_phone_limit) {
                        throw ValidationException::withMessages(['phone' => "Coupon {$coupon->code} has reached its phone usage limit."]);
                    }
                }

                $matches = collect($snapshot['applied'] ?? [])
                    ->filter(fn (array $item) => ($item['code'] ?? null) === $coupon->code);
                if ($matches->contains(fn ($item) => isset($item['coupon_version']) && (int) $item['coupon_version'] !== $coupon->version)) {
                    throw ValidationException::withMessages(['coupon' => __('accounts.conflict')]);
                }
                $applied = $matches->isEmpty() ? $snapshot : [
                    'allocation' => $matches->flatMap(fn (array $item) => $item['allocation'])->values()->all(),
                    'discount_agorot' => $matches->sum('discount_agorot'),
                ];
                $reservation = CouponReservation::create([
                    'coupon_id' => $coupon->id,
                    'order_reference' => $orderReference,
                    'phone_normalized' => $phoneNormalized,
                    'account_id' => $account?->id,
                    'state' => 'reserved',
                    'snapshot' => $this->couponSnapshot($coupon, $applied, $audience, $at),
                    'reserved_at' => $at,
                ]);

                CouponAudit::create([
                    'actor_id' => $account?->id,
                    'coupon_id' => $coupon->id,
                    'reservation_id' => $reservation->id,
                    'action' => 'reservation_created',
                    'changes' => ['order_reference' => $orderReference, 'state' => 'reserved'],
                    'created_at' => $at,
                ]);

                $results->push($reservation);
            }

            return $results;
        }, 5);
    }

    public function consume(CouponReservation $reservation, bool $fullyPaid, bool $delivered, ?User $actor = null): CouponReservation
    {
        if (! $fullyPaid || ! $delivered) {
            return $reservation;
        }

        return DB::transaction(function () use ($reservation, $actor) {
            /** @var CouponReservation $locked */
            $locked = CouponReservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->state === 'consumed') {
                return $locked;
            }
            if ($locked->state !== 'reserved') {
                return $locked;
            }

            $at = now();
            $locked->update([
                'state' => 'consumed',
                'consumed_at' => $at,
                'snapshot' => $this->appendStateHistory($locked->snapshot, 'consumed', $at),
            ]);
            $this->auditReservation($locked, $actor, 'reservation_consumed', ['state' => 'consumed']);

            return $locked->refresh();
        });
    }

    public function release(CouponReservation $reservation, string $reason, ?User $actor = null): CouponReservation
    {
        return DB::transaction(function () use ($reservation, $reason, $actor) {
            /** @var CouponReservation $locked */
            $locked = CouponReservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->state === 'released') {
                return $locked;
            }

            $at = now();
            $locked->update([
                'state' => 'released',
                'released_at' => $at,
                'release_reason' => $reason,
                'snapshot' => $this->appendStateHistory($locked->snapshot, 'released', $at),
            ]);
            $this->auditReservation($locked, $actor, 'reservation_released', [
                'state' => 'released',
                'reason' => $reason,
            ]);

            return $locked->refresh();
        });
    }

    public function returnToReserved(CouponReservation $reservation, ?User $actor = null): CouponReservation
    {
        return DB::transaction(function () use ($reservation, $actor) {
            /** @var CouponReservation $locked */
            $locked = CouponReservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->state === 'reserved') {
                return $locked;
            }
            if ($locked->state !== 'consumed') {
                return $locked;
            }

            $at = now();
            $locked->update([
                'state' => 'reserved',
                'consumed_at' => null,
                'snapshot' => $this->appendStateHistory($locked->snapshot, 'reserved', $at),
            ]);
            $this->auditReservation($locked, $actor, 'reservation_returned_to_reserved', ['state' => 'reserved']);

            return $locked->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function usageStats(Coupon $coupon): array
    {
        $reservations = $coupon->reservations()->get();
        $active = $reservations->whereIn('state', ['reserved', 'consumed'])->count();
        $discount = $reservations->sum(fn (CouponReservation $r) => (int) ($r->snapshot['total_discount_agorot'] ?? 0));

        return [
            'max_uses' => $coupon->max_uses,
            'reserved' => $reservations->where('state', 'reserved')->count(),
            'consumed' => $reservations->where('state', 'consumed')->count(),
            'released' => $reservations->where('state', 'released')->count(),
            'total_reservations' => $reservations->count(),
            'remaining' => $coupon->max_uses === null ? null : max(0, $coupon->max_uses - $active),
            'total_discount_agorot' => $discount,
            'retail_usage' => $reservations->where('snapshot.audience', 'retail')->count(),
            'wholesale_usage' => $reservations->where('snapshot.audience', 'wholesale')->count(),
        ];
    }

    /**
     * @param  array<int, array{variant_id:int, quantity?:int, manual_override_agorot?:int|null}>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function quoteLines(array $lines, ?User $user): array
    {
        $maxLines = (int) config('coupons.max_cart_lines', 50);
        if (count($lines) > $maxLines) {
            throw ValidationException::withMessages(['lines' => 'Too many cart lines.']);
        }

        $variants = ProductVariant::query()
            ->whereIn('id', array_column($lines, 'variant_id'))
            ->with(['product.categories', 'product.images.mediaAsset', 'offerAllocations.offer'])
            ->get()->keyBy('id');

        $quantities = [];
        foreach ($lines as $line) {
            $id = (int) ($line['variant_id'] ?? 0);
            $quantities[$id] = ($quantities[$id] ?? 0) + max(1, (int) ($line['quantity'] ?? 1));
        }

        $merged = [];
        foreach ($lines as $line) {
            $id = (int) $line['variant_id'];
            if (isset($merged[$id])) {
                if (($merged[$id]['manual_override_agorot'] ?? null) !== ($line['manual_override_agorot'] ?? null)) {
                    throw ValidationException::withMessages(['lines' => __('validation.invalid')]);
                }
                $merged[$id]['quantity'] += max(1, (int) ($line['quantity'] ?? 1));
            } else {
                $merged[$id] = $line;
                $merged[$id]['quantity'] = max(1, (int) ($line['quantity'] ?? 1));
            }
        }

        $result = [];
        foreach (array_values($merged) as $index => $line) {
            $variant = $variants->get((int) $line['variant_id']);
            if ($variant === null) {
                throw ValidationException::withMessages(["lines.$index.variant_id" => 'Invalid variant.']);
            }

            $quantity = max(1, (int) ($line['quantity'] ?? 1));
            $override = array_key_exists('manual_override_agorot', $line)
                ? ($line['manual_override_agorot'] === null ? null : (int) $line['manual_override_agorot'])
                : null;
            $quote = $this->pricing->quoteLine($variant, $user, $quantity, null, $override);
            $wholesaleUnavailable = $quote['audience'] === 'wholesale' && $override === null && ! $variant->hasWholesalePrice();
            $available = $variant->is_active
                && $variant->product->isPublishedNow()
                && ! $variant->product->is_coming_soon
                && ! $wholesaleUnavailable
                && $variant->stock_quantity >= $quantities[$variant->id];
            $availabilityReason = match (true) {
                ! $variant->is_active => 'inactive_variant',
                ! $variant->product->isPublishedNow() => 'unpublished_product',
                $variant->product->is_coming_soon => 'coming_soon',
                $wholesaleUnavailable => 'wholesale_unavailable',
                $variant->stock_quantity < $quantities[$variant->id] => 'insufficient_stock',
                default => null,
            };
            $result[] = [
                'variant_id' => $variant->id,
                'variant' => $variant,
                'product_id' => $variant->product_id,
                'product' => $variant->product,
                'product_name' => $variant->product->localized('name'),
                'product_type' => $variant->product->product_type,
                'image_url' => $variant->product->images->first()?->url('card'),
                'sku' => $variant->sku,
                'variant_name' => $variant->localized('label'),
                'quantity' => $quantity,
                'original_unit_price_agorot' => $quote['original_unit_price_agorot'],
                'promotional_unit_price_agorot' => $quote['promotional_unit_price_agorot'],
                'final_unit_price_agorot' => $quote['final_unit_price_agorot'],
                'line_subtotal_agorot' => $quote['line_subtotal_agorot'],
                'coupon_eligible' => $quote['coupon_eligible'] && $available,
                'manual_override' => $quote['manual_override'],
                'available' => $available,
                'availability_reason' => $availabilityReason,
                'stock_quantity' => $variant->stock_quantity,
                'size_identity' => $variant->product?->product_type === 'perfume'
                    ? $variant->product_id.'|'.(mb_strtolower(preg_replace('/\s+/u', '', (string) ($variant->label_en ?: $variant->label_ar))) ?: $variant->id)
                    : null,
                'variant' => $variant,
                'offer_id' => $quote['applied_offer_id'],
                'offer_name' => $quote['offer_name'],
                'offer_version' => $quote['offer_version'],
                'offer_collection_type' => $quote['offer_collection_type'],
            ];
        }

        return $result;
    }

    /**
     * Evaluate dynamic retail perfume purchase limits and smart offer exceptions.
     *
     * @param  array<int, array<string, mixed>>  $rawLines
     * @param  array<string, mixed>  $promoResult
     * @return list<array<string, mixed>>
     */
    public function evaluateRetailPerfumeLimits(
        array $rawLines,
        array $promoResult,
        string $audience,
        CarbonInterface $at,
        bool $requireApplied = true
    ): array {
        if ($audience === 'wholesale') {
            return [];
        }

        $baseLimit = StoreSetting::current()->effectiveRetailPerfumeLimit();
        $sizeGroups = [];
        foreach ($rawLines as $line) {
            if (($line['product_type'] ?? null) !== 'perfume' || empty($line['size_identity'])) {
                continue;
            }
            $sid = (string) $line['size_identity'];
            if (! isset($sizeGroups[$sid])) {
                $sizeGroups[$sid] = [
                    'quantity' => 0,
                    'variants' => [],
                    'first_line' => $line,
                ];
            }
            $sizeGroups[$sid]['quantity'] += (int) $line['quantity'];
            if (! empty($line['variant'])) {
                $sizeGroups[$sid]['variants'][] = $line['variant'];
            }
        }

        $overLimitGroups = array_filter($sizeGroups, fn (array $g) => $g['quantity'] > $baseLimit);
        if ($overLimitGroups === []) {
            return [];
        }

        $appliedIds = collect($promoResult['applied_offers'] ?? [])->pluck('offer_id')->map('intval')->all();

        $exceptionOffers = collect();
        if (RequestSchema::hasTable('promotional_offers')
            && RequestSchema::hasColumn('promotional_offers', 'allow_limit_exception')) {
            $query = PromotionalOffer::query()
                ->where('audience', 'retail')
                ->where('targeting_mode', 'audience')
                ->where('allow_limit_exception', true)
                ->where('exception_max_quantity', '>', $baseLimit)
                ->eligibleNow($at)
                ->with(['targets.category', 'targets.brand', 'targets.product', 'targets.variant.product', 'bundleItems']);

            if ($requireApplied) {
                $query->whereIn('id', $appliedIds !== [] ? $appliedIds : [-1]);
            }

            $exceptionOffers = $query->get();
        }

        $violations = [];
        foreach ($overLimitGroups as $sid => $group) {
            $allowed = $baseLimit;

            foreach ($exceptionOffers as $offer) {
                $maxQty = (int) ($offer->exception_max_quantity ?? 0);
                if ($maxQty <= $allowed) {
                    continue;
                }
                foreach ($group['variants'] as $variant) {
                    if ($offer->matchesVariant($variant, 'qualifying')) {
                        $allowed = max($allowed, $maxQty);
                    }
                }
            }

            if ($group['quantity'] > $allowed) {
                $first = $group['first_line'];
                $violations[] = [
                    'size_identity' => $sid,
                    'variant_id' => $first['variant_id'],
                    'product_name' => $first['product_name'],
                    'variant_name' => $first['variant_name'],
                    'current_quantity' => $group['quantity'],
                    'allowed_quantity' => $allowed,
                    'base_limit' => $baseLimit,
                    'message' => __('catalog.perfume_limit_dynamic', ['limit' => $allowed]),
                ];
            }
        }

        return $violations;
    }

    private function normalizeCodes(array $codes): array
    {
        $maxCodes = (int) config('coupons.max_entered_codes', 1);

        $normalized = collect($codes)
            ->filter(fn ($code) => is_string($code) && trim($code) !== '')
            ->map(fn (string $code) => Coupon::normalizeCode($code))
            ->filter(fn (string $code) => $code !== '')
            ->unique()
            ->sort()
            ->values();

        if ($normalized->count() > $maxCodes) {
            throw ValidationException::withMessages(['codes' => 'Only one coupon code is allowed per order.']);
        }

        return $normalized->all();
    }

    private function loadCoupons(array $codes): Collection
    {
        if ($codes === []) {
            return collect();
        }

        return Coupon::query()
            ->whereIn('code', $codes)
            ->with(['products', 'categories'])
            ->get()
            ->keyBy('code');
    }

    private function usageCounts(array $couponIds): array
    {
        if ($couponIds === []) {
            return [];
        }

        $rows = CouponReservation::query()
            ->whereIn('coupon_id', $couponIds)
            ->whereIn('state', ['reserved', 'consumed'])
            ->get(['id', 'coupon_id', 'phone_normalized', 'account_id']);

        $counts = [];
        foreach ($couponIds as $id) {
            $counts[$id] = ['total' => 0, 'rows' => []];
        }
        foreach ($rows as $row) {
            $counts[$row->coupon_id]['total']++;
            $counts[$row->coupon_id]['rows'][] = [
                'id' => $row->id,
                'phone' => $row->phone_normalized,
                'account_id' => $row->account_id,
            ];
        }

        return $counts;
    }

    /**
     * Collect all normalized phones and account IDs linked to this customer across guest/logged-in states.
     *
     * @return array{phones: array<int, string>, account_ids: array<int, int>}
     */
    private function resolveIdentityKeys(?User $user, ?string $phoneNormalized): array
    {
        $phones = [];
        if ($phoneNormalized !== null) {
            $phones[] = $phoneNormalized;
        }
        if ($user !== null && is_string($user->phone) && trim($user->phone) !== '') {
            $userPhone = PhoneNumber::normalize($user->phone);
            if ($userPhone !== null) {
                $phones[] = $userPhone;
            }
        }
        $phones = array_values(array_unique($phones));

        $accountIds = $user !== null ? [$user->id] : [];
        if ($phones !== []) {
            $matchedIds = User::query()
                ->whereIn('phone', $phones)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $accountIds = array_values(array_unique(array_merge($accountIds, $matchedIds)));
        }

        return ['phones' => $phones, 'account_ids' => $accountIds];
    }

    /**
     * @param  array{phones: array<int, string>, account_ids: array<int, int>}  $identity
     */
    private function eligibilityReason(
        Coupon $coupon,
        string $audience,
        CarbonInterface $at,
        array $usage,
        array $identity,
        int $merchandiseSubtotal
    ): ?string {
        if (! $coupon->isAvailableAt($audience, $at)) {
            if ($coupon->status === 'inactive') {
                return 'inactive_coupon';
            }
            if ($coupon->starts_at !== null && $coupon->starts_at->gt($at)) {
                return 'future_coupon';
            }
            if ($coupon->ends_at !== null && $coupon->ends_at->lt($at)) {
                return 'expired_coupon';
            }
            if ($coupon->audience !== 'both' && $coupon->audience !== $audience) {
                return 'ineligible_customer_type';
            }

            return 'inactive_coupon';
        }

        $count = $usage[$coupon->id]['total'] ?? 0;
        if ($coupon->max_uses !== null && $count >= $coupon->max_uses) {
            return 'usage_limit_reached';
        }

        if ($coupon->per_phone_limit !== null && ($identity['phones'] !== [] || $identity['account_ids'] !== [])) {
            $matchedCount = collect($usage[$coupon->id]['rows'] ?? [])
                ->filter(fn (array $row) => ($row['phone'] !== null && in_array($row['phone'], $identity['phones'], true))
                    || ($row['account_id'] !== null && in_array((int) $row['account_id'], $identity['account_ids'], true)))
                ->count();
            if ($matchedCount >= $coupon->per_phone_limit) {
                return 'phone_limit_reached';
            }
        }

        if ($coupon->minimum_merchandise_agorot !== null
            && $merchandiseSubtotal < $coupon->minimum_merchandise_agorot) {
            return 'minimum_order_not_satisfied';
        }

        return null;
    }

    /**
     * @param  Collection<int, Coupon>  $coupons
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function allocateMerchandise(Collection $coupons, array $lines, string $audience, CarbonInterface $at): array
    {
        $merchandise = $coupons->filter(fn (Coupon $c) => $c->type === 'merchandise');
        $groups = collect($lines)->groupBy('product_id');
        $baseline = [];
        $baselineTie = [];
        $perProductCandidates = [];
        $hasBenefit = [];
        $blockedByOffer = [];

        foreach ($groups as $productId => $group) {
            $best = null;
            foreach ($merchandise as $coupon) {
                if (! $coupon->isAvailableAt($audience, $at)
                    || ! $coupon->matchesMerchandiseLine($group->first()['product'])) {
                    continue;
                }

                if (! $group->contains(fn ($line) => $line['coupon_eligible'])) {
                    if ($group->contains(fn ($line) => ! empty($line['coupon_blocked_by_offer']))) {
                        $blockedByOffer[$coupon->code] = true;
                    }

                    continue;
                }

                $discount = $this->couponDiscountForProduct($coupon, $group, $audience);
                if ($discount <= 0) {
                    continue;
                }
                $hasBenefit[$coupon->code] = true;

                if ($best === null || $discount > $best['discount']
                    || ($discount === $best['discount'] && strcmp($coupon->code, $best['code']) < 0)) {
                    $best = ['code' => $coupon->code, 'discount' => $discount, 'coupon' => $coupon];
                }
            }

            if ($best !== null) {
                $baseline[$productId] = $best;
                $baselineTie[] = $best['code'];
                $perProductCandidates[$productId] = $best;
            }
        }

        $baselineTotal = array_sum(array_column($baseline, 'discount'));
        $fixedCandidate = null;
        foreach ($merchandise as $coupon) {
            $method = $coupon->methodForAudience($audience);
            if ($method !== 'fixed_order') {
                continue;
            }

            $eligibleSubtotal = 0;
            foreach ($groups as $productId => $group) {
                if (! $coupon->matchesMerchandiseLine($group->first()['product'])) {
                    continue;
                }
                if (! $group->contains(fn ($line) => $line['coupon_eligible'])) {
                    if ($group->contains(fn ($line) => ! empty($line['coupon_blocked_by_offer']))) {
                        $blockedByOffer[$coupon->code] = true;
                    }

                    continue;
                }
                $eligibleSubtotal += $group->where('coupon_eligible', true)->sum(
                    fn ($line) => (int) ($line['coupon_eligible_subtotal_agorot'] ?? $line['line_subtotal_agorot'])
                );
            }

            $discount = min((int) $coupon->valueForAudience($audience), $eligibleSubtotal);
            if ($discount <= 0) {
                continue;
            }
            $hasBenefit[$coupon->code] = true;

            if ($fixedCandidate === null || $discount > $fixedCandidate['discount']
                || ($discount === $fixedCandidate['discount'] && strcmp($coupon->code, $fixedCandidate['code']) < 0)) {
                $fixedCandidate = ['code' => $coupon->code, 'discount' => $discount, 'coupon' => $coupon];
            }
        }

        $selected = $perProductCandidates;
        $fixedSelected = false;
        sort($baselineTie);
        $tieKey = implode(',', $baselineTie);
        if ($fixedCandidate !== null
            && ($fixedCandidate['discount'] > $baselineTotal
                || ($fixedCandidate['discount'] === $baselineTotal
                    && strcmp($fixedCandidate['code'], $tieKey) < 0))) {
            $selected = [];
            $fixedSelected = true;
        }

        $applied = collect();
        $noBenefit = collect();
        $superseded = collect();
        $discountTotal = 0;

        if ($fixedSelected) {
            $fixed = $fixedCandidate['coupon'];
            $remaining = $fixedCandidate['discount'];
            $allocation = [];
            $eligibleGroups = collect();
            foreach ($groups as $productId => $group) {
                if (! $group->contains(fn ($line) => $line['coupon_eligible'])
                    || ! $fixed->matchesMerchandiseLine($group->first()['product'])) {
                    continue;
                }

                $subtotal = $group->where('coupon_eligible', true)->sum(
                    fn ($line) => (int) ($line['coupon_eligible_subtotal_agorot'] ?? $line['line_subtotal_agorot'])
                );
                if ($subtotal <= 0) {
                    continue;
                }
                $eligibleGroups->push([
                    'product_id' => (int) $productId,
                    'subtotal' => $subtotal,
                ]);
            }

            $eligibleSubtotal = $eligibleGroups->sum('subtotal');
            foreach ($eligibleGroups as $index => $eligibleGroup) {
                $isLast = $index === $eligibleGroups->count() - 1;
                $discount = $isLast
                    ? $remaining
                    : intdiv(
                        $remaining * $eligibleGroup['subtotal'],
                        $eligibleSubtotal,
                    );
                $discount = min($remaining, $eligibleGroup['subtotal'], max(0, $discount));
                $remaining -= $discount;
                $eligibleSubtotal -= $eligibleGroup['subtotal'];
                if ($discount > 0) {
                    $allocation[] = [
                        'product_id' => $eligibleGroup['product_id'],
                        'discount_agorot' => $discount,
                    ];
                }
            }

            $discountTotal = $fixedCandidate['discount'];
            $applied->push([
                'code' => $fixedCandidate['code'],
                'coupon_id' => $fixedCandidate['coupon']->id,
                'coupon_version' => $fixedCandidate['coupon']->version,
                'type' => 'merchandise',
                'discount_agorot' => $discountTotal,
                'allocation' => $allocation,
            ]);
        } else {
            foreach ($selected as $productId => $choice) {
                $discountTotal += $choice['discount'];
                $applied->push([
                    'code' => $choice['code'],
                    'coupon_id' => $choice['coupon']->id,
                    'coupon_version' => $choice['coupon']->version,
                    'type' => 'merchandise',
                    'discount_agorot' => $choice['discount'],
                    'allocation' => [['product_id' => (int) $productId, 'discount_agorot' => $choice['discount']]],
                ]);
            }
        }

        foreach ($merchandise as $coupon) {
            if ($applied->contains(fn ($a) => $a['code'] === $coupon->code)) {
                continue;
            }
            if (! ($hasBenefit[$coupon->code] ?? false)) {
                $reason = ($blockedByOffer[$coupon->code] ?? false)
                    ? 'blocked_by_promotional_offer'
                    : 'no_actual_discount';
                $noBenefit->push(['code' => $coupon->code, 'reason' => $reason]);

                continue;
            }
            $superseded->push(['code' => $coupon->code, 'reason' => 'superseded_by_better_coupon']);
        }

        return [
            'discount_agorot' => $discountTotal,
            'applied' => $applied,
            'no_benefit' => $noBenefit,
            'superseded' => $superseded,
        ];
    }

    private function couponDiscountForProduct(Coupon $coupon, Collection $lines, string $audience): int
    {
        $method = $coupon->methodForAudience($audience);
        $value = (int) $coupon->valueForAudience($audience);
        $discount = 0;

        foreach ($lines as $line) {
            if (! $line['coupon_eligible']) {
                continue;
            }
            $subtotal = (int) ($line['coupon_eligible_subtotal_agorot'] ?? $line['line_subtotal_agorot']);
            $qty = (int) ($line['coupon_eligible_quantity'] ?? $line['quantity']);
            if ($subtotal <= 0 || $qty <= 0) {
                continue;
            }
            $discount += match ($method) {
                'percentage' => $subtotal - Money::applyPercentageDiscount($subtotal, $value),
                'fixed_unit' => min($value * $qty, $subtotal),
                default => 0,
            };
        }

        return $discount;
    }

    /**
     * @param  Collection<int, Coupon>  $coupons
     * @return array<string, mixed>
     */
    private function allocateDelivery(
        Collection $coupons,
        int $deliveryFeeAgorot,
        ?string $deliveryRegion,
        string $audience,
        CarbonInterface $at
    ): array {
        $best = null;
        $hasBenefit = [];
        foreach ($coupons->filter(fn (Coupon $c) => $c->type === 'delivery') as $coupon) {
            if (! $coupon->isAvailableAt($audience, $at)
                || ! $coupon->matchesDeliveryRegion($deliveryRegion)) {
                continue;
            }

            $method = $coupon->methodForAudience($audience);
            $value = (int) $coupon->valueForAudience($audience);
            $discount = match ($method) {
                'percentage' => $deliveryFeeAgorot - Money::applyPercentageDiscount($deliveryFeeAgorot, $value),
                'fixed' => min($value, max(0, $deliveryFeeAgorot)),
                'free' => max(0, $deliveryFeeAgorot),
                default => 0,
            };

            if ($discount <= 0) {
                continue;
            }
            $hasBenefit[$coupon->code] = true;

            if ($best === null || $discount > $best['discount']
                || ($discount === $best['discount'] && strcmp($coupon->code, $best['code']) < 0)) {
                $best = ['code' => $coupon->code, 'discount' => $discount, 'coupon' => $coupon];
            }
        }

        $applied = collect();
        $noBenefit = collect();
        $superseded = collect();
        if ($best !== null) {
            $applied->push([
                'code' => $best['code'],
                'coupon_id' => $best['coupon']->id,
                'coupon_version' => $best['coupon']->version,
                'type' => 'delivery',
                'discount_agorot' => $best['discount'],
                'allocation' => [['delivery_fee_agorot' => $best['discount']]],
            ]);
        }

        foreach ($coupons->filter(fn (Coupon $c) => $c->type === 'delivery') as $coupon) {
            if ($best !== null && $coupon->code === $best['code']) {
                continue;
            }
            if (! ($hasBenefit[$coupon->code] ?? false)) {
                $noBenefit->push(['code' => $coupon->code, 'reason' => 'no_actual_discount']);

                continue;
            }
            $superseded->push(['code' => $coupon->code, 'reason' => 'superseded_by_better_coupon']);
        }

        return [
            'discount_agorot' => $best['discount'] ?? 0,
            'applied' => $applied,
            'no_benefit' => $noBenefit,
            'superseded' => $superseded,
        ];
    }

    /**
     * Reprice active reservations within the caller's locked order transaction.
     * Historical scoped reservations without recorded scope IDs cannot be
     * expanded to products that were not known to be eligible.
     */
    public function recalculateReserved(Order $order, User $actor, string $phone, int $fee, string $region): array
    {
        $phone = PhoneNumber::normalize($phone) ?? $phone;
        $items = $order->items()
            ->where('line_type', 'standard')
            ->with(['product' => fn ($query) => $query->withTrashed()->with('categories')])
            ->orderBy('id')
            ->get();
        $subtotal = $items->sum('line_subtotal_agorot');
        $reservations = CouponReservation::where('order_reference', $order->order_number)
            ->whereIn('state', ['reserved', 'consumed'])->orderBy('coupon_id')->get();
        $coupons = Coupon::whereIn('id', $reservations->pluck('coupon_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $eligible = collect();
        $audience = $order->customer_audience;
        foreach ($reservations as $reservation) {
            $terms = $reservation->snapshot;
            $limit = array_key_exists('per_phone_limit', $terms) ? $terms['per_phone_limit'] : $coupons->get($reservation->coupon_id)?->per_phone_limit;
            if ($reservation->phone_normalized !== $phone && $limit !== null) {
                $occupied = CouponReservation::where('coupon_id', $reservation->coupon_id)
                    ->where('phone_normalized', $phone)->whereIn('state', ['reserved', 'consumed'])
                    ->whereKeyNot($reservation->id)->lockForUpdate()->pluck('id')->count();
                if ($occupied >= $limit) {
                    continue;
                }
            }
            if ($subtotal < ($terms['minimum_merchandise_agorot'] ?? 0)) {
                continue;
            }
            $coupon = new Coupon;
            $coupon->forceFill([
                'id' => $reservation->coupon_id, 'status' => 'active', 'audience' => $audience,
                'code' => $terms['code'], 'type' => $terms['type'], 'scope_type' => $terms['scope_type'],
                'scope_regions' => $terms['scope_regions'] ?? [], 'scope_product_types' => $terms['scope_product_types'] ?? [],
                "{$audience}_method" => $terms['method'], "{$audience}_value" => $terms['value'],
            ]);
            $knownProducts = collect($terms['original_allocation'] ?? $terms['allocation'] ?? [])->pluck('product_id')
                ->merge($items->where('coupon_id', $reservation->coupon_id)->pluck('product_id'))->filter()->unique();
            if (in_array($coupon->scope_type, ['products', 'categories'], true)
                && ! array_key_exists('scope_product_ids', $terms)) {
                $coupon->scope_type = 'products';
            }
            $coupon->setRelation('products', collect($terms['scope_product_ids'] ?? $knownProducts)->map(fn ($id) => (object) ['id' => $id]));
            $coupon->setRelation('categories', collect($terms['scope_category_ids'] ?? [])->map(fn ($id) => (object) ['id' => $id]));
            $eligible->push($coupon);
        }

        $lines = $items->filter(fn ($item) => $item->product !== null)->map(function ($item) {
            [$eligibleSub, $eligibleQty, $blocked] = $this->resolveItemCouponEligibility($item);

            return [
                'variant_id' => $item->variant_id,
                'product_id' => $item->product_id,
                'product' => $item->product,
                'line_subtotal_agorot' => $item->line_subtotal_agorot,
                'quantity' => $item->quantity,
                'coupon_eligible' => $eligibleQty > 0,
                'coupon_eligible_subtotal_agorot' => $eligibleSub,
                'coupon_eligible_quantity' => $eligibleQty,
                'coupon_blocked_by_offer' => $blocked,
            ];
        })->all();
        $merchandise = $this->allocateMerchandise($eligible, $lines, $audience, now());
        $delivery = $this->allocateDelivery($eligible, $fee, $region, $audience, now());
        $applied = $merchandise['applied']->concat($delivery['applied']);
        $noBenefit = $merchandise['no_benefit']->concat($delivery['no_benefit'])->pluck('code');
        foreach ($reservations as $reservation) {
            $matches = $applied->where('coupon_id', $reservation->coupon_id);
            if ($matches->isEmpty() && (! $eligible->contains('id', $reservation->coupon_id)
                || $noBenefit->contains($reservation->snapshot['code']))) {
                if ($reservation->state === 'consumed') {
                    $reservation = $this->returnToReserved($reservation, $actor);
                }
                $this->release($reservation, 'Order edit invalidated coupon eligibility', $actor);

                continue;
            }
            $reservation->update([
                'phone_normalized' => $phone,
                'snapshot' => [...$reservation->snapshot,
                    'original_allocation' => $reservation->snapshot['original_allocation'] ?? $reservation->snapshot['allocation'] ?? [],
                    'allocation' => $matches->flatMap(fn ($entry) => $entry['allocation'])->values()->all(),
                    'total_discount_agorot' => $matches->sum('discount_agorot'),
                ],
            ]);
        }
        $this->applyOrderAllocations($order, $applied->all());

        return [$merchandise['discount_agorot'], $delivery['discount_agorot']];
    }

    public function applyOrderAllocations(Order $order, array $applied): void
    {
        $allocations = collect($applied)->where('type', 'merchandise')->flatMap(
            fn ($entry) => array_map(fn ($allocation) => [...$allocation, 'coupon_id' => $entry['coupon_id'], 'code' => $entry['code']], $entry['allocation'])
        )->keyBy('product_id');

        foreach ($order->items()->where('line_type', 'standard')->orderBy('id')->get()->groupBy('product_id') as $productId => $items) {
            $allocation = $allocations->get($productId);
            $remaining = (int) ($allocation['discount_agorot'] ?? 0);
            $eligibleMap = [];
            $subtotal = 0;
            foreach ($items as $item) {
                [$eligSub] = $this->resolveItemCouponEligibility($item);
                $eligibleMap[$item->id] = $eligSub;
                $subtotal += $eligSub;
            }
            foreach ($items as $item) {
                $discount = 0;
                $itemEligSub = $eligibleMap[$item->id] ?? 0;
                if ($itemEligSub > 0 && $subtotal > 0) {
                    $discount = intdiv($remaining * $itemEligSub, $subtotal);
                    $subtotal -= $itemEligSub;
                    $remaining -= $discount;
                }
                $item->update([
                    'coupon_id' => $discount > 0 ? $allocation['coupon_id'] : null,
                    'coupon_snapshot' => $discount > 0 ? ['code' => $allocation['code'], 'coupon_id' => $allocation['coupon_id']] : null,
                    'coupon_discount_agorot' => $discount,
                    'final_line_total_agorot' => $item->line_subtotal_agorot - $discount,
                ]);
            }
        }
    }

    /**
     * @param  OrderItem  $item
     * @return array{0:int, 1:int, 2:bool}
     */
    private function resolveItemCouponEligibility($item): array
    {
        if ($item->is_manual_price || $item->line_type === 'gift') {
            return [0, 0, false];
        }

        $snap = $item->promotional_offer_snapshot;
        if (is_array($snap) && isset($snap['segments']) && is_array($snap['segments'])) {
            $sub = 0;
            $qty = 0;
            $blocked = false;
            foreach ($snap['segments'] as $seg) {
                if (! empty($seg['coupon_eligible'])) {
                    $sub += (int) ($seg['subtotal_agorot'] ?? 0);
                    $qty += (int) ($seg['quantity'] ?? 0);
                } else {
                    $blocked = true;
                }
            }

            return [$sub, $qty, $blocked];
        }

        if (is_array($snap) && array_key_exists('allow_with_coupons', $snap)) {
            $qualQty = (int) ($snap['qualifying_quantity'] ?? $item->quantity);
            $regQty = max(0, $item->quantity - $qualQty);
            if ($snap['allow_with_coupons']) {
                return [$item->line_subtotal_agorot, $item->quantity, false];
            }
            $regSub = $item->final_unit_price_agorot * $regQty;

            return [min($item->line_subtotal_agorot, $regSub), $regQty, true];
        }

        return [$item->line_subtotal_agorot, $item->quantity, false];
    }

    private function couponSnapshot(Coupon $coupon, array $snapshot, string $audience, CarbonInterface $at): array
    {
        $couponSnapshot = [
            'coupon_id' => $coupon->id,
            'code' => $coupon->code,
            'type' => $coupon->type,
            'audience' => $audience,
            'method' => $coupon->methodForAudience($audience),
            'value' => $coupon->valueForAudience($audience),
            'scope_type' => $coupon->scope_type,
            'scope_product_types' => $coupon->scope_product_types,
            'scope_regions' => $coupon->scope_regions,
            'scope_product_ids' => $coupon->scope_type === 'products' ? $coupon->products()->pluck('products.id')->all() : [],
            'scope_category_ids' => $coupon->scope_type === 'categories' ? $coupon->categories()->pluck('categories.id')->all() : [],
            'per_phone_limit' => $coupon->per_phone_limit,
            'minimum_merchandise_agorot' => $coupon->minimum_merchandise_agorot,
            'starts_at' => $coupon->starts_at?->toIso8601String(),
            'ends_at' => $coupon->ends_at?->toIso8601String(),
            'reserved_at' => $at->toIso8601String(),
            'allocation' => $snapshot['allocation'] ?? [],
            'total_discount_agorot' => (int) ($snapshot['discount_agorot'] ?? $snapshot['total_discount_agorot'] ?? 0),
            'state_history' => [['state' => 'reserved', 'at' => $at->toIso8601String()]],
        ];

        return $couponSnapshot;
    }

    private function appendStateHistory(array $snapshot, string $state, CarbonInterface $at): array
    {
        $history = $snapshot['state_history'] ?? [];
        $history[] = ['state' => $state, 'at' => $at->toIso8601String()];
        $snapshot['state_history'] = $history;

        return $snapshot;
    }

    private function auditReservation(
        CouponReservation $reservation,
        ?User $actor,
        string $action,
        array $changes
    ): void {
        CouponAudit::create([
            'actor_id' => $actor?->id,
            'coupon_id' => $reservation->coupon_id,
            'reservation_id' => $reservation->id,
            'action' => $action,
            'changes' => $changes,
            'created_at' => now(),
        ]);
    }

    private function couponAttributes(array $data, User $actor, bool $isUpdate = false): array
    {
        $attributes = [
            'code' => Coupon::normalizeCode($data['code']),
            'name' => $data['name'],
            'description_ar' => $data['description_ar'] ?? null,
            'description_en' => $data['description_en'] ?? null,
            'description_he' => $data['description_he'] ?? null,
            'type' => $data['type'],
            'audience' => $data['audience'],
            'retail_method' => $data['retail_method'] ?? null,
            'retail_value' => $data['retail_value'] ?? null,
            'wholesale_method' => $data['wholesale_method'] ?? null,
            'wholesale_value' => $data['wholesale_value'] ?? null,
            'scope_type' => $data['scope_type'],
            'scope_product_types' => $data['scope_type'] === 'product_types' ? ($data['scope_product_types'] ?? []) : null,
            'scope_regions' => $data['scope_type'] === 'regions' ? ($data['scope_regions'] ?? []) : null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'per_phone_limit' => $data['per_phone_limit'] ?? null,
            'minimum_merchandise_agorot' => $data['minimum_merchandise_agorot'] ?? null,
            'status' => $data['status'] ?? 'active',
        ];

        if (! $isUpdate) {
            $attributes['created_by'] = $actor->id;
        }

        return $attributes;
    }

    private function syncScope(Coupon $coupon, array $data): void
    {
        $coupon->products()->sync($data['scope_type'] === 'products' ? ($data['product_ids'] ?? []) : []);
        $coupon->categories()->sync($data['scope_type'] === 'categories' ? ($data['category_ids'] ?? []) : []);
    }

    private function auditCoupon(Coupon $coupon, User $actor, string $action, array $changes): void
    {
        CouponAudit::create([
            'actor_id' => $actor->id,
            'coupon_id' => $coupon->id,
            'action' => $action,
            'changes' => $changes,
            'created_at' => now(),
        ]);
    }
}
