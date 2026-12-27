<?php

use App\Http\Requests\AccountRequest;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Services\Accounts;
use App\Services\BackupService;
use App\Services\PendingOrderReminderService;
use App\Services\TelegramOrderNotificationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('accounts:create-owner', function (Accounts $accounts) {
    if (! $this->input->isInteractive() || User::where('account_type', 'owner')->exists()) {
        $this->error('Owner setup requires an interactive terminal and no existing owner.');

        return 1;
    }

    $data = [
        'name' => trim((string) $this->ask('Owner name')),
        'username' => strtolower(trim((string) $this->ask('Owner username'))),
        'password' => $this->secret('Owner password', false),
        'password_confirmation' => $this->secret('Confirm owner password', false),
    ];
    try {
        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'regex:/\A[a-z0-9][a-z0-9._-]{2,39}\z/', 'unique:users,username'],
            'password' => ['required', ...AccountRequest::passwordRules()],
        ])->validate();
        $accounts->create($validated, 'owner');
    } catch (ValidationException $exception) {
        foreach ($exception->errors() as $messages) {
            foreach ($messages as $message) {
                $this->error($message);
            }
        }

        return 1;
    }

    $this->info('Owner account created.');

    return 0;
})->purpose('Create the first and only owner interactively');

Artisan::command('notifications:check-reminders', function (PendingOrderReminderService $reminders) {
    $count = $reminders->checkAndNotify();
    $this->info("Generated {$count} pending order reminder(s).");

    return 0;
})->purpose('Check pending orders and emit idempotent reminders');

Artisan::command('notifications:process-outbox', function (TelegramOrderNotificationService $telegram) {
    if (! $telegram->isConfigured()) {
        $this->info('Telegram integration is disabled. Skipping external dispatch.');

        return 0;
    }

    $messages = OutboundMessage::query()
        ->with('order')
        ->where('channel', TelegramOrderNotificationService::CHANNEL)
        ->whereIn('status', ['pending', 'retryable_failure'])
        ->where('requires_review', false)
        ->where(fn ($q) => $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now()))
        ->orderBy('id')
        ->limit(50)
        ->get();

    foreach ($messages as $message) {
        if ($message->order !== null) {
            $telegram->deliver($message->order, $message);
        }
    }

    $this->info("Processed {$messages->count()} outbound Telegram message(s).");

    return 0;
})->purpose('Process eligible outbound Telegram messages');

Schedule::command('notifications:check-reminders')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('notifications:process-outbox')->everyMinute()->withoutOverlapping(10);

Artisan::command('backups:run-scheduled', function (BackupService $backups) {
    $record = $backups->createBackup(null, 'scheduled');
    $pruned = $backups->pruneExpiredBackups();
    $this->info("Scheduled backup {$record->backup_uuid} ({$record->status}); pruned {$pruned}.");

    return 0;
})->purpose('Create daily scheduled backup and prune expired backups');

Schedule::command('backups:run-scheduled')->dailyAt('03:00')->timezone('Asia/Hebron')->withoutOverlapping(60);
