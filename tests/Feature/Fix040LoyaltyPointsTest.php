<?php

namespace Tests\Feature;

use App\Models\DeliveryRegion;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyPointMovement;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderStatus;
use App\Models\User;
use App\Services\FinancialService;
use App\Services\LoyaltyPointsService;
use App\Services\OrderWorkflowService;
use App\Services\RefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Fix040LoyaltyPointsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private User $merchant;

    private DeliveryRegion $region;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-loyalty@bw.test',
            'username' => 'owner_loyalty',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $this->owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        $this->customer = User::create([
            'name' => 'Retail Customer',
            'email' => 'retail-loyalty@bw.test',
            'username' => 'retail_loyalty',
            'phone' => '0599000111',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'customer',
            'active' => true,
        ]);
        $this->customer->forceFill(['account_type' => 'customer', 'active' => true])->save();

        $this->merchant = User::create([
            'name' => 'Wholesale Merchant',
            'email' => 'merchant-loyalty@bw.test',
            'username' => 'merchant_loyalty',
            'phone' => '0599000222',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'merchant',
            'merchant_status' => 'approved',
            'active' => true,
        ]);
        $this->merchant->forceFill([
            'account_type' => 'merchant',
            'merchant_status' => 'approved',
            'active' => true,
        ])->save();

        $this->region = DeliveryRegion::create([
            'identifier' => 'ramallah',
            'name_ar' => 'رام الله',
            'name_en' => 'Ramallah',
            'name_he' => 'רמאללה',
            'delivery_fee_agorot' => 2000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        foreach ([
            ['code' => 'new', 'fulfillment_semantics' => 'pending'],
            ['code' => 'confirmed', 'fulfillment_semantics' => 'confirmed'],
            ['code' => 'delivered', 'fulfillment_semantics' => 'delivered'],
            ['code' => 'canceled', 'fulfillment_semantics' => 'canceled'],
        ] as $st) {
            OrderStatus::firstOrCreate(
                ['code' => $st['code']],
                [
                    'name_ar' => $st['code'],
                    'name_en' => $st['code'],
                    'name_he' => $st['code'],
                    'fulfillment_semantics' => $st['fulfillment_semantics'],
                    'is_system' => true,
                    'active' => true,
                    'sort_order' => 1,
                ]
            );
        }
    }

    private function makeOrder(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'BW-LOY-'.random_int(100000, 999999),
            'customer_user_id' => $this->customer->id,
            'customer_audience' => 'retail',
            'customer_name' => $this->customer->name,
            'phone_normalized' => '0599000111',
            'phone_display' => '0599000111',
            'delivery_region_id' => $this->region->id,
            'delivery_region_snapshot' => ['identifier' => 'ramallah', 'name_en' => 'Ramallah', 'delivery_fee_agorot' => 2000],
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'language' => 'ar',
            'source' => 'web',
            'status' => 'new',
            'payment_status' => 'unpaid',
            'original_merchandise_agorot' => 15575,
            'delivery_fee_agorot' => 2000,
            'final_total_agorot' => 17575,
            'paid_amount_agorot' => 0,
            'refunded_amount_agorot' => 0,
            'currency' => 'ILS',
            'accepted_quote_fingerprint' => 'test-fp-'.random_int(100000, 999999),
            'policy_accepted_at' => now(),
            'submitted_at' => now(),
        ], $overrides));
    }

    private function markFullyPaid(Order $order): Order
    {
        OrderPayment::create([
            'order_id' => $order->id,
            'payment_reference' => 'PAY-'.random_int(100000, 999999),
            'amount_agorot' => $order->final_total_agorot,
            'currency' => 'ILS',
            'method' => 'cash',
            'paid_at' => now(),
            'recorded_by' => $this->owner->id,
            'status' => 'valid',
        ]);

        return app(FinancialService::class)->syncOrderFinancials($order->fresh(), $this->owner);
    }

    public function test_disabled_by_default_and_no_retroactive_points_for_historical_orders(): void
    {
        $service = app(LoyaltyPointsService::class);
        $this->assertFalse($service->settings()->enabled);

        $oldOrder = $this->makeOrder([
            'status' => 'confirmed',
            'submitted_at' => now()->subDay(),
        ]);
        $this->markFullyPaid($oldOrder);

        $this->assertDatabaseCount('loyalty_point_movements', 0);

        // Enable system now
        $service->updateSettings(['enabled' => true, 'show_retail' => true, 'show_wholesale' => false], $this->owner);

        // Re-evaluating historical order must still award 0
        $service->evaluateOrderForAward($oldOrder->fresh(), $this->owner);
        $this->assertDatabaseCount('loyalty_point_movements', 0);
    }

    public function test_floor_calculation_excludes_delivery_and_requires_confirmed_and_paid_idempotently(): void
    {
        $service = app(LoyaltyPointsService::class);
        $service->updateSettings(['enabled' => true, 'show_retail' => true, 'show_wholesale' => false], $this->owner);

        // Order: 155.75 ILS merchandise + 20 ILS delivery = 175.75 ILS => 155 points
        $order = $this->makeOrder([
            'submitted_at' => now()->addSecond(),
        ]);

        // 1. Created only -> 0 points
        $service->evaluateOrderForAward($order, $this->owner);
        $this->assertDatabaseCount('loyalty_point_movements', 0);

        // 2. Confirmed only (still unpaid) -> 0 points
        $order->update(['status' => 'confirmed']);
        $service->evaluateOrderForAward($order->fresh(), $this->owner);
        $this->assertDatabaseCount('loyalty_point_movements', 0);

        // 3. Fully paid -> awards 155 points
        $this->markFullyPaid($order);

        $account = LoyaltyAccount::where('user_id', $this->customer->id)->firstOrFail();
        $this->assertSame(155, $account->balance_points);
        $this->assertSame(155, $account->total_earned_points);

        // 4. Duplicate evaluation must not double-award
        $service->evaluateOrderForAward($order->fresh(), $this->owner);
        $service->evaluateOrderForAward($order->fresh(), $this->owner);
        $this->assertSame(155, $account->fresh()->balance_points);
        $this->assertSame(1, LoyaltyPointMovement::where('order_id', $order->id)->count());
    }

    public function test_paid_first_then_confirmed_awards_points_and_guest_orders_never_earn(): void
    {
        $service = app(LoyaltyPointsService::class);
        $service->updateSettings(['enabled' => true], $this->owner);

        $order = $this->makeOrder([
            'original_merchandise_agorot' => 20000,
            'delivery_fee_agorot' => 0,
            'final_total_agorot' => 20000,
            'submitted_at' => now()->addSecond(),
        ]);

        // Paid first while status = new -> 0 points
        $this->markFullyPaid($order);
        $this->assertDatabaseCount('loyalty_point_movements', 0);

        // Now confirmed -> 200 points
        $order->update(['status' => 'confirmed']);
        $service->evaluateOrderForAward($order->fresh(), $this->owner);
        $this->assertSame(200, LoyaltyAccount::where('user_id', $this->customer->id)->value('balance_points'));

        // Guest order -> 0 points
        $guestOrder = $this->makeOrder([
            'customer_user_id' => null,
            'wholesale_account_id' => null,
            'status' => 'confirmed',
            'submitted_at' => now()->addSeconds(2),
        ]);
        $this->markFullyPaid($guestOrder);
        $this->assertSame(0, LoyaltyPointMovement::where('order_id', $guestOrder->id)->count());
    }

    public function test_wholesale_background_accrual_and_visibility_isolation(): void
    {
        $service = app(LoyaltyPointsService::class);
        $service->updateSettings(['enabled' => true, 'show_retail' => true, 'show_wholesale' => false], $this->owner);

        $order = $this->makeOrder([
            'customer_user_id' => null,
            'wholesale_account_id' => $this->merchant->id,
            'customer_audience' => 'wholesale',
            'original_merchandise_agorot' => 30000,
            'delivery_fee_agorot' => 2000,
            'final_total_agorot' => 32000,
            'status' => 'confirmed',
            'submitted_at' => now()->addSecond(),
        ]);
        $this->markFullyPaid($order);

        // Accrued in background
        $this->assertSame(300, LoyaltyAccount::where('user_id', $this->merchant->id)->value('balance_points'));

        // Merchant cannot access /account/points while hidden
        $this->actingAs($this->merchant)->get(route('account.points'))->assertForbidden();
        $this->actingAs($this->merchant)->get(route('account.overview'))->assertOk()->assertDontSee(route('account.points'));

        // Enable wholesale visibility
        $service->updateSettings(['show_wholesale' => true], $this->owner);

        $this->actingAs($this->merchant)->get(route('account.points'))
            ->assertOk()
            ->assertSee('300');
    }

    public function test_partial_refund_and_cancellation_and_settlement_recoupment(): void
    {
        $service = app(LoyaltyPointsService::class);
        $service->updateSettings(['enabled' => true], $this->owner);

        $order = $this->makeOrder([
            'original_merchandise_agorot' => 20000,
            'delivery_fee_agorot' => 0,
            'final_total_agorot' => 20000,
            'status' => 'confirmed',
            'submitted_at' => now()->addSecond(),
        ]);
        $this->markFullyPaid($order);

        $account = LoyaltyAccount::where('user_id', $this->customer->id)->firstOrFail();
        $this->assertSame(200, $account->balance_points);

        // Manual deduct 150 points so remaining balance is 50
        $service->manualAdjust($this->customer, 'deduct', 150, 'Admin deduction test', $this->owner);
        $this->assertSame(50, $account->fresh()->balance_points);

        // Partial refund of 100 ILS (10000 agorot) -> should reverse 100 points.
        // Available balance is 50 -> balance becomes 0, pending_settlement_points becomes 50!
        $refundService = app(RefundService::class);
        $review = $refundService->requestReview($this->owner, $order->fresh(), [
            'requested_amount' => '100.00',
            'reason' => 'Partial refund',
        ]);
        $review = $refundService->decideReview($this->owner, $review, 'approved', '100.00', 'Approved');

        $refundService->completeRefund($this->owner, $review, [
            'method' => 'cash',
            'reason' => 'Partial refund completed',
        ]);

        $account->refresh();
        $this->assertSame(0, $account->balance_points);
        $this->assertSame(50, $account->pending_settlement_points);

        // Now cancel the order -> remaining 100 points on order reversed into settlement (not double deducting the 100 already refunded!)
        app(OrderWorkflowService::class)->cancel($this->owner, $order->fresh(), 'Customer canceled', $order->fresh()->version, 'canceled');

        $account->refresh();
        $this->assertSame(0, $account->balance_points);
        $this->assertSame(150, $account->pending_settlement_points);

        // Next order earns 200 points -> 150 recouped, 50 credited!
        $order2 = $this->makeOrder([
            'original_merchandise_agorot' => 20000,
            'delivery_fee_agorot' => 0,
            'final_total_agorot' => 20000,
            'status' => 'confirmed',
            'submitted_at' => now()->addSeconds(3),
        ]);
        $this->markFullyPaid($order2);

        $account->refresh();
        $this->assertSame(50, $account->balance_points);
        $this->assertSame(0, $account->pending_settlement_points);
    }

    public function test_admin_endpoints_permissions_and_excel_export(): void
    {
        $service = app(LoyaltyPointsService::class);
        $service->updateSettings(['enabled' => true, 'show_retail' => true], $this->owner);

        // Unprivileged customer cannot access admin loyalty
        $this->actingAs($this->customer)->get(route('admin.loyalty.index'))->assertForbidden();

        // Owner can adjust points via AJAX and export Excel
        $this->actingAs($this->owner)
            ->postJson(route('admin.loyalty.adjust', $this->customer), [
                'type' => 'add',
                'points' => 120,
                'reason' => 'Bonus points',
            ])
            ->assertOk()
            ->assertJsonPath('account.balance_points', 120);

        // Manual deduct exceeding balance fails validation
        $this->expectException(ValidationException::class);
        $service->manualAdjust($this->customer, 'deduct', 500, 'Too much', $this->owner);
    }

    public function test_admin_excel_export_downloads_successfully(): void
    {
        $service = app(LoyaltyPointsService::class);
        $service->manualAdjust($this->customer, 'add', 50, 'Export test', $this->owner);

        $response = $this->actingAs($this->owner)->get(route('admin.loyalty.export'));
        $response->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
    }
}
