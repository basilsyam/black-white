<?php

namespace App\Services;

use App\Events\FinancialTransactionRecorded;
use App\Events\MerchantApplicationSubmitted;
use App\Events\OrderSubmitted;
use App\Events\OrderWorkflowUpdated;
use App\Models\AdminNotification;
use App\Models\NotificationPreference;
use App\Models\Order;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

class NotificationService
{
    public function __construct(private WhatsAppReceiptService $receipts) {}

    /**
     * Resolve active eligible recipients (owner + active employees holding required permission).
     *
     * @return Collection<int, User>
     */
    public function resolveRecipients(?string $requiredPermission, bool $ownerOnly = false): Collection
    {
        $users = User::query()
            ->where('active', true)
            ->whereIn('account_type', $ownerOnly ? ['owner'] : ['owner', 'employee'])
            ->get();

        if ($requiredPermission === null) {
            return $users->values();
        }

        return $users->filter(fn (User $u) => Permissions::allows($u, $requiredPermission))->values();
    }

    /**
     * Create one idempotent notification per eligible recipient for a given event_key.
     */
    public function notify(
        string $notificationType,
        string $eventKey,
        string $translationKey,
        array $translationParams,
        string $entityType,
        ?int $entityId,
        ?string $requiredPermission,
        string $priority = 'normal',
        bool $ownerOnly = false,
        bool $isCritical = true
    ): int {
        if (! $isCritical && ! NotificationPreference::getBool('enable_non_critical', true)) {
            return 0;
        }

        $recipients = $this->resolveRecipients($requiredPermission, $ownerOnly);
        $createdCount = 0;

        foreach ($recipients as $recipient) {
            try {
                AdminNotification::create([
                    'recipient_id' => $recipient->id,
                    'notification_type' => $notificationType,
                    'event_key' => $eventKey,
                    'translation_key' => $translationKey,
                    'translation_params' => $translationParams,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'required_permission' => $requiredPermission,
                    'priority' => $priority,
                    'created_at' => now(),
                ]);
                $createdCount++;
            } catch (QueryException $e) {
                if (! str_contains((string) $e->getCode(), '23000')) {
                    throw $e;
                }
            }
        }

        return $createdCount;
    }

    public function handleOrderSubmitted(OrderSubmitted $event): void
    {
        $order = Order::with('items')->find($event->orderId);
        if ($order === null) {
            return;
        }

        $this->notify(
            notificationType: 'order_created',
            eventKey: "order_submitted:{$order->id}",
            translationKey: 'notifications.events.order_submitted',
            translationParams: ['order_number' => $order->order_number, 'source' => $order->source],
            entityType: 'order',
            entityId: $order->id,
            requiredPermission: 'orders.view',
            priority: 'high',
            isCritical: true,
        );

        if ($order->source === 'website' || $order->outbox()->where('purpose', 'initial_whatsapp_receipt')->exists()) {
            $outbound = $this->receipts->ensureInitialReceiptRecord($order);
            if ($this->receipts->isIntegrationEnabled() && ! $outbound->requires_review) {
                $this->receipts->dispatchMessage($outbound);
            }
        }
    }

    public function handleOrderWorkflowUpdated(OrderWorkflowUpdated $event): void
    {
        $order = Order::find($event->orderId);
        if ($order === null) {
            return;
        }

        $priority = in_array($event->eventType, ['order_canceled', 'financial_review_requested'], true) ? 'high' : 'normal';
        $permission = $event->eventType === 'financial_review_requested' ? 'refunds.request' : 'orders.view';

        $this->notify(
            notificationType: $event->eventType,
            eventKey: "workflow:{$order->id}:v{$order->version}:{$event->eventType}",
            translationKey: "notifications.events.{$event->eventType}",
            translationParams: ['order_number' => $order->order_number, 'status' => $order->status],
            entityType: 'order',
            entityId: $order->id,
            requiredPermission: $permission,
            priority: $priority,
            isCritical: in_array($event->eventType, ['order_confirmed', 'order_canceled', 'financial_review_requested'], true),
        );
    }

    public function handleFinancialTransaction(FinancialTransactionRecorded $event): void
    {
        $order = Order::find($event->orderId);
        if ($order === null) {
            return;
        }

        $isRefundEvent = str_starts_with($event->eventType, 'refund_');
        $permission = $isRefundEvent ? 'refunds.decide' : 'payments.view';
        $priority = in_array($event->eventType, ['excess_payment_detected', 'refund_requested', 'payment_voided'], true) ? 'high' : 'normal';

        $this->notify(
            notificationType: $event->eventType,
            eventKey: "financial:{$order->id}:fv{$order->financial_version}:{$event->eventType}:".($event->context['payment_id'] ?? $event->context['review_id'] ?? $event->context['refund_id'] ?? 0),
            translationKey: "notifications.events.{$event->eventType}",
            translationParams: ['order_number' => $order->order_number],
            entityType: 'order',
            entityId: $order->id,
            requiredPermission: $permission,
            priority: $priority,
            isCritical: true,
        );
    }

    public function handleMerchantApplication(MerchantApplicationSubmitted $event): void
    {
        $merchant = User::find($event->merchantId);
        if ($merchant === null) {
            return;
        }

        $this->notify(
            notificationType: 'merchant_registered',
            eventKey: "merchant_registered:{$merchant->id}",
            translationKey: 'notifications.events.merchant_registered',
            translationParams: ['name' => $merchant->name],
            entityType: 'merchant',
            entityId: $merchant->id,
            requiredPermission: 'merchants.view',
            priority: 'high',
            isCritical: true,
        );
    }
}
