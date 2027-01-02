<?php

namespace App\Services;

use App\Events\FinancialTransactionRecorded;
use App\Models\FinancialAudit;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\RefundReview;
use App\Models\TransferAccount;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RefundService
{
    public function __construct(private FinancialService $financials) {}

    public function requestReview(User $actor, Order $order, array $data): RefundReview
    {
        Gate::forUser($actor)->authorize('refunds.request');

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('financial.reason_required')]);
        }

        $requestedAgorot = Money::toAgorot((string) $data['requested_amount']);
        if ($requestedAgorot <= 0) {
            throw ValidationException::withMessages(['requested_amount' => __('financial.positive_amount')]);
        }

        try {
            return DB::transaction(function () use ($actor, $order, $reason, $requestedAgorot) {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

                if (OrderRefund::where('order_id', $lockedOrder->id)->exists()) {
                    throw ValidationException::withMessages([
                        'refund' => __('financial.single_refund_already_completed'),
                    ]);
                }

                $summary = $this->financials->summary($lockedOrder);
                if ($requestedAgorot > $summary['net_received_agorot']) {
                    throw ValidationException::withMessages([
                        'requested_amount' => __('financial.refund_exceeds_received', [
                            'max' => Money::fromAgorot($summary['net_received_agorot']),
                        ]),
                    ]);
                }

                $review = RefundReview::create([
                    'order_id' => $lockedOrder->id,
                    'status' => 'pending',
                    'reason' => $reason,
                    'requested_amount_agorot' => $requestedAgorot,
                    'gross_received_snapshot_agorot' => $summary['gross_received_agorot'],
                    'net_received_snapshot_agorot' => $summary['net_received_agorot'],
                    'order_financial_version' => $lockedOrder->financial_version ?? 1,
                    'requested_by' => $actor->id,
                    'requested_at' => now(),
                ]);

                $lockedOrder->update([
                    'requires_financial_review' => true,
                    'financial_review_reason' => $reason,
                    'financial_review_requested_by' => $actor->id,
                    'financial_review_requested_at' => now(),
                ]);

                FinancialAudit::create([
                    'order_id' => $lockedOrder->id,
                    'refund_review_id' => $review->id,
                    'actor_id' => $actor->id,
                    'action' => 'refund_review_requested',
                    'new_values' => ['requested_amount_agorot' => $requestedAgorot],
                    'reason' => $reason,
                    'order_revision' => $lockedOrder->financial_version,
                    'created_at' => now(),
                ]);

                DB::afterCommit(fn () => FinancialTransactionRecorded::dispatch($lockedOrder->id, 'refund_requested', $actor->id, ['review_id' => $review->id]));

                return $review;
            });
        } catch (QueryException $e) {
            if (str_contains((string) $e->getCode(), '23000')) {
                throw new ConflictHttpException(__('financial.duplicate_active_refund_review'));
            }

            throw $e;
        }
    }

    public function decideReview(
        User $actor,
        RefundReview $review,
        string $decision,
        ?string $approvedAmount,
        ?string $notes
    ): RefundReview {
        Gate::forUser($actor)->authorize('refunds.decide');

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => __('financial.invalid_decision')]);
        }

        return DB::transaction(function () use ($actor, $review, $decision, $approvedAmount, $notes) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($review->order_id)->lockForUpdate()->firstOrFail();
            /** @var RefundReview $lockedReview */
            $lockedReview = RefundReview::whereKey($review->id)->lockForUpdate()->firstOrFail();

            if ($lockedReview->status !== 'pending') {
                throw new ConflictHttpException(__('financial.review_already_decided'));
            }

            $trimmedNotes = trim((string) $notes);
            if ($decision === 'rejected') {
                if ($trimmedNotes === '') {
                    throw ValidationException::withMessages(['decision_notes' => __('financial.reason_required')]);
                }

                $lockedReview->update([
                    'status' => 'rejected',
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'decision_notes' => $trimmedNotes,
                ]);

                FinancialAudit::create([
                    'order_id' => $lockedOrder->id,
                    'refund_review_id' => $lockedReview->id,
                    'actor_id' => $actor->id,
                    'action' => 'refund_review_rejected',
                    'reason' => $trimmedNotes,
                    'order_revision' => $lockedOrder->financial_version,
                    'created_at' => now(),
                ]);

                DB::afterCommit(fn () => FinancialTransactionRecorded::dispatch($lockedOrder->id, 'refund_rejected', $actor->id, ['review_id' => $lockedReview->id]));

                return $lockedReview->refresh();
            }

            $summary = $this->financials->summary($lockedOrder);
            $approvedAgorot = $approvedAmount !== null && $approvedAmount !== ''
                ? Money::toAgorot($approvedAmount)
                : $lockedReview->requested_amount_agorot;

            if ($approvedAgorot <= 0 || $approvedAgorot > $summary['net_received_agorot']) {
                throw ValidationException::withMessages([
                    'approved_amount' => __('financial.refund_exceeds_received', [
                        'max' => Money::fromAgorot($summary['net_received_agorot']),
                    ]),
                ]);
            }

            if ($approvedAgorot < $summary['net_received_agorot'] && $trimmedNotes === '') {
                throw ValidationException::withMessages(['decision_notes' => __('financial.partial_refund_reason_required')]);
            }

            $lockedReview->update([
                'status' => 'approved',
                'approved_amount_agorot' => $approvedAgorot,
                'order_financial_version' => $lockedOrder->financial_version ?? 1,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_notes' => $trimmedNotes ?: null,
            ]);

            FinancialAudit::create([
                'order_id' => $lockedOrder->id,
                'refund_review_id' => $lockedReview->id,
                'actor_id' => $actor->id,
                'action' => 'refund_review_approved',
                'new_values' => ['approved_amount_agorot' => $approvedAgorot],
                'reason' => $trimmedNotes ?: null,
                'order_revision' => $lockedOrder->financial_version,
                'created_at' => now(),
            ]);

            DB::afterCommit(fn () => FinancialTransactionRecorded::dispatch($lockedOrder->id, 'refund_approved', $actor->id, ['review_id' => $lockedReview->id]));

            return $lockedReview->refresh();
        });
    }

    public function completeRefund(User $actor, RefundReview $review, array $data): OrderRefund
    {
        Gate::forUser($actor)->authorize('refunds.execute');

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('financial.reason_required')]);
        }

        $idempotencyKey = ! empty($data['idempotency_key']) ? (string) $data['idempotency_key'] : null;
        if ($idempotencyKey !== null) {
            $existing = OrderRefund::where('order_id', $review->order_id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($actor, $review, $data, $reason, $idempotencyKey) {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::whereKey($review->order_id)->lockForUpdate()->firstOrFail();
                /** @var RefundReview $lockedReview */
                $lockedReview = RefundReview::whereKey($review->id)->lockForUpdate()->firstOrFail();

                if ($idempotencyKey !== null) {
                    $existing = OrderRefund::where('order_id', $lockedOrder->id)->where('idempotency_key', $idempotencyKey)->first();
                    if ($existing !== null) {
                        return $existing;
                    }
                }

                if (OrderRefund::where('order_id', $lockedOrder->id)->exists()) {
                    throw new ConflictHttpException(__('financial.single_refund_already_completed'));
                }

                if ($lockedReview->status !== 'approved') {
                    throw ValidationException::withMessages(['review' => __('financial.review_must_be_approved')]);
                }

                if ($lockedReview->order_financial_version !== ($lockedOrder->financial_version ?? 1)) {
                    throw new ConflictHttpException(__('financial.stale_refund_approval'));
                }

                $summary = $this->financials->summary($lockedOrder);
                $amountAgorot = (int) $lockedReview->approved_amount_agorot;
                if ($amountAgorot <= 0 || $amountAgorot > $summary['net_received_agorot']) {
                    throw ValidationException::withMessages([
                        'amount' => __('financial.refund_exceeds_received', [
                            'max' => Money::fromAgorot($summary['net_received_agorot']),
                        ]),
                    ]);
                }

                $account = null;
                if ($data['method'] === 'transfer') {
                    $account = TransferAccount::eligible()->find((int) ($data['transfer_account_id'] ?? 0));
                    if ($account === null) {
                        throw ValidationException::withMessages(['transfer_account_id' => __('financial.invalid_transfer_account')]);
                    }
                }

                $classification = $amountAgorot === $summary['gross_received_agorot'] ? 'full' : 'partial';

                $refund = OrderRefund::create([
                    'refund_reference' => 'REF-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                    'order_id' => $lockedOrder->id,
                    'refund_review_id' => $lockedReview->id,
                    'classification' => $classification,
                    'amount_agorot' => $amountAgorot,
                    'currency' => 'ILS',
                    'method' => $data['method'],
                    'transfer_account_id' => $account?->id,
                    'transfer_account_snapshot' => $account?->toSnapshot(),
                    'external_reference' => $data['external_reference'] ?? null,
                    'reason' => $reason,
                    'notes' => $data['notes'] ?? null,
                    'refunded_at' => $data['refunded_at'] ?? now(),
                    'approved_by' => $lockedReview->decided_by,
                    'recorded_by' => $actor->id,
                    'idempotency_key' => $idempotencyKey,
                    'version' => 1,
                ]);

                $lockedReview->update(['status' => 'completed']);
                $lockedOrder->update(['requires_financial_review' => false]);
                $updatedOrder = $this->financials->syncOrderFinancials($lockedOrder, $actor);
                app(LoyaltyPointsService::class)->reverseForRefund($updatedOrder, $refund, $actor);

                FinancialAudit::create([
                    'order_id' => $lockedOrder->id,
                    'refund_review_id' => $lockedReview->id,
                    'refund_id' => $refund->id,
                    'actor_id' => $actor->id,
                    'action' => 'refund_completed',
                    'new_values' => [
                        'refund_reference' => $refund->refund_reference,
                        'amount_agorot' => $amountAgorot,
                        'classification' => $classification,
                        'net_received_agorot' => $updatedOrder->paid_amount_agorot,
                    ],
                    'reason' => $reason,
                    'order_revision' => $updatedOrder->financial_version,
                    'created_at' => now(),
                ]);

                DB::afterCommit(fn () => FinancialTransactionRecorded::dispatch($lockedOrder->id, 'refund_completed', $actor->id, ['refund_id' => $refund->id]));

                return $refund;
            });
        } catch (QueryException $e) {
            if (str_contains((string) $e->getCode(), '23000')) {
                throw new ConflictHttpException(__('financial.single_refund_already_completed'));
            }

            throw $e;
        }
    }

    public function correctRefundRecord(User $actor, OrderRefund $refund, array $data, int $expectedVersion): OrderRefund
    {
        Gate::forUser($actor)->authorize('refunds.decide');
        Gate::forUser($actor)->authorize('refunds.execute');

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('financial.reason_required')]);
        }

        $newAmount = Money::toAgorot((string) $data['amount']);
        if ($newAmount <= 0) {
            throw ValidationException::withMessages(['amount' => __('financial.positive_amount')]);
        }

        return DB::transaction(function () use ($actor, $refund, $data, $reason, $newAmount, $expectedVersion) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($refund->order_id)->lockForUpdate()->firstOrFail();
            /** @var OrderRefund $lockedRefund */
            $lockedRefund = OrderRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->version !== $expectedVersion) {
                throw new ConflictHttpException(__('financial.stale_financial_state'));
            }

            $summary = $this->financials->summary($lockedOrder);
            if ($newAmount > $summary['gross_received_agorot']) {
                throw ValidationException::withMessages([
                    'amount' => __('financial.refund_exceeds_received', [
                        'max' => Money::fromAgorot($summary['gross_received_agorot']),
                    ]),
                ]);
            }

            $previous = [
                'amount_agorot' => $lockedRefund->amount_agorot,
                'method' => $lockedRefund->method,
                'external_reference' => $lockedRefund->external_reference,
            ];

            $lockedRefund->update([
                'amount_agorot' => $newAmount,
                'classification' => $newAmount === $summary['gross_received_agorot'] ? 'full' : 'partial',
                'method' => $data['method'],
                'external_reference' => $data['external_reference'] ?? $lockedRefund->external_reference,
                'notes' => $data['notes'] ?? $lockedRefund->notes,
                'version' => $lockedRefund->version + 1,
            ]);

            $updatedOrder = $this->financials->syncOrderFinancials($lockedOrder, $actor);

            FinancialAudit::create([
                'order_id' => $lockedOrder->id,
                'refund_id' => $lockedRefund->id,
                'actor_id' => $actor->id,
                'action' => 'refund_record_corrected',
                'previous_values' => $previous,
                'new_values' => ['amount_agorot' => $newAmount, 'method' => $lockedRefund->method],
                'reason' => $reason,
                'order_revision' => $updatedOrder->financial_version,
                'created_at' => now(),
            ]);

            DB::afterCommit(fn () => FinancialTransactionRecorded::dispatch($lockedOrder->id, 'refund_record_corrected', $actor->id, ['refund_id' => $lockedRefund->id]));

            return $lockedRefund->refresh();
        });
    }
}
