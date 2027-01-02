<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderIdempotency;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\ReturnPolicyGuidance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class C01PolicyUxTest extends TestCase
{
    use RefreshDatabase;

    private function orderData(): array
    {
        $product = Product::create(['internal_code' => 'C01-P', 'product_type' => 'gift_box', 'name_ar' => 'صندوق', 'name_en' => 'Box', 'name_he' => 'קופסה', 'slug_ar' => 'c01-ar', 'slug_en' => 'c01-en', 'slug_he' => 'c01-he', 'publication_status' => 'published', 'published_at' => now()]);
        $variant = $product->variants()->create(['sku' => 'C01-V', 'label_ar' => 'صندوق', 'label_en' => 'Box', 'label_he' => 'קופסה', 'retail_price_agorot' => 10000, 'wholesale_price_agorot' => 8000, 'stock_quantity' => 5, 'is_active' => true]);
        $lines = [['variant_id' => $variant->id, 'quantity' => 2]];
        $quote = app(OrderService::class)->quote($lines, [], null, 'west_bank', '+970599123456');

        return [
            'lines' => $lines, 'codes' => [], 'delivery_region_id' => 'west_bank', 'full_name' => 'Customer',
            'country_calling_code' => '+970', 'phone_region' => 'PS', 'phone' => '0599123456',
            'payment_method' => 'cash_on_delivery', 'governorate' => 'Ramallah', 'street' => 'Main', 'building_identifier' => '1',
            'quote_fingerprint' => $quote['fingerprint'], 'idempotency_key' => 'c01-order-1',
            'policy_acknowledged' => true, 'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'), 'privacy_version' => config('policy.versions.privacy'),
        ];
    }

    public function test_checkout_requires_current_policy_and_keeps_idempotent_order(): void
    {
        $data = $this->orderData();
        $http = array_merge($data, ['cart' => json_encode(['lines' => $data['lines'], 'codes' => []])]);
        unset($http['lines'], $http['codes']);
        $this->postJson(route('checkout.store'), array_diff_key($http, ['policy_acknowledged' => true]))->assertUnprocessable();
        $this->postJson(route('checkout.store'), array_merge($http, ['policy_acknowledged' => '0']))->assertUnprocessable();
        $this->postJson(route('checkout.store'), array_merge($http, ['terms_version' => 'old']))->assertStatus(409);
        $this->postJson(route('checkout.store'), $http)->assertCreated();
        $this->assertDatabaseCount('orders', 1);
        $order = Order::firstOrFail();
        $this->assertNotNull($order->policy_accepted_at);
        $this->assertSame(config('policy.versions.terms'), $order->terms_version);
        config()->set('policy.versions.terms', 'next-release');
        $this->postJson(route('checkout.store'), $http)->assertStatus(409);
        $retry = app(OrderService::class)->create($data, null, OrderIdempotency::firstOrFail()->scope_hash, 'en');
        $this->assertSame($order->id, $retry->id);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_return_inquiry_uses_actual_report_time_and_never_changes_finance(): void
    {
        $data = $this->orderData();
        $order = app(OrderService::class)->create($data, null, hash('sha256', 'c01-session'), 'en');
        $order->update(['submitted_at' => now()->subHours(3)]);
        $owner = User::forceCreate(['name' => 'Owner', 'username' => 'owner_c01', 'password' => bcrypt('SecretPass123!'), 'account_type' => 'owner', 'active' => true]);
        $item = $order->items->first();
        $this->actingAs($owner);
        $report = now()->subHours(2);
        $payload = ['idempotency_key' => 'inquiry-1', 'request_type' => 'defect', 'description' => 'Broken seal', 'reported_at' => $report->timezone('Asia/Hebron')->format('Y-m-d\TH:i'), 'items' => [$item->id => 1]];
        $this->post(route('admin.orders.return_inquiries.store', $order), $payload)->assertRedirect();
        $this->post(route('admin.orders.return_inquiries.store', $order), $payload)->assertRedirect();
        $this->assertDatabaseCount('order_return_inquiries', 1);
        $inquiry = $order->returnInquiries()->firstOrFail();
        $this->assertSame('pending', $inquiry->status);
        $this->assertSame($owner->id, $inquiry->recorded_by);
        $this->post(route('admin.return_inquiries.decide', $inquiry), ['decision' => 'rejected'])->assertSessionHasErrors('reason');
        $this->post(route('admin.return_inquiries.decide', $inquiry), ['decision' => 'approved', 'reason' => 'Inspected physically'])->assertRedirect();
        $this->assertSame('approved', $inquiry->fresh()->status);
        $this->assertNotNull($inquiry->fresh()->decided_at);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame(0, $order->fresh()->refunded_amount_agorot);
    }

    public function test_policy_time_boundaries_and_unknown_delivery_are_informational(): void
    {
        $delivered = now()->subDays(2);
        $this->assertNull(ReturnPolicyGuidance::late(null, now(), 'return'));
        $this->assertFalse(ReturnPolicyGuidance::late($delivered, $delivered->copy()->addHours(24), 'return'));
        $this->assertTrue(ReturnPolicyGuidance::late($delivered, $delivered->copy()->addHours(24)->addSecond(), 'return'));
        $this->assertFalse(ReturnPolicyGuidance::late($delivered, $delivered->copy()->addHours(6), 'defect'));
        $this->assertTrue(ReturnPolicyGuidance::late($delivered, $delivered->copy()->addHours(6)->addSecond(), 'error'));
    }

    public function test_new_returns_policy_copy_and_default_defect_reason_are_consistent(): void
    {
        $this->assertSame('2026-12-30', config('policy.versions.returns'));

        $this->get(route('info.returns', ['lang' => 'ar']))
            ->assertOk()
            ->assertSee('طبيعة منتجات العطور')
            ->assertSee('الإبلاغ عن مشكلة في المنتج')
            ->assertDontSee('24 ساعة')
            ->assertDontSee('5–7 أيام عمل');

        $data = $this->orderData();
        $order = app(OrderService::class)->create($data, null, hash('sha256', 'c01-new-policy'), 'ar');
        $owner = User::forceCreate(['name' => 'Owner 2', 'username' => 'owner_c01_new', 'password' => bcrypt('SecretPass123!'), 'account_type' => 'owner', 'active' => true]);
        $item = $order->items->first();

        $this->actingAs($owner)->post(route('admin.orders.return_inquiries.store', $order), [
            'idempotency_key' => 'inquiry-default-defect',
            'request_type' => 'exchange',
            'description' => 'Damaged sprayer upon delivery',
            'reported_at' => now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$item->id => 1],
        ])->assertRedirect();

        $inquiry = $order->returnInquiries()->where('idempotency_key', 'inquiry-default-defect')->firstOrFail();
        $this->assertSame('defect', $inquiry->reason_category);
    }
}
