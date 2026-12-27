<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OutboundMessage;
use App\Services\TelegramOrderNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OutboundMessageController extends Controller
{
    public function __construct(
        private TelegramOrderNotificationService $telegram,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('notifications.manage_settings');

        $query = OutboundMessage::query()
            ->where('channel', TelegramOrderNotificationService::CHANNEL)
            ->with('order')
            ->latest('id');
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $messages = $query->paginate(25)->withQueryString();
        $telegramEnabled = $this->telegram->isConfigured();

        return view('notifications.admin.outbox', compact('messages', 'telegramEnabled'));
    }

    public function show(OutboundMessage $outboundMessage)
    {
        Gate::authorize('notifications.manage_settings');
        $outboundMessage->load('order');
        $telegramEnabled = $this->telegram->isConfigured();

        return view('notifications.admin.outbox-show', [
            'message' => $outboundMessage,
            'telegramEnabled' => $telegramEnabled,
        ]);
    }

    public function retry(Request $request, OutboundMessage $outboundMessage)
    {
        $updated = $this->telegram->retryMessage($request->user(), $outboundMessage);

        return $request->expectsJson()
            ? response()->json(['message' => $updated])
            : redirect()->route('admin.outbound-messages.show', $outboundMessage)->with('notice', __('notifications.retry_dispatched'));
    }
}
