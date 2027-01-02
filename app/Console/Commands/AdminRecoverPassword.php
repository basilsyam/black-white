<?php

namespace App\Console\Commands;

use App\Models\AccountAudit;
use App\Models\User;
use App\Services\StaffRecoveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AdminRecoverPassword extends Command
{
    protected $signature = 'admin:recover-password {--email= : Registered owner email or username}';

    protected $description = 'Emergency CLI-only password recovery for an eligible active owner account (preserves 2FA).';

    public function handle(StaffRecoveryService $recovery): int
    {
        if (! $this->input->isInteractive() && app()->environment('production')) {
            $this->error('This command must be run interactively.');

            return self::FAILURE;
        }

        $identifier = trim((string) ($this->option('email') ?: $this->ask('Owner email or username')));
        if ($identifier === '') {
            $this->error('Identifier is required.');

            return self::FAILURE;
        }

        $needle = strtolower($identifier);
        $user = User::query()
            ->where('account_type', 'owner')
            ->where(fn ($q) => $q->whereRaw('LOWER(email) = ?', [$needle])->orWhereRaw('LOWER(username) = ?', [$needle]))
            ->first();

        if (! $user || ! $user->active) {
            $this->error('No active eligible owner account found.');

            return self::FAILURE;
        }

        $this->warn("Target owner account: ID #{$user->id} ({$user->name})");
        if (! $this->confirm('Confirm emergency password rotation? All active sessions will be invalidated (2FA is preserved).', false)) {
            $this->info('Operation canceled.');

            return self::SUCCESS;
        }

        $password = (string) $this->secret('Enter new password (min 12 chars)');
        $confirm = (string) $this->secret('Confirm new password');

        if (strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::FAILURE;
        }
        if (! hash_equals($password, $confirm)) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $password, $recovery) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked->password = $password;
            $locked->must_change_password = false;
            $locked->temp_password_expires_at = null;
            $recovery->revokeSessionsLocked($locked);
            $locked->save();

            AccountAudit::create([
                'actor_id' => $locked->id,
                'target_id' => $locked->id,
                'action' => 'staff.emergency_cli_password_recovered',
                'changes' => [
                    'source' => 'cli',
                    'totp_preserved' => $locked->hasTotpEnabled(),
                ],
            ]);
        }, 3);

        $this->info('Owner password updated and previous sessions revoked. 2FA settings were preserved.');

        return self::SUCCESS;
    }
}
