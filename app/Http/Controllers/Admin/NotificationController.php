<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\NotificationPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('notifications.read_own');

        $query = AdminNotification::query()
            ->where('recipient_id', $request->user()->id)
            ->latest('id');

        if ($request->filled('type')) {
            $query->where('notification_type', $request->query('type'));
        }
        if ($request->query('state') === 'unread') {
            $query->whereNull('read_at');
        } elseif ($request->query('state') === 'read') {
            $query->whereNotNull('read_at');
        }

        $notifications = $query->paginate(25)->withQueryString();
        $unreadCount = AdminNotification::where('recipient_id', $request->user()->id)
            ->whereNull('read_at')
            ->count();

        return view('notifications.admin.index', compact('notifications', 'unreadCount'));
    }

    public function poll(Request $request): JsonResponse
    {
        Gate::authorize('notifications.read_own');

        $userId = $request->user()->id;
        $afterId = (int) $request->query('after_id', 0);

        $unreadCount = AdminNotification::where('recipient_id', $userId)
            ->whereNull('read_at')
            ->count();

        $recent = AdminNotification::where('recipient_id', $userId)
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (AdminNotification $n) => [
                'id' => $n->id,
                'type' => $n->notification_type,
                'message' => $n->localizedMessage(),
                'priority' => $n->priority,
                'read' => $n->read_at !== null,
                'url' => ($n->required_permission === null || $request->user()->can($n->required_permission))
                    ? $n->targetUrl()
                    : null,
                'created_at' => $n->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json([
            'unread_count' => $unreadCount,
            'notifications' => $recent,
        ]);
    }

    public function markRead(Request $request, AdminNotification $notification)
    {
        Gate::authorize('notifications.read_own');
        abort_unless($notification->recipient_id === $request->user()->id, 403);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.notifications.index');
    }

    public function markAllRead(Request $request)
    {
        Gate::authorize('notifications.read_own');

        AdminNotification::where('recipient_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.notifications.index')->with('notice', __('notifications.all_marked_read'));
    }

    public function preferences()
    {
        Gate::authorize('notifications.manage_settings');

        $prefs = [
            'pending_new_minutes' => NotificationPreference::getInt('pending_new_minutes', 30),
            'pending_awaiting_minutes' => NotificationPreference::getInt('pending_awaiting_minutes', 120),
            'reminder_repeat_minutes' => NotificationPreference::getInt('reminder_repeat_minutes', 60),
            'polling_interval_ms' => NotificationPreference::getInt('polling_interval_ms', 15000),
            'enable_non_critical' => NotificationPreference::getBool('enable_non_critical', true),
        ];

        return view('notifications.admin.preferences', compact('prefs'));
    }

    public function updatePreferences(Request $request)
    {
        Gate::authorize('notifications.manage_settings');

        $data = $request->validate([
            'pending_new_minutes' => ['required', 'integer', 'min:5', 'max:10080'],
            'pending_awaiting_minutes' => ['required', 'integer', 'min:5', 'max:10080'],
            'reminder_repeat_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'polling_interval_ms' => ['required', 'integer', 'min:5000', 'max:300000'],
            'enable_non_critical' => ['nullable', 'boolean'],
        ]);

        $actorId = $request->user()->id;
        NotificationPreference::setValue('pending_new_minutes', (string) $data['pending_new_minutes'], $actorId);
        NotificationPreference::setValue('pending_awaiting_minutes', (string) $data['pending_awaiting_minutes'], $actorId);
        NotificationPreference::setValue('reminder_repeat_minutes', (string) $data['reminder_repeat_minutes'], $actorId);
        NotificationPreference::setValue('polling_interval_ms', (string) $data['polling_interval_ms'], $actorId);
        NotificationPreference::setValue('enable_non_critical', $request->boolean('enable_non_critical') ? '1' : '0', $actorId);

        return redirect()->route('admin.notifications.preferences')->with('notice', __('notifications.preferences_saved'));
    }
}
