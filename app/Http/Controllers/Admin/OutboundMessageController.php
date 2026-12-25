<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OutboundMessage;
use App\Services\TelegramOrderNotificationService;
use App\Services\WhatsAppReceiptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OutboundMessageController extends Controller
{
    public function __construct(
        private WhatsAppReceiptService $receipts,
        private TelegramOrderNotificationService $telegram,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('notifications.manage_settings');

        $query = OutboundMessage::query()->with('order')->latest('id');
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $messages = $query->paginate(25)->withQueryString();
        $whatsappEnabled = $this->receipts->isIntegrationEnabled();
        $telegramEnabled = $this->telegram->isConfigured();

        return view('notifications.admin.outbox', compact('messages', 'whatsappEnabled', 'telegramEnabled'));
    }

    public function show(OutboundMessage $outboundMessage)
    {
        Gate::authorize('notifications.manage_settings');
        $outboundMessage->load('order');
        $whatsappEnabled = $this->receipts->isIntegrationEnabled();
        $telegramEnabled = $this->telegram->isConfigured();

        return view('notifications.admin.outbox-show', [
            'message' => $outboundMessage,
            'whatsappEnabled' => $whatsappEnabled,
            'telegramEnabled' => $telegramEnabled,
        ]);
    }

    public function retry(Request $request, OutboundMessage $outboundMessage)
    {
        $updated = $outboundMessage->channel === 'telegram'
            ? $this->telegram->retryMessage($request->user(), $outboundMessage)
            : $this->receipts->retryMessage($request->user(), $outboundMessage);

        return $request->expectsJson()
            ? response()->json(['message' => $updated])
            : redirect()->route('admin.outbound-messages.show', $outboundMessage)->with('notice', __('notifications.retry_dispatched'));
    }

    public function approveHistorical(Request $request, OutboundMessage $outboundMessage)
    {
        $updated = $this->receipts->approveHistoricalSend($request->user(), $outboundMessage);

        return $request->expectsJson()
            ? response()->json(['message' => $updated])
            : redirect()->route('admin.outbound-messages.show', $outboundMessage)->with('notice', __('notifications.historical_approved'));
    }
}
