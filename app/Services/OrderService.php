<?php

namespace App\Services;

use App\Events\OrderSubmitted;
use App\Exceptions\OrderQuoteChangedException;
use App\Models\Coupon;
use App\Models\DeliveryRegion;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderIdempotency;
use App\Models\OrderItem;
use App\Models\User;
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
    ) {}

    /**
     * @param  array<int, array{variant_id:int, quantity:int}>  $lines
     * @return array<string, mixed>
     */
    public function quote(
        array $lines,
        array $codes,
        ?User $user,
        string $deliveryRegionId,
        ?string $phone = null,
        ?CarbonInterface $at = null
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
        );
        $quote['delivery_region'] = [
            'id' => $region->identifier,
            'name' => $region->localized('name'),
            'fee_agorot' => $region->delivery_fee_agorot,
        ];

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
        );
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Invalid phone number.']);
        }

        $payloadHash = hash('sha256', json_encode([
            'lines' => $data['lines'],
            'codes' => $data['codes'],
            'delivery_region_id' => $data['delivery_region_id'],
            'full_name' => $data['full_name'],
            'country_calling_code' => $data['country_calling_code'],
            'phone' => $data['phone'],
            'governorate' => $data['governorate'],
            'street' => $data['street'],
            'building_identifier' => $data['building_identifier'],
            'additional_address' => $data['additional_address'] ?? null,
            'delivery_instructions' => $data['delivery_instructions'] ?? null,
            'customer_notes' => $data['customer_notes'] ?? null,
            'quote_fingerprint' => $data['quote_fingerprint'],
            'language' => $language,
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

        $quote = $this->quote(
            $data['lines'],
            $data['codes'],
            $user,
            $data['delivery_region_id'],
            $phone,
        );

        if (! hash_equals($quote['fingerprint'], $data['quote_fingerprint'])) {
            throw new OrderQuoteChangedException($quote);
        }

        if ($quote['has_unavailable_lines']) {
            throw ValidationException::withMessages([
                'lines' => 'One or more cart lines are unavailable.',
            ]);
        }

        try {
            return DB::transaction(function () use ($data, $user, $scopeHash, $language, $phone, $quote, $payloadHash) {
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

                $order = $this->persistOrder($data, $user, $language, $phone, $quote);
                $idempotency->update([
                    'order_id' => $order->id,
                    'state' => 'completed',
                    'completed_at' => now(),
                ]);

                DB::afterCommit(fn () => OrderSubmitted::dispatch($order->id));

                return $order;
            }, 5);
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
        array $quote
    ): Order {
        $currentQuote = $this->quote(
            $data['lines'],
            $data['codes'],
            $user,
            $data['delivery_region_id'],
            $phone,
        );
        if (! hash_equals($currentQuote['fingerprint'], $quote['fingerprint'])) {
            throw new OrderQuoteChangedException($currentQuote);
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
            'customer_audience' => $quote['audience'],
            'customer_name' => $data['full_name'],
            'phone_normalized' => $phone,
            'phone_display' => trim($data['country_calling_code'].' '.$data['phone']),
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
            'merchandise_coupon_discount_agorot' => (int) $quote['merchandise_discount_agorot'],
            'delivery_fee_agorot' => (int) $quote['delivery_fee_agorot'],
            'delivery_coupon_discount_agorot' => (int) $quote['delivery_discount_agorot'],
            'final_total_agorot' => (int) $quote['final_order_total_agorot'],
            'currency' => 'ILS',
            'accepted_quote_fingerprint' => $quote['fingerprint'],
            'submitted_at' => now(),
        ]);

        $this->createItems($order, $quote);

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
        $couponAllocations = collect($quote['applied'])
            ->flatMap(fn (array $applied) => collect($applied['allocation'] ?? [])
                ->map(fn (array $allocation) => [
                    'coupon_id' => $applied['coupon_id'] ?? null,
                    'code' => $applied['code'],
                    'product_id' => $allocation['product_id'] ?? null,
                    'discount_agorot' => (int) ($allocation['discount_agorot'] ?? 0),
                ]))
            ->whereNotNull('product_id')
            ->groupBy('product_id');

        $couponModels = Coupon::query()
            ->whereIn('id', $couponAllocations->flatten(1)->pluck('coupon_id')->filter()->unique()->all())
            ->get()->keyBy('id');

        $lineGroups = collect($quote['lines'])->groupBy('product_id');
        $couponDiscountByVariant = [];
        foreach ($lineGroups as $productId => $lines) {
            $allocation = $couponAllocations->get($productId);
            if ($allocation === null || $allocation->isEmpty()) {
                continue;
            }

            $allocationItem = $allocation->first();
            $remaining = (int) $allocationItem['discount_agorot'];
            $productSubtotal = $lines->sum('line_subtotal_agorot');
            foreach ($lines->values() as $index => $line) {
                $isLast = $index === $lines->count() - 1;
                $discount = $isLast
                    ? $remaining
                    : intdiv(
                        $remaining * (int) $line['line_subtotal_agorot'] + intdiv($productSubtotal, 2),
                        $productSubtotal,
                    );
                $discount = min($remaining, (int) $line['line_subtotal_agorot'], max(0, $discount));
                $couponDiscountByVariant[$line['variant_id']] = $discount;
                $remaining -= $discount;
            }
        }

        foreach ($quote['lines'] as $line) {
            $allocation = $couponAllocations->get($line['product_id']);
            $couponDiscount = 0;
            $couponId = null;
            $couponSnapshot = null;

            if ($allocation !== null && $allocation->isNotEmpty()) {
                $allocationItem = $allocation->first();
                $couponId = $allocationItem['coupon_id'];
                $couponDiscount = $couponDiscountByVariant[$line['variant_id']] ?? 0;
                $couponModel = $couponModels->get($couponId);
                $couponSnapshot = $couponModel === null ? null : [
                    'coupon_id' => $couponModel->id,
                    'code' => $couponModel->code,
                    'type' => $couponModel->type,
                    'method' => $couponModel->methodForAudience($quote['audience']),
                    'value' => $couponModel->valueForAudience($quote['audience']),
                    'scope_type' => $couponModel->scope_type,
                ];
            }

            $lineTotal = max(0, (int) $line['line_subtotal_agorot'] - $couponDiscount);
            $finalUnit = intdiv($lineTotal, (int) $line['quantity']);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'],
                'sku' => $line['sku'],
                'product_type' => $line['product_type'],
                'product_name' => $line['product_name'],
                'variant_name' => $line['variant_name'],
                'quantity' => $line['quantity'],
                'original_unit_price_agorot' => $line['original_unit_price_agorot'],
                'promotional_unit_price_agorot' => $line['promotional_unit_price_agorot'],
                'final_unit_price_agorot' => $finalUnit,
                'line_subtotal_agorot' => $line['line_subtotal_agorot'],
                'offer_id' => $line['offer_id'],
                'offer_snapshot' => $line['offer_id'] === null ? null : [
                    'offer_id' => $line['offer_id'],
                    'name' => $line['offer_name'],
                    'version' => $line['offer_version'],
                    'collection_type' => $line['offer_collection_type'],
                ],
                'coupon_id' => $couponId,
                'coupon_snapshot' => $couponSnapshot,
                'coupon_discount_agorot' => $couponDiscount,
                'final_line_total_agorot' => $lineTotal,
                'currency' => 'ILS',
            ]);
        }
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
            ])->values()->all(),
            'merchandise_coupon_discount_agorot' => $order->merchandise_coupon_discount_agorot,
            'delivery_coupon_discount_agorot' => $order->delivery_coupon_discount_agorot,
            'delivery_fee_agorot' => $order->delivery_fee_agorot,
            'final_total_agorot' => $order->final_total_agorot,
        ];
    }
}
