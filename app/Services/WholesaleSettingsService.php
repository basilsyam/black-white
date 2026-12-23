<?php

namespace App\Services;

use App\Models\AccountAudit;
use App\Models\User;
use App\Models\WholesaleSetting;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class WholesaleSettingsService
{
    public function update(User $actor, array $data): WholesaleSetting
    {
        abort_unless($actor->active && $actor->account_type === 'owner', 403);

        $staffPassword = (string) ($data['staff_password'] ?? '');
        if (! Hash::check($staffPassword, $actor->password)) {
            throw ValidationException::withMessages(['staff_password' => __('f16.staff.reauth_failed')]);
        }

        $isEnabled = (bool) ($data['is_enabled'] ?? false);
        $rawAmount = (string) ($data['min_order_ils'] ?? '0');

        try {
            $agorot = Money::toAgorot($rawAmount);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['min_order_ils' => __('f18.settings.invalid_amount')]);
        }

        if ($agorot < 0 || ($isEnabled && $agorot === 0)) {
            throw ValidationException::withMessages(['min_order_ils' => __('f18.settings.invalid_amount')]);
        }

        $expectedVersion = isset($data['version']) ? (int) $data['version'] : null;

        return DB::transaction(function () use ($actor, $isEnabled, $agorot, $expectedVersion) {
            $setting = WholesaleSetting::query()->orderBy('id')->lockForUpdate()->first();
            if ($setting === null) {
                $setting = WholesaleSetting::create([
                    'is_enabled' => false,
                    'min_order_agorot' => 0,
                    'currency' => 'ILS',
                    'version' => 1,
                ]);
            }

            if ($expectedVersion !== null && $setting->version !== $expectedVersion) {
                throw new ConflictHttpException(__('accounts.conflict'));
            }

            $before = [
                'is_enabled' => $setting->is_enabled,
                'min_order_agorot' => $setting->min_order_agorot,
            ];

            $setting->forceFill([
                'is_enabled' => $isEnabled,
                'min_order_agorot' => $agorot,
                'version' => $setting->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            AccountAudit::create([
                'actor_id' => $actor->id,
                'target_id' => $actor->id,
                'action' => 'wholesale.settings_updated',
                'changes' => [
                    'before' => $before,
                    'after' => [
                        'is_enabled' => $setting->is_enabled,
                        'min_order_agorot' => $setting->min_order_agorot,
                    ],
                ],
            ]);

            return $setting->refresh();
        }, 3);
    }
}
