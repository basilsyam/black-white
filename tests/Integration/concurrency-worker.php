<?php

use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderReturnInquiry;
use App\Models\ProductVariant;
use App\Models\RefundReview;
use App\Models\User;
use App\Services\CouponService;
use App\Services\InventoryService;
use App\Services\OfferService;
use App\Services\OrderManagementService;
use App\Services\OrderService;
use App\Services\OrderWorkflowService;
use App\Services\PaymentService;
use App\Services\RefundService;
use App\Services\ReturnInquiryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.url' => null,
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.port' => (int) (getenv('BW_CONCURRENCY_PORT') ?: 33317),
    'database.connections.mysql.database' => 'black_white_concurrency',
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
    'cache.default' => 'array',
    'session.driver' => 'array',
    'queue.default' => 'sync',
]);
DB::purge('mysql');

$payload = json_decode(base64_decode((string) ($argv[1] ?? ''), true), true, 512, JSON_THROW_ON_ERROR);
$readyFile = (string) ($argv[2] ?? '');
$goFile = (string) ($argv[3] ?? '');

file_put_contents($readyFile, 'ready');
while (! file_exists($goFile)) {
    usleep(10000);
}

try {
    $actor = isset($payload['actor_id']) ? User::findOrFail((int) $payload['actor_id']) : null;
    $result = match ($payload['action']) {
        'offer-create' => (function () use ($actor, $payload) {
            $offer = app(OfferService::class)->createOffer($actor, $payload['offer']);

            return ['offer_id' => $offer->id, 'version' => $offer->version];
        })(),
        'offer-update' => (function () use ($actor, $payload) {
            $offer = app(OfferService::class)->updateOffer($actor, Offer::findOrFail($payload['offer_id']), $payload['offer'], $payload['expected_version']);

            return ['offer_id' => $offer->id, 'version' => $offer->version];
        })(),
        'reserve-coupon' => (function () use ($payload) {
            $reservation = app(CouponService::class)->reserve(
                [(string) $payload['code']],
                (string) $payload['order_reference'],
                ['audience' => 'retail'],
                null,
                (string) $payload['phone'],
            )->first();

            return ['reservation_id' => $reservation->id];
        })(),
        'confirm' => (function () use ($actor, $payload) {
            $order = app(OrderWorkflowService::class)->confirm(
                $actor,
                Order::findOrFail((int) $payload['order_id']),
                (int) $payload['expected_version'],
                (string) $payload['idempotency_key'],
            );

            return ['order_id' => $order->id, 'status' => $order->status, 'version' => $order->version];
        })(),
        'cancel' => (function () use ($actor, $payload) {
            $order = app(OrderWorkflowService::class)->cancel(
                $actor,
                Order::findOrFail((int) $payload['order_id']),
                'Concurrent cancellation',
                (int) $payload['expected_version'],
                'canceled',
                [],
                [],
                (string) $payload['idempotency_key'],
            );

            return ['order_id' => $order->id, 'status' => $order->status, 'version' => $order->version];
        })(),
        'restore' => (function () use ($actor, $payload) {
            $movement = app(InventoryService::class)->restoreForOrder(
                $actor,
                ProductVariant::findOrFail((int) $payload['variant_id']),
                1,
                'Concurrent restoration',
                (string) $payload['idempotency_key'],
                (int) $payload['order_id'],
                (int) $payload['order_item_id'],
            );

            return ['movement_id' => $movement->id];
        })(),
        'payment' => (function () use ($actor, $payload) {
            $payment = app(PaymentService::class)->recordPayment(
                $actor,
                Order::findOrFail((int) $payload['order_id']),
                [
                    'amount' => (string) $payload['amount'],
                    'method' => 'cash',
                    'idempotency_key' => (string) $payload['idempotency_key'],
                ],
                (int) $payload['expected_financial_version'],
            );

            return ['payment_id' => $payment->id];
        })(),
        'refund' => (function () use ($actor, $payload) {
            $refund = app(RefundService::class)->completeRefund(
                $actor,
                RefundReview::findOrFail((int) $payload['review_id']),
                [
                    'method' => 'cash',
                    'reason' => 'Concurrent refund',
                    'idempotency_key' => (string) $payload['idempotency_key'],
                ],
            );

            return ['refund_id' => $refund->id];
        })(),
        'update-lines' => (function () use ($actor, $payload) {
            $order = app(OrderManagementService::class)->updateLines(
                $actor,
                Order::findOrFail((int) $payload['order_id']),
                [
                    [
                        'variant_id' => (int) $payload['variant_id'],
                        'quantity' => (int) $payload['quantity'],
                        'price_mode' => 'keep_historical',
                    ],
                ],
                (int) $payload['expected_version'],
            );

            return ['order_id' => $order->id, 'version' => $order->version];
        })(),
        'order-create' => (function () use ($payload) {
            $order = app(OrderService::class)->create(
                $payload['data'],
                null,
                (string) $payload['scope_hash'],
                'en',
            );

            return ['order_id' => $order->id, 'order_number' => $order->order_number];
        })(),
        'return-inspect' => (function () use ($actor, $payload) {
            $inquiry = app(ReturnInquiryService::class)->receiveAndInspect(
                $actor,
                OrderReturnInquiry::findOrFail((int) $payload['inquiry_id']),
                [
                    'idempotency_key' => (string) $payload['idempotency_key'],
                    'received_at' => (string) $payload['received_at'],
                    'inspection_notes' => 'Concurrent return inspection',
                    'items' => $payload['items'],
                ],
            );

            return ['inquiry_id' => $inquiry->id];
        })(),
        default => throw new InvalidArgumentException('Unknown worker action.'),
    };

    echo json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'class' => $exception::class,
        'message' => $exception->getMessage(),
    ], JSON_THROW_ON_ERROR);
}
