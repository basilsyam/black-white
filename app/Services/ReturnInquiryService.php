<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderReturnInquiry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReturnInquiryService
{
    public function record(User $actor, Order $order, array $data): OrderReturnInquiry
    {
        Gate::forUser($actor)->authorize('orders.change_tracking');

        return DB::transaction(function () use ($actor, $order, $data) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $payloadHash = hash('sha256', json_encode([$data['request_type'], trim($data['description']), $data['reported_at'], $data['items']], JSON_THROW_ON_ERROR));
            $existing = $locked->returnInquiries()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw new ConflictHttpException(__('c01.inquiry_conflict'));
                }

                return $existing;
            }
            $selected = collect($data['items'])->filter(fn ($qty) => (int) $qty > 0);
            if ($selected->isEmpty()) {
                throw ValidationException::withMessages(['items' => __('c01.select_item')]);
            }
            $orderItems = $locked->items()->whereIn('id', $selected->keys())->get()->keyBy('id');
            foreach ($selected as $itemId => $quantity) {
                $item = $orderItems->get((int) $itemId);
                if (! $item || (int) $quantity > $item->quantity) {
                    throw ValidationException::withMessages(['items' => __('c01.invalid_quantity')]);
                }
            }
            $reportedAt = CarbonImmutable::parse($data['reported_at'], 'Asia/Hebron')->utc();
            if ($reportedAt->greaterThan(now()->addMinute()) || ($locked->submitted_at && $reportedAt->lessThan($locked->submitted_at->subMinute()))) {
                throw ValidationException::withMessages(['reported_at' => __('c01.invalid_report_time')]);
            }
            $inquiry = $locked->returnInquiries()->create([
                'idempotency_key' => $data['idempotency_key'],
                'payload_hash' => $payloadHash,
                'request_type' => $data['request_type'],
                'description' => trim($data['description']),
                'reported_at' => $reportedAt,
                'recorded_at' => now(),
                'recorded_by' => $actor->id,
            ]);
            foreach ($selected as $itemId => $quantity) {
                $inquiry->items()->create(['order_item_id' => (int) $itemId, 'quantity' => (int) $quantity]);
            }

            return $inquiry;
        }, 3);
    }

    public function decide(User $actor, OrderReturnInquiry $inquiry, array $data): OrderReturnInquiry
    {
        Gate::forUser($actor)->authorize('orders.change_tracking');
        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['reason' => __('c01.reason_required')]);
        }

        return DB::transaction(function () use ($inquiry, $actor, $data) {
            $order = Order::whereKey($inquiry->order_id)->lockForUpdate()->firstOrFail();
            $locked = OrderReturnInquiry::whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new ConflictHttpException(__('c01.already_decided'));
            }
            if ($data['decision'] === 'approved') {
                $approved = DB::table('order_return_inquiry_items as lines')
                    ->join('order_return_inquiries as cases', 'cases.id', '=', 'lines.inquiry_id')
                    ->where('cases.order_id', $order->id)->where('cases.status', 'approved')
                    ->selectRaw('lines.order_item_id, SUM(lines.quantity) as quantity')
                    ->groupBy('lines.order_item_id')->pluck('quantity', 'order_item_id');
                foreach ($locked->items as $line) {
                    $purchased = $order->items()->whereKey($line->order_item_id)->value('quantity');
                    if ($purchased === null || (int) $approved->get($line->order_item_id, 0) + $line->quantity > (int) $purchased) {
                        throw ValidationException::withMessages(['decision' => __('c01.approved_quantity_exceeded')]);
                    }
                }
            }
            $locked->update([
                'status' => $data['decision'],
                'decision_reason' => trim($data['reason']),
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);

            return $locked->refresh();
        }, 3);
    }
}
