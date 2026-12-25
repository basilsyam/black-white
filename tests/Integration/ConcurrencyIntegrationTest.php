<?php

namespace Tests\Integration;

use App\Exceptions\OrderQuoteChangedException;
use App\Models\Coupon;
use App\Models\CouponReservation;
use App\Models\InventoryMovement;
use App\Models\NotificationOutbox;
use App\Models\OfferVariantAllocation;
use App\Models\Order;
use App\Models\OrderIdempotency;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\OutboundMessage;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferReservation;
use App\Models\PromotionalOfferTarget;
use App\Models\RefundReview;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use App\Services\OrderManagementService;
use App\Services\OrderService;
use App\Services\OrderWorkflowService;
use App\Services\PaymentService;
use App\Services\RefundService;
use App\Services\ReturnInquiryService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConcurrencyIntegrationTest extends MysqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    private function owner(): User
    {
        return User::forceCreate([
            'name' => 'Concurrency Owner',
            'username' => 'conc_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    public function test_simultaneous_offer_publication_replay_and_stale_edits(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 4);
        $data = ['name_ar' => 'عرض', 'name_en' => 'Concurrent offer', 'name_he' => 'מבצע', 'scope_type' => 'products', 'product_ids' => [$product->id], 'retail_enabled' => true, 'retail_method' => 'percentage', 'retail_value' => 1000, 'placement' => 'home_and_offers'];
        $actions = [
            ['action' => 'offer-create', 'actor_id' => $owner->id, 'offer' => $data],
            ['action' => 'offer-create', 'actor_id' => $owner->id, 'offer' => [...$data, 'retail_value' => 2000]],
        ];
        $results = $this->runConcurrent($actions);
        $this->assertCount(2, array_filter($results, fn ($row) => $row['ok']));
        $this->assertSame(1, OfferVariantAllocation::where('variant_id', $product->variants->first()->id)->where('audience', 'retail')->where('is_active', true)->count());
        $replay = [...$data, 'command_key' => (string) Str::uuid()];
        $results = $this->runConcurrent([
            ['action' => 'offer-create', 'actor_id' => $owner->id, 'offer' => $replay],
            ['action' => 'offer-create', 'actor_id' => $owner->id, 'offer' => $replay],
        ]);
        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $this->assertSame($results[0]['result']['offer_id'], $results[1]['result']['offer_id']);
        $offerId = $results[0]['result']['offer_id'];
        $results = $this->runConcurrent([
            ['action' => 'offer-update', 'actor_id' => $owner->id, 'offer_id' => $offerId, 'expected_version' => 1, 'offer' => $data],
            ['action' => 'offer-update', 'actor_id' => $owner->id, 'offer_id' => $offerId, 'expected_version' => 1, 'offer' => [...$data, 'retail_value' => 1500]],
        ]);
        $this->assertCount(1, array_filter($results, fn ($row) => $row['ok']));
        $this->assertSame(4, $product->variants->first()->fresh()->stock_quantity);
    }

    private function product(User $owner, int $stock = 1): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "CONC-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Perfume {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "conc-ar-{$suffix}",
            'slug_en' => "conc-en-{$suffix}",
            'slug_he' => "conc-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => "CONC-SKU-{$suffix}",
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => '100.00',
                'wholesale_price' => '70.00',
                'is_active' => true,
            ]],
        ]);
        app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', $stock, 'Initial stock');

        return $product->fresh(['variants']);
    }

    private function manualOrder(User $owner, ProductVariant $variant, int $quantity = 1): Order
    {
        return app(OrderManagementService::class)->createManualOrder($owner, [
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Concurrency Customer',
            'governorate' => 'Ramallah',
            'street' => 'Main Street',
            'building_identifier' => 'B1',
            'language' => 'en',
            'source' => 'phone',
            'codes' => [],
            'lines' => [['variant_id' => $variant->id, 'quantity' => $quantity]],
            'confirm_now' => false,
        ]);
    }

    private function runConcurrent(array $actions): array
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bw-concurrency-'.uniqid('', true);
        mkdir($directory, 0700, true);
        $processes = [];
        $pipes = [];
        $readyFiles = [];
        $goFiles = [];

        try {
            foreach ($actions as $index => $action) {
                $ready = $directory.DIRECTORY_SEPARATOR."ready-{$index}";
                $go = $directory.DIRECTORY_SEPARATOR."go-{$index}";
                $readyFiles[] = $ready;
                $goFiles[] = $go;
                $command = [
                    PHP_BINARY,
                    base_path('tests/Integration/concurrency-worker.php'),
                    base64_encode(json_encode($action, JSON_THROW_ON_ERROR)),
                    $ready,
                    $go,
                ];
                $process = proc_open($command, [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ], $processPipes, base_path());
                if (! is_resource($process)) {
                    throw new \RuntimeException('Unable to start concurrency worker.');
                }
                $processes[] = $process;
                $pipes[] = $processPipes;
            }

            $deadline = microtime(true) + 15;
            while (microtime(true) < $deadline) {
                if (collect($readyFiles)->every(fn (string $file) => file_exists($file))) {
                    break;
                }
                usleep(10000);
            }

            foreach ($readyFiles as $file) {
                if (! file_exists($file)) {
                    throw new \RuntimeException('Concurrency worker did not reach the barrier.');
                }
            }

            foreach ($goFiles as $file) {
                touch($file);
            }

            $results = [];
            foreach ($processes as $index => $process) {
                fclose($pipes[$index][0]);
                $stdout = stream_get_contents($pipes[$index][1]);
                $stderr = stream_get_contents($pipes[$index][2]);
                fclose($pipes[$index][1]);
                fclose($pipes[$index][2]);
                proc_close($process);

                $decoded = json_decode(trim($stdout), true);
                if (! is_array($decoded)) {
                    throw new \RuntimeException("Worker {$index} returned invalid output: {$stdout} {$stderr}");
                }
                $results[] = $decoded;
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                if (is_resource($process)) {
                    proc_terminate($process);
                }
            }
            foreach (array_merge($readyFiles, $goFiles) as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function test_final_coupon_usage_is_reserved_once(): void
    {
        $owner = $this->owner();
        Coupon::create([
            'code' => 'FINAL-ONE',
            'name' => 'Final One',
            'type' => 'merchandise',
            'audience' => 'retail',
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'scope_type' => 'all',
            'status' => 'active',
            'max_uses' => 1,
            'created_by' => $owner->id,
        ]);

        $results = $this->runConcurrent([
            ['action' => 'reserve-coupon', 'code' => 'FINAL-ONE', 'order_reference' => 'conc-order-a', 'phone' => '+970599000001'],
            ['action' => 'reserve-coupon', 'code' => 'FINAL-ONE', 'order_reference' => 'conc-order-b', 'phone' => '+970599000002'],
        ]);

        $this->assertCount(1, array_filter($results, fn (array $r) => $r['ok']));
        $this->assertSame(1, CouponReservation::count());
    }

    public function test_two_confirmations_deduct_limited_inventory_once(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 1);
        $variant = $product->variants->first();
        $order = $this->manualOrder($owner, $variant);

        $results = $this->runConcurrent([
            ['action' => 'confirm', 'actor_id' => $owner->id, 'order_id' => $order->id, 'expected_version' => 1, 'idempotency_key' => 'confirm-a'],
            ['action' => 'confirm', 'actor_id' => $owner->id, 'order_id' => $order->id, 'expected_version' => 1, 'idempotency_key' => 'confirm-b'],
        ]);

        $this->assertCount(1, array_filter($results, fn (array $r) => $r['ok']));
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(0, $variant->fresh()->stock_quantity);
        $this->assertSame(1, InventoryMovement::where('order_id', $order->id)->count());
    }

    public function test_confirm_and_cancel_are_serialized(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 1);
        $variant = $product->variants->first();
        $order = $this->manualOrder($owner, $variant);

        $results = $this->runConcurrent([
            ['action' => 'confirm', 'actor_id' => $owner->id, 'order_id' => $order->id, 'expected_version' => 1, 'idempotency_key' => 'confirm-race'],
            ['action' => 'cancel', 'actor_id' => $owner->id, 'order_id' => $order->id, 'expected_version' => 1, 'idempotency_key' => 'cancel-race'],
        ]);

        $this->assertCount(1, array_filter($results, fn (array $r) => $r['ok']));
        $this->assertContains($order->fresh()->status, ['confirmed', 'canceled']);
        $this->assertLessThanOrEqual(1, InventoryMovement::where('order_id', $order->id)->count());
    }

    public function test_duplicate_inventory_restoration_is_prevented(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 1);
        $variant = $product->variants->first();
        $order = $this->manualOrder($owner, $variant);
        app(OrderWorkflowService::class)->confirm($owner, $order, 1, 'confirm-parent');
        $item = $order->items()->firstOrFail();

        $results = $this->runConcurrent([
            ['action' => 'restore', 'actor_id' => $owner->id, 'variant_id' => $variant->id, 'order_id' => $order->id, 'order_item_id' => $item->id, 'idempotency_key' => 'restore-race'],
            ['action' => 'restore', 'actor_id' => $owner->id, 'variant_id' => $variant->id, 'order_id' => $order->id, 'order_item_id' => $item->id, 'idempotency_key' => 'restore-race'],
        ]);

        $this->assertCount(2, array_filter($results, fn (array $r) => $r['ok']), json_encode($results));
        $this->assertSame(1, InventoryMovement::where('idempotency_key', 'restore-race')->count());
        $this->assertSame(1, $variant->fresh()->stock_quantity);
    }

    public function test_duplicate_payment_submission_creates_one_payment(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 1);
        $order = $this->manualOrder($owner, $product->variants->first());

        $results = $this->runConcurrent([
            ['action' => 'payment', 'actor_id' => $owner->id, 'order_id' => $order->id, 'amount' => '120.00', 'expected_financial_version' => 1, 'idempotency_key' => 'payment-race'],
            ['action' => 'payment', 'actor_id' => $owner->id, 'order_id' => $order->id, 'amount' => '120.00', 'expected_financial_version' => 1, 'idempotency_key' => 'payment-race'],
        ]);

        $this->assertCount(2, array_filter($results, fn (array $r) => $r['ok']), json_encode($results));
        $this->assertSame(1, OrderPayment::where('idempotency_key', 'payment-race')->count());
    }

    public function test_concurrent_refund_completion_creates_one_refund(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 1);
        $order = $this->manualOrder($owner, $product->variants->first());
        app(PaymentService::class)->recordPayment($owner, $order, [
            'amount' => '120.00',
            'method' => 'cash',
        ], 1);
        $refundService = app(RefundService::class);
        $review = $refundService->requestReview($owner, $order, [
            'requested_amount' => '120.00',
            'reason' => 'Full refund',
        ]);
        $refundService->decideReview($owner, $review, 'approved', '120.00', null);

        $results = $this->runConcurrent([
            ['action' => 'refund', 'actor_id' => $owner->id, 'review_id' => $review->id, 'idempotency_key' => 'refund-race'],
            ['action' => 'refund', 'actor_id' => $owner->id, 'review_id' => $review->id, 'idempotency_key' => 'refund-race'],
        ]);

        $this->assertCount(2, array_filter($results, fn (array $r) => $r['ok']), json_encode($results));
        $this->assertSame(1, OrderRefund::where('idempotency_key', 'refund-race')->count());
        $this->assertSame(1, RefundReview::whereKey($review->id)->where('status', 'completed')->count());
    }

    public function test_stale_employee_line_modification_is_rejected(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 10);
        $variant = $product->variants->first();
        $order = $this->manualOrder($owner, $variant);

        $results = $this->runConcurrent([
            ['action' => 'update-lines', 'actor_id' => $owner->id, 'order_id' => $order->id, 'variant_id' => $variant->id, 'quantity' => 2, 'expected_version' => 1],
            ['action' => 'update-lines', 'actor_id' => $owner->id, 'order_id' => $order->id, 'variant_id' => $variant->id, 'quantity' => 3, 'expected_version' => 1],
        ]);

        $this->assertCount(1, array_filter($results, fn (array $r) => $r['ok']));
        $this->assertContains($order->items()->firstOrFail()->quantity, [2, 3]);
        $this->assertSame(2, $order->fresh()->version);
    }

    public function test_duplicate_order_creation_creates_one_receipt_event(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 10);
        $variant = $product->variants->first();
        $lines = [['variant_id' => $variant->id, 'quantity' => 1]];
        $quote = app(OrderService::class)->quote($lines, [], null, 'west_bank', '970599123456');
        $data = [
            'lines' => $lines,
            'codes' => [],
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Concurrent Customer',
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'governorate' => 'Ramallah',
            'street' => 'Main Street',
            'building_identifier' => 'B1',
            'additional_address' => null,
            'delivery_instructions' => null,
            'customer_notes' => null,
            'quote_fingerprint' => $quote['fingerprint'],
            'idempotency_key' => 'order-race',
            'policy_acknowledged' => true, 'terms_version' => config('policy.versions.terms'), 'returns_version' => config('policy.versions.returns'), 'privacy_version' => config('policy.versions.privacy'),
        ];

        $results = $this->runConcurrent([
            ['action' => 'order-create', 'scope_hash' => hash('sha256', 'session:race'), 'data' => $data],
            ['action' => 'order-create', 'scope_hash' => hash('sha256', 'session:race'), 'data' => $data],
        ]);

        $this->assertCount(2, array_filter($results, fn (array $r) => $r['ok']), json_encode($results));
        $this->assertSame(1, Order::count());
        $this->assertSame(1, OrderIdempotency::count());
        $this->assertSame(1, NotificationOutbox::where('purpose', 'initial_whatsapp_receipt')->count());
        $this->assertSame(1, OutboundMessage::count());
    }

    public function test_region_fee_change_during_persist_rolls_back_order(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 10);
        $variant = $product->variants->first();
        $lines = [['variant_id' => $variant->id, 'quantity' => 1]];
        $quote = app(OrderService::class)->quote($lines, [], null, 'west_bank', '970599123456');
        $data = [
            'lines' => $lines,
            'codes' => [],
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Region Race Customer',
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'governorate' => 'Ramallah',
            'street' => 'Main Street',
            'building_identifier' => 'B1',
            'additional_address' => null,
            'delivery_instructions' => null,
            'customer_notes' => null,
            'quote_fingerprint' => $quote['fingerprint'],
            'idempotency_key' => 'region-race',
            'policy_acknowledged' => true, 'terms_version' => config('policy.versions.terms'), 'returns_version' => config('policy.versions.returns'), 'privacy_version' => config('policy.versions.privacy'),
        ];

        DB::statement("
            CREATE TRIGGER bw_test_region_fee_change
            BEFORE INSERT ON orders
            FOR EACH ROW
            UPDATE delivery_regions
            SET delivery_fee_agorot = 3000, updated_at = NOW()
            WHERE identifier = 'west_bank'
        ");

        try {
            app(OrderService::class)->create(
                $data,
                null,
                hash('sha256', 'session:region-race'),
                'en',
            );
            $this->fail('A region fee change during persistence should reject the order.');
        } catch (OrderQuoteChangedException) {
            $this->assertTrue(true);
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS bw_test_region_fee_change');
        }

        $this->assertSame(0, Order::count());
        $this->assertSame(0, OrderIdempotency::count());
        $this->assertSame(0, NotificationOutbox::count());
    }

    public function test_concurrent_orders_cannot_exceed_last_remaining_promotional_offer_use(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 20);
        $variant = $product->variants->first();

        $offer = PromotionalOffer::create([
            'name_ar' => 'عرض محدود',
            'name_en' => 'Last Use Offer',
            'name_he' => 'מבצע אחרון',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'quantity_fixed_price',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => ['required_quantity' => 2, 'fixed_total_price_agorot' => 15000],
            'max_total_uses' => 1,
            'allow_with_coupons' => true,
            'created_by' => $owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $offer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $product->id,
        ]);

        $lines = [['variant_id' => $variant->id, 'quantity' => 2]];
        $quote = app(OrderService::class)->quote($lines, [], null, 'west_bank', '970599123456');

        $baseData = [
            'lines' => $lines,
            'codes' => [],
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Promo Race',
            'country_calling_code' => '+970',
            'governorate' => 'Ramallah',
            'street' => 'Main Street',
            'building_identifier' => 'B1',
            'additional_address' => null,
            'delivery_instructions' => null,
            'customer_notes' => null,
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ];

        $results = $this->runConcurrent([
            [
                'action' => 'order-create',
                'scope_hash' => hash('sha256', 'promo-race-1'),
                'data' => [...$baseData, 'phone' => '599111222', 'idempotency_key' => 'promo-race-key-1'],
            ],
            [
                'action' => 'order-create',
                'scope_hash' => hash('sha256', 'promo-race-2'),
                'data' => [...$baseData, 'phone' => '599333444', 'idempotency_key' => 'promo-race-key-2'],
            ],
        ]);

        $this->assertCount(1, array_filter($results, fn (array $r) => $r['ok']), json_encode($results));
        $this->assertSame(1, Order::count());
        $this->assertSame(1, (int) PromotionalOfferReservation::where('promotional_offer_id', $offer->id)->whereIn('state', ['reserved', 'consumed'])->sum('uses_count'));
    }

    public function test_concurrent_order_confirmations_cannot_exceed_last_remaining_gift_stock(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 10);
        $giftProduct = $this->product($owner, 1);
        $variant = $product->variants->first();
        $giftVariant = $giftProduct->variants->first();

        $giftOffer = PromotionalOffer::create([
            'name_ar' => 'هدية أخيرة',
            'name_en' => 'Last Gift Offer',
            'name_he' => 'מתנה אחרונה',
            'description_ar' => 'وصف',
            'description_en' => 'Desc',
            'description_he' => 'תיאור',
            'audience' => 'retail',
            'offer_type' => 'buy_x_get_y_gift',
            'qualifying_scope' => 'products',
            'status' => 'active',
            'rule_config' => [
                'buy_quantity' => 1,
                'gift_quantity' => 1,
                'gift_source' => 'specific_targets',
                'gift_scope' => 'variants',
                'gift_selection_mode' => 'automatic',
            ],
            'allow_with_coupons' => true,
            'created_by' => $owner->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'qualifying',
            'target_type' => 'product',
            'product_id' => $product->id,
        ]);
        PromotionalOfferTarget::create([
            'promotional_offer_id' => $giftOffer->id,
            'role' => 'gift',
            'target_type' => 'variant',
            'variant_id' => $giftVariant->id,
        ]);

        $lines = [['variant_id' => $variant->id, 'quantity' => 1]];
        $quote = app(OrderService::class)->quote($lines, [], null, 'west_bank', '970599123456');

        $baseData = [
            'lines' => $lines,
            'codes' => [],
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Gift Race',
            'country_calling_code' => '+970',
            'governorate' => 'Ramallah',
            'street' => 'Main Street',
            'building_identifier' => 'B1',
            'quote_fingerprint' => $quote['fingerprint'],
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ];

        $order1 = app(OrderService::class)->create([...$baseData, 'phone' => '599111222', 'idempotency_key' => 'gift-race-1'], null, hash('sha256', 'g1'), 'en');
        $order2 = app(OrderService::class)->create([...$baseData, 'phone' => '599333444', 'idempotency_key' => 'gift-race-2'], null, hash('sha256', 'g2'), 'en');

        $results = $this->runConcurrent([
            [
                'action' => 'confirm',
                'actor_id' => $owner->id,
                'order_id' => $order1->id,
                'expected_version' => $order1->version,
                'idempotency_key' => 'confirm-gift-1',
            ],
            [
                'action' => 'confirm',
                'actor_id' => $owner->id,
                'order_id' => $order2->id,
                'expected_version' => $order2->version,
                'idempotency_key' => 'confirm-gift-2',
            ],
        ]);

        $this->assertCount(1, array_filter($results, fn (array $r) => $r['ok']), json_encode($results));
        $this->assertSame(0, $giftVariant->fresh()->stock_quantity);
    }

    public function test_concurrent_return_inspections_cannot_double_restore_stock(): void
    {
        $owner = $this->owner();
        $product = $this->product($owner, 5);
        $variant = $product->variants->first();

        $order = $this->manualOrder($owner, $variant, 1);
        app(OrderWorkflowService::class)->confirm($owner, $order->fresh(), $order->version);
        $this->assertSame(4, $variant->fresh()->stock_quantity);
        $order->update(['submitted_at' => now()->subHours(2)]);

        $item = $order->items()->firstOrFail();
        $inquiries = app(ReturnInquiryService::class);
        $inquiry = $inquiries->record($owner, $order->fresh(), [
            'idempotency_key' => 'conc-return-1',
            'request_type' => 'return',
            'reason_category' => 'defect',
            'description' => 'Concurrent return test',
            'reported_at' => now()->subMinutes(5)->timezone('Asia/Hebron')->format('Y-m-d\TH:i'),
            'items' => [$item->id => 1],
        ]);
        $inquiries->decide($owner, $inquiry, ['decision' => 'approved', 'reason' => 'Approved']);
        $line = $inquiry->items()->firstOrFail();

        $receivedAt = now()->timezone('Asia/Hebron')->format('Y-m-d\TH:i');
        $results = $this->runConcurrent([
            [
                'action' => 'return-inspect',
                'actor_id' => $owner->id,
                'inquiry_id' => $inquiry->id,
                'idempotency_key' => 'inspect-race-1',
                'received_at' => $receivedAt,
                'items' => [$line->id => ['resalable_quantity' => 1, 'damaged_quantity' => 0]],
            ],
            [
                'action' => 'return-inspect',
                'actor_id' => $owner->id,
                'inquiry_id' => $inquiry->id,
                'idempotency_key' => 'inspect-race-2',
                'received_at' => $receivedAt,
                'items' => [$line->id => ['resalable_quantity' => 1, 'damaged_quantity' => 0]],
            ],
        ]);

        $this->assertCount(1, array_filter($results, fn (array $r) => $r['ok']), json_encode($results));
        $this->assertSame(5, $variant->fresh()->stock_quantity);
    }
}
