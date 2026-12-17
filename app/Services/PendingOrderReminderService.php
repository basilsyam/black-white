<?php

namespace App\Services;

use App\Models\NotificationPreference;
use App\Models\Order;

class PendingOrderReminderService
{
    public function __construct(private NotificationService $notifications) {}

    public function checkAndNotify(): int
    {
        $newMinutes = NotificationPreference::getInt('pending_new_minutes', 30);
        $awaitingMinutes = NotificationPreference::getInt('pending_awaiting_minutes', 120);
        $repeatMinutes = max(5, NotificationPreference::getInt('reminder_repeat_minutes', 60));

        $sent = 0;

        // 1. New orders not contacted within configured duration
        $newCutoff = now()->subMinutes($newMinutes);
        $newOrders = Order::query()
            ->where('status', 'new')
            ->whereNull('last_contacted_at')
            ->where('submitted_at', '<=', $newCutoff)
            ->get();

        foreach ($newOrders as $order) {
            $waiting = (int) $order->submitted_at->diffInMinutes(now());
            $cycle = intdiv(max(0, $waiting - $newMinutes), $repeatMinutes);

            $sent += $this->notifications->notify(
                notificationType: 'pending_order_reminder',
                eventKey: "reminder:{$order->id}:new:cycle:{$cycle}",
                translationKey: 'notifications.events.pending_new_reminder',
                translationParams: ['order_number' => $order->order_number, 'minutes' => $waiting],
                entityType: 'order',
                entityId: $order->id,
                requiredPermission: 'orders.view',
                priority: 'high',
                isCritical: true,
            );
        }

        // 2. Orders awaiting customer response beyond configured duration
        $awaitingCutoff = now()->subMinutes($awaitingMinutes);
        $awaitingOrders = Order::query()
            ->whereIn('status', ['awaiting_response', 'contacted'])
            ->where(function ($q) use ($awaitingCutoff) {
                $q->where('last_contacted_at', '<=', $awaitingCutoff)
                    ->orWhere(fn ($sub) => $sub->whereNull('last_contacted_at')->where('updated_at', '<=', $awaitingCutoff));
            })
            ->get();

        foreach ($awaitingOrders as $order) {
            $since = $order->last_contacted_at ?? $order->updated_at;
            $waiting = (int) $since->diffInMinutes(now());
            $cycle = intdiv(max(0, $waiting - $awaitingMinutes), $repeatMinutes);

            $sent += $this->notifications->notify(
                notificationType: 'pending_order_reminder',
                eventKey: "reminder:{$order->id}:awaiting:cycle:{$cycle}",
                translationKey: 'notifications.events.pending_awaiting_reminder',
                translationParams: ['order_number' => $order->order_number, 'minutes' => $waiting],
                entityType: 'order',
                entityId: $order->id,
                requiredPermission: 'orders.view',
                priority: 'normal',
                isCritical: true,
            );
        }

        return $sent;
    }
}
