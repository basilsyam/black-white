<?php

namespace Tests\Feature;

use App\Events\FinancialTransactionRecorded;
use App\Models\CouponReservation;
use App\Models\FinancialAudit;
use App\Models\Order;
use App\Models\Product;
use App\Models\RefundReview;
use App\Models\TransferAccount;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CouponService;
use App\Services\FinancialService;
use App\Services\InventoryService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PaymentsAndRefundsTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_fin_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_fin_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => $permissions,
        ]);
    }

    private function makeProduct(User $owner, string $retail = '180.00'): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "FIN-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Perfume {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "fin-ar-{$suffix}",
            'slug_en' => "fin-en-{$suffix}",
            'slug_he' => "fin-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "FIN-SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => $retail,
                    'wholesale_price' => '120.00',
                    'is_active' => true,
                ],
            ],
        ]);
        app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', 10, 'Initial');

        return $product->fresh(['variants']);
    }

    private function makeOrder(User $owner, string $retail = '180.00', array $codes = []): Order
    {
        $product = $this->makeProduct($owner, $retail);
        $lines = [['variant_id' => $product->variants->first()->id, 'quantity' => 1]];
        $orders = app(OrderService::class);
        $quote = $orders->quote($lines, $codes, null, 'west_bank', '+970599123456');

        // west_bank delivery fee = 20.00 -> total = 180 + 20 = 200.00 ILS
        return $orders->create([
            'lines' => $lines,
            'codes' => $codes,
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Financial Customer',
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => 'Bldg 5',
            'quote_fingerprint' => $quote['fingerprint'],
            'idempotency_key' => 'fin-ord-'.uniqid(),
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ], null, 'scope-'.uniqid(), 'ar');
    }

    public function test_transfer_accounts_partial_multiple_payments_and_excess_acknowledgment(): void
    {
        Event::fake([FinancialTransactionRecorded::class]);
        $owner = $this->makeOwner();
        $order = $this->makeOrder($owner, '180.00'); // Total = 200.00 ILS

        // Create active & disabled transfer accounts
        $this->actingAs($owner)->post('/admin/transfer-accounts', [
            'internal_name' => 'Arab Bank Main',
            'bank_name' => 'Arab Bank',
            'account_holder' => 'Black & White',
            'account_number' => '123456789',
            'is_active' => '1',
        ])->assertRedirect();

        $activeAcc = TransferAccount::where('internal_name', 'Arab Bank Main')->firstOrFail();

        $disabledAcc = TransferAccount::create([
            'internal_name' => 'Old Bank',
            'bank_name' => 'Old',
            'account_holder' => 'B&W',
            'account_number' => '000',
            'is_active' => false,
        ]);

        // Disabled transfer account is rejected
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '50.00',
            'method' => 'transfer',
            'transfer_account_id' => $disabledAcc->id,
        ])->assertSessionHasErrors('transfer_account_id');

        // 1st payment: 80.00 cash -> partial
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '80.00',
            'method' => 'cash',
            'idempotency_key' => 'pay-1',
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame('partial', $order->payment_status);
        $this->assertSame(8000, $order->paid_amount_agorot);
        // Payment does NOT confirm order or deduct stock
        $this->assertSame('new', $order->status);

        // Idempotent retry does not create duplicate payment
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version - 1,
            'amount' => '80.00',
            'method' => 'cash',
            'idempotency_key' => 'pay-1',
        ])->assertRedirect();
        $this->assertSame(1, $order->payments()->count());

        // Overpayment without acknowledgment is blocked
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '150.00',
            'method' => 'transfer',
            'transfer_account_id' => $activeAcc->id,
        ])->assertSessionHasErrors('excess_acknowledged');

        // 2nd payment: 150.00 transfer with excess_acknowledged = 1 -> paid + overpayment_detected
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '150.00',
            'method' => 'transfer',
            'transfer_account_id' => $activeAcc->id,
            'excess_acknowledged' => '1',
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertTrue($order->overpayment_detected);
        $this->assertSame(23000, $order->paid_amount_agorot);

        $summary = app(FinancialService::class)->summary($order);
        $this->assertSame(3000, $summary['excess_agorot']);
        $this->assertSame(0, $summary['outstanding_agorot']);
    }

    public function test_payment_correction_voiding_and_refund_consistency_guard(): void
    {
        $owner = $this->makeOwner();
        $order = $this->makeOrder($owner, '180.00'); // 200.00 ILS

        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '200.00',
            'method' => 'cash',
        ])->assertRedirect();

        $payment = $order->payments()->firstOrFail();

        // Correct payment amount from 200.00 to 150.00
        $this->actingAs($owner)->patch("/admin/payments/{$payment->id}", [
            'version' => $payment->version,
            'amount' => '150.00',
            'method' => 'cash',
            'reason' => 'Typo during entry',
        ])->assertRedirect();

        $this->assertSame('partial', $order->fresh()->payment_status);
        $this->assertSame(15000, $order->fresh()->paid_amount_agorot);

        // Voiding payment makes order unpaid
        $this->actingAs($owner)->post("/admin/payments/{$payment->id}/void", [
            'version' => $payment->fresh()->version,
            'reason' => 'Duplicate entry',
        ])->assertRedirect();

        $this->assertSame('voided', $payment->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame(0, $order->fresh()->paid_amount_agorot);
        $this->assertTrue(FinancialAudit::where('action', 'payment_voided')->exists());
    }

    public function test_refund_workflow_single_refund_rule_and_stale_approval_detection(): void
    {
        $owner = $this->makeOwner();
        $requester = $this->makeEmployee(['orders.view', 'payments.view', 'refunds.request']);
        $order = $this->makeOrder($owner, '180.00'); // 200.00 ILS

        // Record 200.00 cash
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '200.00',
            'method' => 'cash',
        ])->assertRedirect();

        // Cancel order
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/cancel", [
            'version' => $order->fresh()->version,
            'reason' => 'Customer canceled',
        ])->assertRedirect();

        // Employee requests refund review
        $this->actingAs($requester)->post("/admin/orders/{$order->id}/refund-reviews", [
            'requested_amount' => '200.00',
            'reason' => 'Full refund for canceled order',
        ])->assertRedirect();

        $review = RefundReview::where('order_id', $order->id)->firstOrFail();

        // Duplicate active refund review is blocked with 409
        $this->actingAs($requester)->post("/admin/orders/{$order->id}/refund-reviews", [
            'requested_amount' => '200.00',
            'reason' => 'Duplicate request',
        ])->assertStatus(409);

        // Unauthorized employee cannot decide refund
        $this->actingAs($requester)->post("/admin/refund-reviews/{$review->id}/decide", [
            'decision' => 'approved',
            'approved_amount' => '200.00',
        ])->assertForbidden();

        // Owner approves partial refund (150.00 of 200.00) -> requires decision notes
        $this->actingAs($owner)->post("/admin/refund-reviews/{$review->id}/decide", [
            'decision' => 'approved',
            'approved_amount' => '150.00',
        ])->assertSessionHasErrors('decision_notes');

        $this->actingAs($owner)->post("/admin/refund-reviews/{$review->id}/decide", [
            'decision' => 'approved',
            'approved_amount' => '150.00',
            'decision_notes' => '50 ILS delivery fee retained',
        ])->assertRedirect();

        // Approval alone does NOT count as refunded money
        $this->assertSame(0, $order->fresh()->refunded_amount_agorot);

        // Complete refund
        $this->actingAs($owner)->post("/admin/refund-reviews/{$review->id}/complete", [
            'method' => 'cash',
            'reason' => 'Cash returned to customer',
            'idempotency_key' => 'ref-key-1',
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(15000, $order->refunded_amount_agorot);
        $this->assertSame(5000, $order->paid_amount_agorot); // Net retained = 50.00 ILS
        $this->assertSame('partially_refunded', $order->payment_status);
        $this->assertSame('partial', $order->refund->classification);

        // Second refund request after completed refund is blocked
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/refund-reviews", [
            'requested_amount' => '50.00',
            'reason' => 'Second refund attempt',
        ])->assertSessionHasErrors('refund');

        // Voiding payment that completed refund depends on is blocked
        $payment = $order->payments()->firstOrFail();
        $this->actingAs($owner)->post("/admin/payments/{$payment->id}/void", [
            'version' => $payment->version,
            'reason' => 'Try void after refund',
        ])->assertSessionHasErrors('payment');
    }

    public function test_coupon_consumption_requires_both_full_payment_and_delivery(): void
    {
        $owner = $this->makeOwner();
        app(CouponService::class)->createCoupon($owner, [
            'code' => 'FIN20',
            'name' => 'Fin 20',
            'type' => 'merchandise',
            'audience' => 'retail',
            'scope_type' => 'all',
            'retail_enabled' => true,
            'retail_method' => 'fixed_order',
            'retail_value' => 2000,
            'status' => 'active',
        ]);

        // 180 - 20 coupon + 20 delivery = 180.00 ILS
        $order = $this->makeOrder($owner, '180.00', ['FIN20']);
        $reservation = CouponReservation::where('order_reference', $order->order_number)->firstOrFail();
        $this->assertSame('reserved', $reservation->state);

        // Confirm & deliver while unpaid -> coupon stays reserved
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/confirm", ['version' => $order->version])->assertRedirect();
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/transition", [
            'status' => 'delivered',
            'version' => $order->fresh()->version,
        ])->assertRedirect();
        $this->assertSame('reserved', $reservation->fresh()->state);

        // Record full payment 180.00 -> delivered + paid => coupon becomes consumed!
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->fresh()->financial_version,
            'amount' => '180.00',
            'method' => 'cash',
        ])->assertRedirect();
        $this->assertSame('consumed', $reservation->fresh()->state);

        // Correct payment down to 100.00 -> no longer fully paid => coupon returns to reserved!
        $payment = $order->payments()->firstOrFail();
        $this->actingAs($owner)->patch("/admin/payments/{$payment->id}", [
            'version' => $payment->version,
            'amount' => '100.00',
            'method' => 'cash',
            'reason' => 'Short cash',
        ])->assertRedirect();
        $this->assertSame('reserved', $reservation->fresh()->state);
    }

    public function test_financial_permissions_and_order_total_changes(): void
    {
        $owner = $this->makeOwner();
        $viewOnly = $this->makeEmployee(['orders.view', 'payments.view']);
        $order = $this->makeOrder($owner, '180.00'); // 200.00

        $this->actingAs($viewOnly)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '200.00',
            'method' => 'cash',
        ])->assertForbidden();

        // Full payment 200.00
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->financial_version,
            'amount' => '200.00',
            'method' => 'cash',
        ])->assertRedirect();

        // Increase delivery fee by changing region to inside_israel (70.00 vs 20.00 -> total 250.00)
        $this->actingAs($owner)->confirmOrderPatch("/admin/orders/{$order->id}/customer", [
            'version' => $order->fresh()->version,
            'customer_name' => $order->customer_name,
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'delivery_region_id' => 'inside_israel',
            'governorate' => 'Haifa',
            'street' => 'St 1',
            'building_identifier' => 'B1',
        ])->assertOk();

        $order->refresh();
        $this->assertSame('partial', $order->payment_status);
        $this->assertSame(5000, app(FinancialService::class)->summary($order)['outstanding_agorot']);

        // Reporting aggregates check
        $aggregates = app(FinancialService::class)->reportingAggregates();
        $this->assertSame(20000, $aggregates['gross_received_agorot']);
        $this->assertSame(20000, $aggregates['cash_received_agorot']);
        $this->assertSame(0, $aggregates['transfer_received_agorot']);
    }
}
