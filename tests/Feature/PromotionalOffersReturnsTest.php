<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferTarget;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\FinancialService;
use App\Services\OrderService;
use App\Services\OrderWorkflowService;
use App\Services\RefundService;
use App\Services\ReturnInquiryService;
use App\Support\ReturnPolicyGuidance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PromotionalOffersReturnsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::forceCreate([
            'name' => 'Owner',
            'username' => 'offers04_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        $this->sales = User::forceCreate([
            'name' => 'Sales Employee',
            'username' => 'offers04_sales_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => [
                'orders.view',
                'orders.change_tracking',
                'orders.edit_lines',
                'stock.view',
                'stock.review_returns',
                'refunds.request',
                'payments.view',
            ],
        ]);
    }

    public function test_sound_non_offer_product_return_and_offer_change_of_mind_rejection(): void
    {
        $regular = $this->makeProduct('Regular Perfume', '100.00', 10);
        $promoProduct = $this->makeProduct('Promo Perfume', '100.00', 10);
        $vRegular = $regular->variants->first();
        $vPromo = $promoProduct->variants->first();

        $offer = PromotionalOffer::create([
            'name_ar' => 'عرض كمية',
            'name_en' => '2 For 160',
            'name_he' => 'מבצע',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => ['required_quantity' => 2, 'fixed_total_price_agorot' => 16000],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $offer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $promoProduct->id,
        ]);

        $order = $this->createDeliveredOrder([
            ['variant_id' => $vRegular->id, 'quantity' => 1],
            ['variant_id' => $vPromo->id, 'quantity' => 2],
        ]);

        $regularItem = $order->items()->where('variant_id', $vRegular->id)->firstOrFail();
        $promoItem = $order->items()->where('variant_id', $vPromo->id)->firstOrFail();

        $inquiries = app(ReturnInquiryService::class);

        // 1. Sound non-offer item must be unopened
        try {
            $inquiries->record($this->sales, $order, [
                'idempotency_key' => 'unopened-check',
                'request_type' => 'return',
                'reason_category' => 'change_of_mind',
                'unopened_confirmed' => false,
                'description' => 'Customer changed mind',
                'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
                'items' => [$regularItem->id => 1],
            ]);
            $this->fail('Expected ValidationException when unopened_confirmed is false.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // 2. Sound non-offer item succeeds when unopened_confirmed = true (customer bears shipping)
        $soundInquiry = $inquiries->record($this->sales, $order, [
            'idempotency_key' => 'sound-return-1',
            'request_type' => 'return',
            'reason_category' => 'change_of_mind',
            'unopened_confirmed' => true,
            'description' => 'Unopened sealed return',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$regularItem->id => 1],
        ]);
        $this->assertSame('customer', $soundInquiry->shipping_bearer);

        // 3. Offer item CANNOT be returned/exchanged for change_of_mind
        $this->expectException(ValidationException::class);
        $inquiries->record($this->sales, $order, [
            'idempotency_key' => 'offer-change-mind-blocked',
            'request_type' => 'return',
            'reason_category' => 'change_of_mind',
            'unopened_confirmed' => true,
            'description' => 'Changed mind on promo item',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$promoItem->id => 1],
        ]);
    }

    public function test_defective_offer_item_late_report_and_mandatory_reason_with_store_shipping(): void
    {
        $promoProduct = $this->makeProduct('Promo Perfume', '100.00', 10);
        $vPromo = $promoProduct->variants->first();

        $offer = PromotionalOffer::create([
            'name_ar' => 'عرض',
            'name_en' => '2 For 160',
            'name_he' => 'מבצע',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => ['required_quantity' => 2, 'fixed_total_price_agorot' => 16000],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $offer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $promoProduct->id,
        ]);

        $order = $this->createDeliveredOrder([['variant_id' => $vPromo->id, 'quantity' => 2]]);
        $order->update(['delivered_at' => now()->subDays(3)]);
        $promoItem = $order->items()->firstOrFail();

        // Mandatory reason enforced on HTTP store
        $this->actingAs($this->sales)
            ->post(route('admin.orders.return_inquiries.store', $order), [
                'idempotency_key' => 'missing-reason',
                'request_type' => 'exchange',
                'reason_category' => 'defect',
                'description' => '',
                'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
                'items' => [$promoItem->id => 1],
            ])
            ->assertSessionHasErrors('description');

        // Reported 72 hours after delivery (past 6h guidance) -> NOT auto-rejected, store bears shipping!
        $lateReport = now();
        $this->assertTrue(ReturnPolicyGuidance::late($order->delivered_at, $lateReport, 'exchange', 'defect'));
        $this->assertNull(ReturnPolicyGuidance::late($order->delivered_at, $lateReport, 'exchange', 'store_error'));

        $inquiry = app(ReturnInquiryService::class)->record($this->sales, $order, [
            'idempotency_key' => 'late-defect-offer',
            'request_type' => 'exchange',
            'reason_category' => 'defect',
            'description' => 'Sprayer broken upon opening for inspection',
            'reported_at' => $lateReport->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$promoItem->id => 1],
        ]);

        $this->assertSame('pending', $inquiry->status);
        $this->assertSame('store', $inquiry->shipping_bearer);
    }

    public function test_gift_retention_on_exchange_and_partial_return_vs_full_return_and_defective_gift_exchange(): void
    {
        $perfume = $this->makeProduct('Perfume', '100.00', 10);
        $gift = $this->makeProduct('Gift Mini', '30.00', 1); // 1 in stock after order takes 1 -> 0 left!
        $altGift = $this->makeProduct('Alt Gift', '30.00', 5);
        $vPerfume = $perfume->variants->first();
        $vGift = $gift->variants->first();
        $vAltGift = $altGift->variants->first();

        $giftOffer = PromotionalOffer::create([
            'name_ar' => 'هدية',
            'name_en' => 'Buy 2 Get 1 Gift',
            'name_he' => 'מתנה',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'buy_x_get_y_gift',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => [
                'buy_quantity' => 2,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_selection_mode' => 'automatic',
            ],
            'allow_with_coupons' => true,
            'created_by' => $this->owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $perfume->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'gift',
            'target_type' => 'variant',
            'variant_id' => $vGift->id,
        ]);

        // Order 2+2 = 4 units (Wait: wholesale or incense to buy 4; let's use incense to avoid 2-per-size cap!)
        $incense = $this->makeProduct('Incense', '100.00', 10, 'incense');
        $vIncense = $incense->variants->first();
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $incense->id,
        ]);

        // Buy 4 incense -> gets 2 gifts? Make gift stock = 2 initially so 1 order takes 1? No, buy 3 incense -> 1 gift!
        // Remaining 2 after returning 1 still satisfies buy_quantity = 2 -> customer keeps gift!
        // Returning 2 leaves 1 < 2 -> gift must be returned!
        $vGift->update(['stock_quantity' => 1]);
        $order = $this->createDeliveredOrder([['variant_id' => $vIncense->id, 'quantity' => 3]]);

        // Edit the offer AFTER order creation -> historical snapshot must still govern return evaluation!
        $giftOffer->update([
            'rule_config' => [
                'buy_quantity' => 5,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_selection_mode' => 'automatic',
            ],
        ]);

        $stdItem = $order->items()->where('line_type', 'standard')->firstOrFail();
        $giftItem = $order->items()->where('line_type', 'gift')->firstOrFail();
        $inquiries = app(ReturnInquiryService::class);

        // 1. Exchange 1 defective incense -> customer keeps gift
        $exchangeInquiry = $inquiries->record($this->sales, $order, [
            'idempotency_key' => 'exch-keep-gift',
            'request_type' => 'exchange',
            'reason_category' => 'defect',
            'description' => 'Damaged box on 1 incense',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$stdItem->id => 1],
        ]);
        $this->assertFalse($exchangeInquiry->gift_return_required);

        // 2. Partial return of 1 incense (remaining 2 >= original buy_quantity 2) -> gift kept!
        $partialReturn = $inquiries->record($this->sales, $order, [
            'idempotency_key' => 'ret-keep-gift',
            'request_type' => 'return',
            'reason_category' => 'defect',
            'description' => '1 incense defective, returning',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$stdItem->id => 1],
        ]);
        $this->assertFalse($partialReturn->gift_return_required);

        // 3. Return 2 incense (remaining 1 < original buy_quantity 2) -> gift_return_required = true!
        $fullBreakReturn = $inquiries->record($this->sales, $order, [
            'idempotency_key' => 'ret-break-gift',
            'request_type' => 'return',
            'reason_category' => 'defect',
            'description' => '2 incense defective, returning',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$stdItem->id => 2],
        ]);
        $this->assertTrue($fullBreakReturn->gift_return_required);

        // 4. Exchange defective gift alone; original gift is OOS (0 left), so system marks awaiting_customer_agreement, then fulfills agreed alternative gift!
        $giftExchange = $inquiries->record($this->sales, $order, [
            'idempotency_key' => 'exch-gift-alone',
            'request_type' => 'exchange',
            'reason_category' => 'defect',
            'description' => 'Gift bottle leaked',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$giftItem->id => 1],
        ]);
        $inquiries->decide($this->sales, $giftExchange, ['decision' => 'approved', 'reason' => 'Confirmed gift leak']);
        $giftLine = $giftExchange->items->firstOrFail();

        $awaiting = $inquiries->fulfillReplacement($this->sales, $giftExchange, $giftLine, [
            'idempotency_key' => 'rep-gift-oos',
            'quantity' => 1,
            'notes' => 'Attempt same gift replacement',
        ]);
        $this->assertSame('awaiting_customer_agreement', $awaiting->replacement_status);
        $this->assertSame(0, $vGift->fresh()->stock_quantity);

        $fulfilled = $inquiries->fulfillReplacement($this->sales, $giftExchange, $giftLine, [
            'idempotency_key' => 'rep-gift-alt',
            'quantity' => 1,
            'replacement_variant_id' => $vAltGift->id,
            'notes' => 'Customer agreed to Alt Gift',
        ]);
        $this->assertSame('fulfilled', $fulfilled->replacement_status);
        $this->assertSame(4, $vAltGift->fresh()->stock_quantity);
    }

    public function test_inspection_restores_only_resalable_stock_idempotently_and_refund_requires_manager(): void
    {
        $product = $this->makeProduct('Perfume', '100.00', 10);
        $variant = $product->variants->first();
        $order = $this->createDeliveredOrder([['variant_id' => $variant->id, 'quantity' => 2]], true); // paid in full (220.00)
        $item = $order->items()->firstOrFail();

        $inquiries = app(ReturnInquiryService::class);
        $inquiry = $inquiries->record($this->sales, $order, [
            'idempotency_key' => 'inspect-test',
            'request_type' => 'return',
            'reason_category' => 'defect',
            'description' => '1 broken, 1 unopened',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$item->id => 2],
        ]);
        $inquiries->decide($this->sales, $inquiry, ['decision' => 'approved', 'reason' => 'Approved return']);
        $line = $inquiry->items()->firstOrFail();

        // Stock is still 8 before physical receipt/inspection
        $this->assertSame(8, $variant->fresh()->stock_quantity);

        // Receive & inspect: 1 resalable, 1 damaged -> only +1 added to stock (8 -> 9)
        $inspectPayload = [
            'idempotency_key' => 'inspect-batch-1',
            'received_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'inspection_notes' => '1 sealed resalable, 1 leaking damaged',
            'items' => [
                $line->id => ['resalable_quantity' => 1, 'damaged_quantity' => 1],
            ],
        ];
        $inquiries->receiveAndInspect($this->sales, $inquiry, $inspectPayload);
        $this->assertSame(9, $variant->fresh()->stock_quantity);

        // Replaying same inspection idempotency key does NOT double-restore stock
        $inquiries->receiveAndInspect($this->sales, $inquiry->fresh(), $inspectPayload);
        $this->assertSame(9, $variant->fresh()->stock_quantity);

        // Escalate agreed refund (100.00) by sales employee
        $escalated = $inquiries->escalateRefund($this->sales, $inquiry->fresh(), [
            'agreed_refund_amount' => '100.00',
            'reason' => 'Agreed refund for 1 unit',
        ]);
        $review = $escalated->refundReview;
        $this->assertSame(10000, $review->requested_amount_agorot);

        // Sales employee CANNOT approve or execute refund (403 Forbidden)
        $this->actingAs($this->sales)
            ->post(route('admin.refund_reviews.decide', $review), [
                'decision' => 'approved',
                'approved_amount' => '100.00',
                'notes' => 'Self-approve attempt',
            ])
            ->assertForbidden();

        // Owner approves and completes refund manually
        app(RefundService::class)->decideReview($this->owner, $review, 'approved', '100.00', 'Approved by owner');
        $refund = app(RefundService::class)->completeRefund($this->owner, $review->fresh(), [
            'method' => 'cash',
            'reason' => 'Manual cash refund completed',
            'idempotency_key' => 'refund-complete-1',
        ]);
        $this->assertSame(10000, $refund->amount_agorot);
        $this->assertSame(10000, $order->fresh()->refunded_amount_agorot);
    }

    private function makeProduct(string $name, string $retailPrice, int $stock, string $productType = 'perfume'): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "R4-{$suffix}",
            'product_type' => $productType,
            'name_ar' => $name,
            'name_en' => $name,
            'name_he' => $name,
            'slug_ar' => "r4-ar-{$suffix}",
            'slug_en' => "r4-en-{$suffix}",
            'slug_he' => "r4-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "R4-SKU-{$suffix}",
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => $retailPrice,
                'wholesale_price' => '70.00',
                'is_active' => true,
            ]],
        ]);
        $product->variants->first()->update(['stock_quantity' => $stock]);

        return $product->refresh()->load('variants');
    }

    private function createDeliveredOrder(array $lines, bool $paid = false): Order
    {
        $orders = app(OrderService::class);
        $workflow = app(OrderWorkflowService::class);
        $financials = app(FinancialService::class);

        $quote = $orders->quote($lines, [], null, 'west_bank');
        $order = $orders->create([
            'source' => 'website',
            'language' => 'en',
            'full_name' => 'Return Test Buyer',
            'country_calling_code' => '+970',
            'phone' => '599111222',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'idempotency_key' => 'order-'.uniqid(),
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
            'lines' => $lines,
            'codes' => [],
        ], null, hash('sha256', uniqid()), 'en');

        $workflow->confirm($this->owner, $order->fresh(), $order->version);
        if ($paid) {
            OrderPayment::create([
                'order_id' => $order->id,
                'recorded_by' => $this->owner->id,
                'type' => 'payment',
                'method' => 'cash',
                'amount_agorot' => $order->final_total_agorot,
                'payment_reference' => 'CASH-'.uniqid(),
                'paid_at' => now(),
            ]);
            $financials->syncOrderFinancials($order->fresh(), $this->owner);
        }
        $order->refresh();
        $workflow->transitionStatus($this->owner, $order, 'delivered', $order->version);

        return $order->fresh(['items']);
    }
}
