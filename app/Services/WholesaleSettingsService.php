<?php

namespace App\Services;

use App\Models\AccountAudit;
use App\Models\StoreSetting;
use App\Models\User;
use App\Models\WholesaleSetting;
use App\Support\Money;
use App\Support\RequestSchema;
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

        return DB::transaction(function () use ($actor, $data, $isEnabled, $agorot, $expectedVersion) {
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

            $retailLimit = isset($data['retail_perfume_limit']) ? max(1, (int) $data['retail_perfume_limit']) : null;
            $retailBefore = null;
            $retailAfter = null;
            if ($retailLimit !== null && RequestSchema::hasTable('store_settings')) {
                $storeSetting = StoreSetting::query()->orderBy('id')->lockForUpdate()->first();
                if ($storeSetting === null) {
                    $storeSetting = StoreSetting::create([
                        'retail_perfume_limit' => 2,
                        'version' => 1,
                    ]);
                }
                $retailBefore = (int) $storeSetting->retail_perfume_limit;
                $storeSetting->forceFill([
                    'retail_perfume_limit' => $retailLimit,
                    'version' => $storeSetting->version + 1,
                    'updated_by' => $actor->id,
                ])->save();
                $retailAfter = $retailLimit;
            }

            AccountAudit::create([
                'actor_id' => $actor->id,
                'target_id' => $actor->id,
                'action' => 'wholesale.settings_updated',
                'changes' => [
                    'before' => array_merge($before, $retailBefore !== null ? ['retail_perfume_limit' => $retailBefore] : []),
                    'after' => array_merge([
                        'is_enabled' => $setting->is_enabled,
                        'min_order_agorot' => $setting->min_order_agorot,
                    ], $retailAfter !== null ? ['retail_perfume_limit' => $retailAfter] : []),
                ],
            ]);

            return $setting->refresh();
        }, 3);
    }
}
