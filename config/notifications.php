<?php

return [
    'whatsapp_enabled' => (bool) env('WHATSAPP_ENABLED', false),
    'whatsapp_provider' => env('WHATSAPP_PROVIDER', 'unconfigured'),
    'telegram_enabled' => (bool) env('TELEGRAM_ENABLED', false),
    'telegram_bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'telegram_sales_chat_id' => env('TELEGRAM_SALES_CHAT_ID'),
    'polling_interval_ms' => (int) env('NOTIFICATION_POLL_INTERVAL_MS', 15000),
    'outbox_max_attempts' => 5,
    'retry_backoff_seconds' => [60, 300, 900, 3600, 7200],
    'defaults' => [
        'pending_new_minutes' => 30,
        'pending_awaiting_minutes' => 120,
        'reminder_repeat_minutes' => 60,
        'polling_interval_ms' => 15000,
        'enable_non_critical' => true,
    ],
];
