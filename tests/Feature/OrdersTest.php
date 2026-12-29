<?php

namespace Tests\Feature;

use App\Exceptions\OrderQuoteChangedException;
use App\Models\Coupon;
use App\Models\CouponReservation;
use App\Models\Order;
use App\Models\OrderIdempotency;
use App\Models\OutboundMessage;
use App\Models\ProductVariant;
use App\Services\CatalogService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $retail = '200.00')
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "OR-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Perfume {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "or-ar-{$suffix}",
            'slug_en' => "or-en-{$suffix}",
            'slug_he' => "or-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "OR-SKU-{$suffix}",
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => $retail,
                'wholesale_price' => '140.00',
                'is_active' => true,
            ]],
        ]);
        $product->variants->first()->update(['stock_quantity' => 10]);

        return $product->refresh()->load('variants');
    }

    private function coupon(array $overrides = []): Coupon
    {
        return Coupon::create(array_merge([
            'code' => 'ORDER10',
            'name' => 'Order Ten',
            'type' => 'merchandise',
            'audience' => 'retail',
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'scope_type' => 'all',
            'status' => 'active',
        ], $overrides));
    }

    private function payload(ProductVariant $variant, string $fingerprint, string $key): array
    {
        return [
            'lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
            'codes' => [],
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Test Customer',
            'country_calling_code' => '+970',
            'phone' => '0599-000-001',
            'governorate' => 'Nablus',
            'street' => 'Main Street',
            'building_identifier' => 'Building 4',
            'additional_address' => null,
            'delivery_instructions' => null,
            'customer_notes' => null,
            'quote_fingerprint' => $fingerprint,
            'idempotency_key' => $key,
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ];
    }

    public function test_order_creation_snapshots_totals_reserves_coupon_and_does_not_deduct_stock(): void
    {
        $product = $this->product('200.00');
        $variant = $product->variants->first();
        $this->coupon(['code' => 'ORDER10', 'max_uses' => 1]);
        $service = app(OrderService::class);
        $quote = $service->quote(
            [['variant_id' => $variant->id, 'quantity' => 2]],
            ['ORDER10'],
            null,
            'west_bank',
        );

        $data = $this->payload($variant, $quote['fingerprint'], 'order-key-1');
        $data['codes'] = ['ORDER10'];
        $order = $service->create(
            $data,
            null,
            hash('sha256', 'session:test'),
            'en',
        );

        $this->assertSame('new', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame(40000, $order->original_merchandise_agorot);
        $this->assertSame(4000, $order->merchandise_coupon_discount_agorot);
        $this->assertSame(2000, $order->delivery_fee_agorot);
        $this->assertSame(38000, $order->final_total_agorot);
        $this->assertSame(10, $variant->refresh()->stock_quantity);
        $this->assertSame(1, CouponReservation::where('coupon_id', Coupon::where('code', 'ORDER10')->value('id'))->count());
        $this->assertSame(1, OutboundMessage::where('order_id', $order->id)->where('channel', 'telegram')->count());
        $this->assertSame(1, OrderIdempotency::where('order_id', $order->id)->count());
        $this->assertSame(1, $order->items()->count());

        $url = URL::temporarySignedRoute('orders.success', now()->addMinutes(5), ['order' => $order->id]);
        $this->withSession(['locale' => 'ar'])->get($url)->assertOk()
            ->assertSee('بانتظار تأكيد فريق المبيعات')
            ->assertSee('المنتجات ما بتنحجز من المخزون إلا بعد تأكيد الطلب');
    }

    public function test_idempotency_returns_original_order_and_rejects_conflicting_payload(): void
    {
        $product = $this->product('200.00');
        $variant = $product->variants->first();
        $service = app(OrderService::class);
        $quote = $service->quote([['variant_id' => $variant->id, 'quantity' => 2]], [], null, 'west_bank');
        $data = $this->payload($variant, $quote['fingerprint'], 'order-key-2');
        $scope = hash('sha256', 'session:test');

        $first = $service->create($data, null, $scope, 'en');
        $second = $service->create($data, null, $scope, 'en');
        $this->assertSame($first->id, $second->id);

        $conflict = $data;
        $conflict['full_name'] = 'Different Customer';
        try {
            $service->create($conflict, null, $scope, 'en');
            $this->fail('A conflicting idempotency payload should be rejected.');
        } catch (ConflictHttpException) {
            $this->assertTrue(true);
        }

        $this->assertSame(1, Order::count());
    }

    public function test_changed_quote_requires_reconfirmation(): void
    {
        $product = $this->product('200.00');
        $variant = $product->variants->first();
        $service = app(OrderService::class);
        $quote = $service->quote([['variant_id' => $variant->id, 'quantity' => 1]], [], null, 'west_bank');
        $variant->update(['retail_price_agorot' => 21000]);

        try {
            $service->create(
                $this->payload($variant, $quote['fingerprint'], 'order-key-3'),
                null,
                hash('sha256', 'session:test'),
                'en',
            );
            $this->fail('A stale quote should be rejected.');
        } catch (OrderQuoteChangedException $exception) {
            $this->assertNotSame($quote['fingerprint'], $exception->quote['fingerprint']);
        }

        $this->assertSame(0, Order::count());
    }
}
