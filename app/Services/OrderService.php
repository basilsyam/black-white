<?php

namespace App\Services;

use App\Events\OrderSubmitted;
use App\Exceptions\OrderQuoteChangedException;
use App\Models\DeliveryRegion;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderIdempotency;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\WholesaleSetting;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Support\PricingAudience;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OrderService
{
    public function __construct(
        private CouponService $coupons,
        private PricingAudience $audience,
        private PromotionalOfferEngine $promotionalOffers,
    ) {}

    /**
     * @param  array<int, array{variant_id:int, quantity:int}>  $lines
     * @param  array<string, mixed>  $promoOptions
     * @return array<string, mixed>
     */
    public function quote(
        array $lines,
        array $codes,
        ?User $user,
        string $deliveryRegionId,
        ?string $phone = null,
        ?CarbonInterface $at = null,
        array $promoOptions = []
    ): array {
        $region = DeliveryRegion::query()
            ->where('identifier', $deliveryRegionId)
            ->where('is_active', true)
            ->first();
        if ($region === null) {
            throw ValidationException::withMessages(['delivery_region_id' => 'Invalid delivery region.']);
        }

        $quote = $this->coupons->quote(
            $lines,
            $codes,
            $user,
            $phone,
            $region->delivery_fee_agorot,
            $region->identifier,
            $at,
            $promoOptions,
        );
        $quote['delivery_region'] = [
            'id' => $region->identifier,
            'name' => $region->localized('name'),
            'fee_agorot' => $region->delivery_fee_agorot,
        ];

        $setting = WholesaleSetting::current();
        $minAgorot = $quote['audience'] === 'wholesale' ? $setting->effectiveMinimumAgorot() : 0;
        $qualifyingAgorot = max(0, (int) $quote['merchandise_subtotal_agorot'] - (int) $quote['merchandise_discount_agorot']);
        $remainingAgorot = max(0, $minAgorot - $qualifyingAgorot);
        $meetsMinimum = $minAgorot === 0 || $qualifyingAgorot >= $minAgorot;

        $quote['wholesale_minimum'] = [
            'enabled' => $minAgorot > 0,
            'min_order_agorot' => $minAgorot,
            'qualifying_subtotal_agorot' => $qualifyingAgorot,
            'remaining_agorot' => $remainingAgorot,
            'meets_minimum' => $meetsMinimum,
            'percent' => $minAgorot > 0 ? min(100, (int) floor(($qualifyingAgorot * 100) / $minAgorot)) : 100,
            'version' => (int) $setting->version,
            'currency' => $setting->currency ?? 'ILS',
        ];

        if ($minAgorot > 0) {
            $quote['fingerprint'] = hash('sha256', $quote['fingerprint'].'|wsmin:'.$minAgorot.':'.$setting->version);
        }

        return $quote;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $user, string $scopeHash, string $language): Order
    {
        $phone = PhoneNumber::normalizeWithCallingCode(
            $data['country_calling_code'],
            $data['phone'],
            $data['phone_region'] ?? null,
        );
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Invalid phone number.']);
        }

        $promoOptions = [
            'gift_selections' => $data['gift_selections'] ?? [],
            'selected_offer_ids' => $data['selected_offer_ids'] ?? [],
            'declined_offer_ids' => $data['declined_offer_ids'] ?? [],
        ];

        $payloadHash = hash('sha256', json_encode([
            'lines' => $data['lines'],
            'codes' => $data['codes'],
            'gift_selections' => $promoOptions['gift_selections'],
            'selected_offer_ids' => $promoOptions['selected_offer_ids'],
            'declined_offer_ids' => $promoOptions['declined_offer_ids'],
            'delivery_region_id' => $data['delivery_region_id'],
            'full_name' => $data['full_name'],
            'country_calling_code' => $data['country_calling_code'],
            'phone' => $data['phone'],
            'phone_e164' => $phone,
            'payment_method' => $data['payment_method'] ?? 'cash_on_delivery',
            'governorate' => $data['governorate'],
            'street' => $data['street'],
            'building_identifier' => $data['building_identifier'],
            'additional_address' => $data['additional_address'] ?? null,
            'delivery_instructions' => $data['delivery_instructions'] ?? null,
            'customer_notes' => $data['customer_notes'] ?? null,
            'quote_fingerprint' => $data['quote_fingerprint'],
            'language' => $language,
            'terms_version' => $data['terms_version'] ?? null,
            'returns_version' => $data['returns_version'] ?? null,
            'privacy_version' => $data['privacy_version'] ?? null,
        ], JSON_THROW_ON_ERROR));

        $existing = OrderIdempotency::query()
            ->where('scope_hash', $scopeHash)
            ->where('idempotency_key', $data['idempotency_key'])
            ->first();
        if ($existing !== null) {
            if (! hash_equals($existing->payload_hash, $payloadHash)) {
                throw new ConflictHttpException('The idempotency key was reused with a different payload.');
            }
            if ($existing->order_id !== null) {
                return $existing->order()->firstOrFail();
            }

            throw new ConflictHttpException('The order submission is already in progress.');
        }

        if (($data['policy_acknowledged'] ?? false) !== true && ($data['policy_acknowledged'] ?? null) !== '1' && ($data['policy_acknowledged'] ?? null) !== 1) {
            throw ValidationException::withMessages(['policy_acknowledged' => __('c01.ack_required')]);
        }
        foreach (config('policy.versions') as $key => $version) {
            if (($data[$key.'_version'] ?? null) !== $version) {
                throw new ConflictHttpException(__('c01.policy_changed'));
            }
        }

        $quote = $this->quote(
            $data['lines'],
            $data['codes'],
            $user,
            $data['delivery_region_id'],
            $phone,
            null,
            $promoOptions,
        );

        if (! hash_equals($quote['fingerprint'], $data['quote_fingerprint'])) {
            throw new OrderQuoteChangedException($quote);
        }

        if ($quote['has_unavailable_lines']) {
            throw ValidationException::withMessages([
                'lines' => 'One or more cart lines are unavailable.',
            ]);
        }

        if (! empty($quote['has_blocking_promotional_issues'])) {
            $firstIssue = $quote['promotional_blocking_issues'][0]['message']
                ?? __('promotional_offers.cart.review_offer_requirements');
            throw ValidationException::withMessages([
                'promotional_offers' => $firstIssue,
            ]);
        }

        if (($quote['wholesale_minimum']['enabled'] ?? false) && ! ($quote['wholesale_minimum']['meets_minimum'] ?? true)) {
            throw ValidationException::withMessages([
                'wholesale_minimum' => __('f18.minimum.below_error', [
                    'minimum' => Money::fromAgorot((int) $quote['wholesale_minimum']['min_order_agorot']),
                    'remaining' => Money::fromAgorot((int) $quote['wholesale_minimum']['remaining_agorot']),
                ]),
            ]);
        }

        try {
            return DB::transaction(function () use ($data, $user, $scopeHash, $language, $phone, $quote, $payloadHash, $promoOptions) {
                $existing = OrderIdempotency::query()
                    ->where('scope_hash', $scopeHash)
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if (! hash_equals($existing->payload_hash, $payloadHash)) {
                        throw new ConflictHttpException('The idempotency key was reused with a different payload.');
                    }
                    if ($existing->order_id !== null) {
                        return $existing->order()->firstOrFail();
                    }

                    throw new ConflictHttpException('The order submission is already in progress.');
                }

                $idempotency = OrderIdempotency::create([
                    'scope_hash' => $scopeHash,
                    'idempotency_key' => $data['idempotency_key'],
                    'payload_hash' => $payloadHash,
                    'state' => 'pending',
                ]);

                $order = $this->persistOrder($data, $user, $language, $phone, $quote, $promoOptions);
                $idempotency->update([
                    'order_id' => $order->id,
                    'state' => 'completed',
                    'completed_at' => now(),
                ]);

                DB::afterCommit(fn () => OrderSubmitted::dispatch($order->id));

                return $order;
            }, 5);
        } catch (ValidationException $exception) {
            if (array_key_exists('promotional_offers', $exception->errors())) {
                $freshQuote = $this->quote(
                    $data['lines'],
                    $data['codes'],
                    $user,
                    $data['delivery_region_id'],
                    $phone,
                    null,
                    $promoOptions,
                );
                if (! hash_equals($freshQuote['fingerprint'], $data['quote_fingerprint'])) {
                    throw new OrderQuoteChangedException($freshQuote);
                }
            }

            throw $exception;
        } catch (QueryException $exception) {
            if (! str_contains((string) $exception->getCode(), '23000')) {
                throw $exception;
            }

            $existing = OrderIdempotency::query()
                ->where('scope_hash', $scopeHash)
                ->where('idempotency_key', $data['idempotency_key'])
                ->firstOrFail();
            if (! hash_equals($existing->payload_hash, $payloadHash)) {
                throw new ConflictHttpException('The idempotency key was reused with a different payload.');
            }
            if ($existing->order_id === null) {
                throw new ConflictHttpException('The order submission is already in progress.');
            }

            return $existing->order()->firstOrFail();
        }
    }

    private function persistOrder(
        array $data,
        ?User $user,
        string $language,
        string $phone,
        array $quote,
        array $promoOptions = []
    ): Order {
        $currentQuote = $this->quote(
            $data['lines'],
            $data['codes'],
            $user,
            $data['delivery_region_id'],
            $phone,
            null,
            $promoOptions,
        );
        if (! hash_equals($currentQuote['fingerprint'], $quote['fingerprint'])) {
            throw new OrderQuoteChangedException($currentQuote);
        }
        if (! empty($currentQuote['has_blocking_promotional_issues'])) {
            $firstIssue = $currentQuote['promotional_blocking_issues'][0]['message']
                ?? __('promotional_offers.cart.review_offer_requirements');
            throw ValidationException::withMessages([
                'promotional_offers' => $firstIssue,
            ]);
        }
        if (($currentQuote['wholesale_minimum']['enabled'] ?? false) && ! ($currentQuote['wholesale_minimum']['meets_minimum'] ?? true)) {
            throw ValidationException::withMessages([
                'wholesale_minimum' => __('f18.minimum.below_error', [
                    'minimum' => Money::fromAgorot((int) $currentQuote['wholesale_minimum']['min_order_agorot']),
                    'remaining' => Money::fromAgorot((int) $currentQuote['wholesale_minimum']['remaining_agorot']),
                ]),
            ]);
        }
        $quote = $currentQuote;

        $region = DeliveryRegion::query()
            ->where('identifier', $data['delivery_region_id'])
            ->where('is_active', true)
            ->lockForUpdate()
            ->firstOrFail();

        $order = Order::create([
            'order_number' => $this->uniqueOrderNumber(),
            'wholesale_account_id' => $quote['audience'] === 'wholesale' ? $user?->id : null,
            'customer_user_id' => ($user !== null && $user->account_type === 'customer' && $user->active) ? $user->id : null,
            'customer_audience' => $quote['audience'],
            'customer_name' => $data['full_name'],
            'phone_normalized' => $phone,
            'phone_display' => $phone,
            'payment_method' => $data['payment_method'] ?? 'cash_on_delivery',
            'delivery_region_id' => $region->id,
            'delivery_region_snapshot' => [
                'identifier' => $region->identifier,
                'name_ar' => $region->name_ar,
                'name_en' => $region->name_en,
                'name_he' => $region->name_he,
                'fee_agorot' => $region->delivery_fee_agorot,
            ],
            'governorate' => $data['governorate'],
            'street' => $data['street'],
            'building_identifier' => $data['building_identifier'],
            'additional_address' => $data['additional_address'] ?? null,
            'delivery_instructions' => $data['delivery_instructions'] ?? null,
            'customer_notes' => $data['customer_notes'] ?? null,
            'language' => $language,
            'source' => 'website',
            'status' => 'new',
            'version' => 1,
            'financial_version' => 1,
            'payment_status' => 'unpaid',
            'original_merchandise_agorot' => $this->originalMerchandise($quote),
            'offer_discount_agorot' => $this->offerDiscount($quote),
            'promotional_offer_discount_agorot' => (int) ($quote['promotional_discount_agorot'] ?? 0),
            'merchandise_coupon_discount_agorot' => (int) $quote['merchandise_discount_agorot'],
            'delivery_fee_agorot' => (int) $quote['delivery_fee_agorot'],
            'delivery_coupon_discount_agorot' => (int) $quote['delivery_discount_agorot'],
            'final_total_agorot' => (int) $quote['final_order_total_agorot'],
            'currency' => 'ILS',
            'accepted_quote_fingerprint' => $quote['fingerprint'],
            'promotional_offers_snapshot' => ! empty($quote['promotional_offers']) ? $quote['promotional_offers'] : null,
            'submitted_at' => now(),
            'policy_accepted_at' => now(),
            'terms_version' => $data['terms_version'],
            'returns_version' => $data['returns_version'],
            'privacy_version' => $data['privacy_version'],
        ]);

        $region->refresh();
        if ((int) $region->delivery_fee_agorot !== (int) $quote['delivery_fee_agorot']) {
            throw new OrderQuoteChangedException($this->quote(
                $data['lines'],
                $data['codes'],
                $user,
                $data['delivery_region_id'],
                $phone,
                null,
                $promoOptions,
            ));
        }

        $this->createItems($order, $quote);

        app(OrderInvoiceService::class)->issueForOrder($order);

        if (! empty($quote['promotional_offers'])) {
            $this->promotionalOffers->reserveForOrder(
                $order,
                $quote['promotional_offers'],
                $quote['lines'],
                $quote['gift_lines'] ?? [],
                $user,
                $phone,
            );
        }

        $couponCodes = collect($quote['applied'])->pluck('code')->all();
        if ($couponCodes !== []) {
            $this->coupons->reserve(
                $couponCodes,
                $order->order_number,
                $quote,
                $quote['audience'] === 'wholesale' ? $user : null,
                $phone,
            );
        }

        OrderHistory::create([
            'order_id' => $order->id,
            'actor_id' => null,
            'status' => 'new',
            'action' => 'order_submitted',
            'changes' => [
                'source' => 'website',
                'audience' => $quote['audience'],
                'final_total_agorot' => $quote['final_order_total_agorot'],
            ],
            'created_at' => now(),
        ]);

        NotificationOutbox::create([
            'order_id' => $order->id,
            'purpose' => 'initial_whatsapp_receipt',
            'state' => 'pending',
            'payload' => $this->receiptPayload($order, $quote),
        ]);

        return $order->load(['items', 'deliveryRegion']);
    }

    private function createItems(Order $order, array $quote): void
    {
        foreach ($quote['lines'] as $line) {
            OrderItem::create([
                'order_id' => $order->id,
                'line_type' => 'standard',
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'],
                'sku' => $line['sku'],
                'product_type' => $line['product_type'],
                'product_name' => $line['product_name'],
                'variant_name' => $line['variant_name'],
                'quantity' => $line['quantity'],
                'original_unit_price_agorot' => $line['original_unit_price_agorot'],
                'promotional_unit_price_agorot' => $line['promotional_unit_price_agorot'],
                'final_unit_price_agorot' => $line['promotional_unit_price_agorot'],
                'line_subtotal_agorot' => $line['line_subtotal_agorot'],
                'offer_id' => $line['offer_id'],
                'offer_snapshot' => $line['offer_id'] === null ? null : [
                    'offer_id' => $line['offer_id'],
                    'name' => $line['offer_name'],
                    'version' => $line['offer_version'],
                    'collection_type' => $line['offer_collection_type'],
                ],
                'promotional_offer_id' => $line['promotional_offer_id'] ?? null,
                'promotional_offer_discount_agorot' => (int) ($line['promotional_offer_discount_agorot'] ?? 0),
                'promotional_offer_snapshot' => $line['promotional_offer_snapshot'] ?? null,
                'coupon_discount_agorot' => 0,
                'final_line_total_agorot' => $line['line_subtotal_agorot'],
                'currency' => 'ILS',
            ]);
        }

        foreach ($quote['gift_lines'] ?? [] as $giftLine) {
            OrderItem::create([
                'order_id' => $order->id,
                'line_type' => 'gift',
                'product_id' => $giftLine['product_id'],
                'variant_id' => $giftLine['variant_id'],
                'sku' => $giftLine['sku'],
                'product_type' => $giftLine['product_type'],
                'product_name' => $giftLine['product_name'],
                'variant_name' => $giftLine['variant_name'],
                'quantity' => $giftLine['quantity'],
                'original_unit_price_agorot' => $giftLine['original_unit_price_agorot'],
                'promotional_unit_price_agorot' => $giftLine['promotional_unit_price_agorot'],
                'final_unit_price_agorot' => 0,
                'line_subtotal_agorot' => 0,
                'offer_id' => $giftLine['offer_id'] ?? null,
                'offer_snapshot' => ($giftLine['offer_id'] ?? null) === null ? null : [
                    'offer_id' => $giftLine['offer_id'],
                    'name' => $giftLine['offer_name'] ?? null,
                    'version' => $giftLine['offer_version'] ?? 0,
                    'collection_type' => $giftLine['offer_collection_type'] ?? null,
                ],
                'promotional_offer_id' => $giftLine['promotional_offer_id'] ?? null,
                'promotional_offer_discount_agorot' => (int) ($giftLine['promotional_offer_discount_agorot'] ?? 0),
                'promotional_offer_snapshot' => $giftLine['promotional_offer_snapshot'] ?? null,
                'coupon_discount_agorot' => 0,
                'final_line_total_agorot' => 0,
                'currency' => 'ILS',
            ]);
        }

        $this->coupons->applyOrderAllocations($order, $quote['applied']);
    }

    private function originalMerchandise(array $quote): int
    {
        return collect($quote['lines'])->sum(
            fn (array $line) => Money::multiply($line['original_unit_price_agorot'], $line['quantity'])
        );
    }

    private function offerDiscount(array $quote): int
    {
        return collect($quote['lines'])->sum(
            fn (array $line) => Money::multiply(
                $line['original_unit_price_agorot'] - $line['promotional_unit_price_agorot'],
                $line['quantity'],
            )
        );
    }

    private function uniqueOrderNumber(): string
    {
        do {
            $number = 'BW-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }

    private function receiptPayload(Order $order, array $quote): array
    {
        return [
            'order_number' => $order->order_number,
            'language' => $order->language,
            'customer_name' => $order->customer_name,
            'phone_normalized' => $order->phone_normalized,
            'lines' => collect($quote['lines'])->map(fn (array $line) => [
                'product_name' => $line['product_name'],
                'variant_name' => $line['variant_name'],
                'quantity' => $line['quantity'],
                'is_gift' => false,
            ])->concat(collect($quote['gift_lines'] ?? [])->map(fn (array $gLine) => [
                'product_name' => $gLine['product_name'],
                'variant_name' => $gLine['variant_name'],
                'quantity' => $gLine['quantity'],
                'is_gift' => true,
            ]))->values()->all(),
            'promotional_offer_discount_agorot' => $order->promotional_offer_discount_agorot,
            'merchandise_coupon_discount_agorot' => $order->merchandise_coupon_discount_agorot,
            'delivery_coupon_discount_agorot' => $order->delivery_coupon_discount_agorot,
            'delivery_fee_agorot' => $order->delivery_fee_agorot,
            'final_total_agorot' => $order->final_total_agorot,
        ];
    }
}
