<?php

namespace App\Services;

use App\Events\FinancialTransactionRecorded;
use App\Models\FinancialAudit;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\TransferAccount;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PaymentService
{
    public function __construct(private FinancialService $financials) {}

    public function createTransferAccount(User $actor, array $data): TransferAccount
    {
        Gate::forUser($actor)->authorize('payments.manage_accounts');

        return TransferAccount::create($data);
    }

    public function updateTransferAccount(User $actor, TransferAccount $account, array $data): TransferAccount
    {
        Gate::forUser($actor)->authorize('payments.manage_accounts');
        $account->update($data);

        return $account->refresh();
    }

    public function toggleTransferAccount(User $actor, TransferAccount $account): TransferAccount
    {
        Gate::forUser($actor)->authorize('payments.manage_accounts');
        $account->update(['is_active' => ! $account->is_active]);

        return $account->refresh();
    }

    public function archiveTransferAccount(User $actor, TransferAccount $account): void
    {
        Gate::forUser($actor)->authorize('payments.manage_accounts');
        $account->delete();
    }

    public function recordPayment(User $actor, Order $order, array $data, int $expectedFinancialVersion): OrderPayment
    {
        Gate::forUser($actor)->authorize('payments.record');

        $amountAgorot = Money::toAgorot((string) $data['amount']);
        if ($amountAgorot <= 0) {
            throw ValidationException::withMessages(['amount' => __('financial.positive_amount')]);
        }

        $idempotencyKey = ! empty($data['idempotency_key']) ? (string) $data['idempotency_key'] : null;
        if ($idempotencyKey !== null) {
            $existing = OrderPayment::where('order_id', $order->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($actor, $order, $data, $amountAgorot, $idempotencyKey, $expectedFinancialVersion) {
                if ($idempotencyKey !== null) {
                    $existing = OrderPayment::where('order_id', $order->id)->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                    if ($existing !== null) {
                        return $existing;
                    }
                }

                /** @var Order $lockedOrder */
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($idempotencyKey !== null) {
                    $existing = OrderPayment::where('order_id', $lockedOrder->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->first();
                    if ($existing !== null) {
                        return $existing;
                    }
                }
                if (($lockedOrder->financial_version ?? 1) !== $expectedFinancialVersion) {
                    throw new ConflictHttpException(__('financial.stale_financial_state'));
                }

                $account = $this->resolveEligibleAccount($data['method'], $data['transfer_account_id'] ?? null);
                $summaryBefore = $this->financials->summary($lockedOrder);

                $excessAck = (bool) ($data['excess_acknowledged'] ?? false);
                if (! $summaryBefore['is_canceled_or_no_agreement'] && $amountAgorot > $summaryBefore['outstanding_agorot'] && ! $excessAck) {
                    throw ValidationException::withMessages([
                        'excess_acknowledged' => __('financial.excess_confirmation_required', [
                            'amount' => Money::fromAgorot($amountAgorot),
                            'remaining' => Money::fromAgorot($summaryBefore['outstanding_agorot']),
                        ]),
                    ]);
                }

                $payment = OrderPayment::create([
                    'payment_reference' => 'PAY-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                    'order_id' => $lockedOrder->id,
                    'amount_agorot' => $amountAgorot,
                    'currency' => 'ILS',
                    'method' => $data['method'],
                    'transfer_account_id' => $account?->id,
                    'transfer_account_snapshot' => $account?->toSnapshot(),
                    'paid_at' => $data['paid_at'] ?? now(),
                    'recorded_by' => $actor->id,
                    'external_reference' => $data['external_reference'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'excess_acknowledged' => $excessAck,
                    'status' => 'valid',
                    'idempotency_key' => $idempotencyKey,
                    'version' => 1,
                ]);

                $updatedOrder = $this->financials->syncOrderFinancials($lockedOrder, $actor);

                FinancialAudit::create([
                    'order_id' => $lockedOrder->id,
                    'payment_id' => $payment->id,
                    'actor_id' => $actor->id,
                    'action' => 'payment_recorded',
                    'previous_values' => [
                        'payment_status' => $summaryBefore['derived_payment_status'],
                        'net_received_agorot' => $summaryBefore['net_received_agorot'],
                    ],
                    'new_values' => [
                        'payment_reference' => $payment->payment_reference,
                        'amount_agorot' => $amountAgorot,
                        'method' => $payment->method,
                        'payment_status' => $updatedOrder->payment_status,
                        'net_received_agorot' => $updatedOrder->paid_amount_agorot,
                    ],
                    'order_revision' => $updatedOrder->financial_version,
                    'created_at' => now(),
                ]);

                DB::afterCommit(function () use ($lockedOrder, $updatedOrder, $actor, $payment) {
                    FinancialTransactionRecorded::dispatch($lockedOrder->id, 'payment_recorded', $actor->id, ['payment_id' => $payment->id]);
                    if ($updatedOrder->payment_status === 'paid') {
                        FinancialTransactionRecorded::dispatch($lockedOrder->id, 'order_fully_paid', $actor->id);
                    }
                    if ($updatedOrder->overpayment_detected) {
                        FinancialTransactionRecorded::dispatch($lockedOrder->id, 'excess_payment_detected', $actor->id);
                    }
                });

                return $payment;
            }, 5);
        } catch (QueryException $e) {
            if ($idempotencyKey !== null && str_contains((string) $e->getCode(), '23000')) {
                return OrderPayment::where('order_id', $order->id)->where('idempotency_key', $idempotencyKey)->firstOrFail();
            }

            throw $e;
        }
    }

    public function correctPayment(User $actor, OrderPayment $payment, array $data, int $expectedVersion): OrderPayment
    {
        Gate::forUser($actor)->authorize('payments.edit');

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('financial.reason_required')]);
        }

        $newAmount = Money::toAgorot((string) $data['amount']);
        if ($newAmount <= 0) {
            throw ValidationException::withMessages(['amount' => __('financial.positive_amount')]);
        }

        return DB::transaction(function () use ($actor, $payment, $data, $reason, $newAmount, $expectedVersion) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            /** @var OrderPayment $lockedPayment */
            $lockedPayment = OrderPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->version !== $expectedVersion) {
                throw new ConflictHttpException(__('financial.stale_financial_state'));
            }
            if ($lockedPayment->status === 'voided') {
                throw ValidationException::withMessages(['payment' => __('financial.cannot_edit_voided')]);
            }

            $summary = $this->financials->summary($lockedOrder);
            $resultingGross = ($summary['gross_received_agorot'] - $lockedPayment->amount_agorot) + $newAmount;
            if ($resultingGross < $summary['refunded_agorot']) {
                throw ValidationException::withMessages([
                    'amount' => __('financial.correction_violates_refunds', [
                        'refunded' => Money::fromAgorot($summary['refunded_agorot']),
                    ]),
                ]);
            }

            $account = $this->resolveEligibleAccount($data['method'], $data['transfer_account_id'] ?? null);

            $previous = [
                'amount_agorot' => $lockedPayment->amount_agorot,
                'method' => $lockedPayment->method,
                'transfer_account_id' => $lockedPayment->transfer_account_id,
                'paid_at' => $lockedPayment->paid_at?->toIso8601String(),
                'external_reference' => $lockedPayment->external_reference,
            ];

            $lockedPayment->update([
                'amount_agorot' => $newAmount,
                'method' => $data['method'],
                'transfer_account_id' => $account?->id,
                'transfer_account_snapshot' => $account?->toSnapshot(),
                'paid_at' => $data['paid_at'] ?? $lockedPayment->paid_at,
                'external_reference' => $data['external_reference'] ?? $lockedPayment->external_reference,
                'notes' => $data['notes'] ?? $lockedPayment->notes,
                'version' => $lockedPayment->version + 1,
            ]);

            $updatedOrder = $this->financials->syncOrderFinancials($lockedOrder, $actor);

            FinancialAudit::create([
                'order_id' => $lockedOrder->id,
                'payment_id' => $lockedPayment->id,
                'actor_id' => $actor->id,
                'action' => 'payment_corrected',
                'previous_values' => $previous,
                'new_values' => [
                    'amount_agorot' => $newAmount,
                    'method' => $lockedPayment->method,
                    'transfer_account_id' => $lockedPayment->transfer_account_id,
                    'payment_status' => $updatedOrder->payment_status,
                ],
                'reason' => $reason,
                'order_revision' => $updatedOrder->financial_version,
                'created_at' => now(),
            ]);

            DB::afterCommit(fn () => FinancialTransactionRecorded::dispatch($lockedOrder->id, 'payment_corrected', $actor->id, ['payment_id' => $lockedPayment->id]));

            return $lockedPayment->refresh();
        });
    }

    public function voidPayment(User $actor, OrderPayment $payment, string $reason, int $expectedVersion): OrderPayment
    {
        Gate::forUser($actor)->authorize('payments.void');

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('financial.reason_required')]);
        }

        return DB::transaction(function () use ($actor, $payment, $reason, $expectedVersion) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            /** @var OrderPayment $lockedPayment */
            $lockedPayment = OrderPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->version !== $expectedVersion) {
                throw new ConflictHttpException(__('financial.stale_financial_state'));
            }
            if ($lockedPayment->status === 'voided') {
                throw ValidationException::withMessages(['payment' => __('financial.already_voided')]);
            }

            $summary = $this->financials->summary($lockedOrder);
            $resultingGross = $summary['gross_received_agorot'] - $lockedPayment->amount_agorot;
            if ($resultingGross < $summary['refunded_agorot']) {
                throw ValidationException::withMessages([
                    'payment' => __('financial.void_violates_refunds', [
                        'refunded' => Money::fromAgorot($summary['refunded_agorot']),
                    ]),
                ]);
            }

            $lockedPayment->update([
                'status' => 'voided',
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => trim($reason),
                'version' => $lockedPayment->version + 1,
            ]);

            $updatedOrder = $this->financials->syncOrderFinancials($lockedOrder, $actor);

            FinancialAudit::create([
                'order_id' => $lockedOrder->id,
                'payment_id' => $lockedPayment->id,
                'actor_id' => $actor->id,
                'action' => 'payment_voided',
                'previous_values' => ['status' => 'valid', 'amount_agorot' => $lockedPayment->amount_agorot],
                'new_values' => ['status' => 'voided', 'payment_status' => $updatedOrder->payment_status],
                'reason' => trim($reason),
                'order_revision' => $updatedOrder->financial_version,
                'created_at' => now(),
            ]);

            DB::afterCommit(fn () => FinancialTransactionRecorded::dispatch($lockedOrder->id, 'payment_voided', $actor->id, ['payment_id' => $lockedPayment->id]));

            return $lockedPayment->refresh();
        });
    }

    private function resolveEligibleAccount(string $method, mixed $accountId): ?TransferAccount
    {
        if ($method === 'cash') {
            return null;
        }

        if (empty($accountId)) {
            throw ValidationException::withMessages(['transfer_account_id' => __('financial.transfer_account_required')]);
        }

        $account = TransferAccount::eligible()->find((int) $accountId);
        if ($account === null) {
            throw ValidationException::withMessages(['transfer_account_id' => __('financial.invalid_transfer_account')]);
        }

        return $account;
    }
}
