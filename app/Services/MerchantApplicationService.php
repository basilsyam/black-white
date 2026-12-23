<?php

namespace App\Services;

use App\Events\MerchantApplicationSubmitted;
use App\Models\AccountAudit;
use App\Models\MerchantApplication;
use App\Models\MerchantProfileChange;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MerchantApplicationService
{
    public function submit(User $applicant, array $data): MerchantApplication
    {
        abort_unless($applicant->active && $applicant->account_type === 'customer', 403);

        $phone = PhoneNumber::normalizeWithCallingCode(
            $data['country_calling_code'] ?? null,
            $data['phone'] ?? null,
            $data['phone_region'] ?? null,
        ) ?? PhoneNumber::normalizeE164($data['phone'] ?? null);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('accounts.phone_format')]);
        }

        try {
            return DB::transaction(function () use ($applicant, $data, $phone) {
                $locked = User::whereKey($applicant->id)->lockForUpdate()->firstOrFail();

                if ($locked->merchant_status === 'approved') {
                    throw new ConflictHttpException(__('f17.errors.already_approved'));
                }
                if ($locked->merchant_status === 'suspended') {
                    throw new ConflictHttpException(__('f17.errors.entitlement_suspended'));
                }
                if ($locked->merchant_status === 'pending'
                    || MerchantApplication::where('user_id', $locked->id)->where('status', 'pending')->exists()) {
                    throw new ConflictHttpException(__('f17.errors.already_pending'));
                }

                $application = MerchantApplication::create([
                    'user_id' => $locked->id,
                    'business_name' => trim((string) $data['business_name']),
                    'responsible_name' => trim((string) $data['responsible_name']),
                    'business_phone' => $phone,
                    'business_email' => strtolower(trim((string) $data['email'])),
                    'country' => trim((string) $data['country']),
                    'city' => trim((string) $data['city']),
                    'business_address' => trim((string) $data['business_address']),
                    'status' => 'pending',
                    'version' => 1,
                ]);

                $locked->forceFill([
                    'merchant_status' => 'pending',
                ])->save();

                $this->audit($locked, $locked, 'merchant.application_submitted', [
                    'application_id' => $application->id,
                    'reference' => $application->reference,
                    'status' => 'pending',
                ]);

                DB::afterCommit(fn () => event(new MerchantApplicationSubmitted($locked->id)));

                return $application;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException(__('f17.errors.already_pending'));
        }
    }

    public function submitProfileChange(User $merchant, array $data): MerchantProfileChange
    {
        abort_unless($merchant->isApprovedMerchant(), 403);

        $phone = PhoneNumber::normalizeWithCallingCode(
            $data['country_calling_code'] ?? null,
            $data['phone'] ?? null,
            $data['phone_region'] ?? null,
        ) ?? PhoneNumber::normalizeE164($data['phone'] ?? null);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('accounts.phone_format')]);
        }

        try {
            return DB::transaction(function () use ($merchant, $data, $phone) {
                $locked = User::whereKey($merchant->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->isApprovedMerchant(), 403);

                if (MerchantProfileChange::where('user_id', $locked->id)->where('status', 'pending')->exists()) {
                    throw new ConflictHttpException(__('f17.errors.profile_change_pending'));
                }

                $application = MerchantApplication::query()
                    ->where('user_id', $locked->id)
                    ->where('status', 'approved')
                    ->latest('id')
                    ->first();

                if ($application === null) {
                    // Legacy approved merchant without an application row: create baseline from existing user record.
                    $application = MerchantApplication::create([
                        'user_id' => $locked->id,
                        'business_name' => $locked->name,
                        'responsible_name' => $locked->name,
                        'business_phone' => $locked->phone_canonical ?? $locked->phone ?? $phone,
                        'business_email' => $locked->email ?? strtolower(trim((string) $data['email'])),
                        'country' => trim((string) $data['country']),
                        'city' => trim((string) $data['city']),
                        'business_address' => trim((string) $data['business_address']),
                        'status' => 'approved',
                        'decision_by' => $locked->decision_by,
                        'decision_at' => $locked->decision_at ?? now(),
                        'version' => 1,
                    ]);
                }

                $change = MerchantProfileChange::create([
                    'user_id' => $locked->id,
                    'application_id' => $application->id,
                    'business_name' => trim((string) $data['business_name']),
                    'responsible_name' => trim((string) $data['responsible_name']),
                    'business_phone' => $phone,
                    'business_email' => strtolower(trim((string) $data['email'])),
                    'country' => trim((string) $data['country']),
                    'city' => trim((string) $data['city']),
                    'business_address' => trim((string) $data['business_address']),
                    'status' => 'pending',
                ]);

                $this->audit($locked, $locked, 'merchant.profile_change_requested', [
                    'change_id' => $change->id,
                    'application_id' => $application->id,
                ]);

                return $change;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException(__('f17.errors.profile_change_pending'));
        }
    }

    public function decide(
        User $actor,
        MerchantApplication $application,
        string $decision,
        ?string $reason,
        string $staffPassword,
        ?int $expectedVersion = null
    ): MerchantApplication {
        $this->requireAdmin($actor, $staffPassword);

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => __('f17.errors.invalid_decision')]);
        }

        $cleanReason = trim((string) ($reason ?? ''));
        if ($decision === 'rejected' && $cleanReason === '') {
            throw ValidationException::withMessages(['reason' => __('f17.errors.rejection_reason_required')]);
        }

        return DB::transaction(function () use ($actor, $application, $decision, $cleanReason, $expectedVersion) {
            $lockedApp = MerchantApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $target = User::whereKey($lockedApp->user_id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $lockedApp->version !== $expectedVersion) {
                throw new ConflictHttpException(__('accounts.conflict'));
            }
            if ($lockedApp->status !== 'pending' || ! $target->active) {
                throw new ConflictHttpException(__('accounts.conflict'));
            }
            if (! in_array($target->account_type, ['customer', 'merchant'], true)) {
                abort(403);
            }

            $before = $lockedApp->status;
            $lockedApp->forceFill([
                'status' => $decision,
                'rejection_reason' => $decision === 'rejected' ? $cleanReason : null,
                'decision_by' => $actor->id,
                'decision_at' => now(),
                'version' => $lockedApp->version + 1,
            ])->save();

            $target->forceFill([
                'merchant_status' => $decision,
                'decision_by' => $actor->id,
                'decision_at' => now(),
            ])->save();

            $this->audit($actor, $target, 'merchant.application_decided', [
                'application_id' => $lockedApp->id,
                'reference' => $lockedApp->reference,
                'status' => ['before' => $before, 'after' => $decision],
                'reason' => $cleanReason !== '' ? $cleanReason : null,
            ]);

            return $lockedApp->refresh();
        }, 3);
    }

    public function suspendEntitlement(User $actor, User $target, string $reason, string $staffPassword): User
    {
        $this->requireAdmin($actor, $staffPassword);
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => __('f17.errors.reason_required')]);
        }

        return DB::transaction(function () use ($actor, $target, $cleanReason) {
            $locked = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->account_type, ['customer', 'merchant'], true), 403);
            if ($locked->merchant_status !== 'approved') {
                throw new ConflictHttpException(__('accounts.conflict'));
            }

            $locked->forceFill([
                'merchant_status' => 'suspended',
                'decision_by' => $actor->id,
                'decision_at' => now(),
            ])->save();

            $latestApproved = MerchantApplication::where('user_id', $locked->id)
                ->where('status', 'approved')
                ->latest('id')
                ->lockForUpdate()
                ->first();
            if ($latestApproved) {
                $latestApproved->forceFill([
                    'status' => 'suspended',
                    'suspension_reason' => $cleanReason,
                    'decision_by' => $actor->id,
                    'decision_at' => now(),
                    'version' => $latestApproved->version + 1,
                ])->save();
            }

            $this->audit($actor, $locked, 'merchant.entitlement_suspended', [
                'merchant_status' => ['before' => 'approved', 'after' => 'suspended'],
                'reason' => $cleanReason,
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function reactivateEntitlement(User $actor, User $target, string $reason, string $staffPassword): User
    {
        $this->requireAdmin($actor, $staffPassword);
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => __('f17.errors.reason_required')]);
        }

        return DB::transaction(function () use ($actor, $target, $cleanReason) {
            $locked = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->account_type, ['customer', 'merchant'], true), 403);
            if (! $locked->active || $locked->merchant_status !== 'suspended') {
                throw new ConflictHttpException(__('accounts.conflict'));
            }

            $locked->forceFill([
                'merchant_status' => 'approved',
                'decision_by' => $actor->id,
                'decision_at' => now(),
            ])->save();

            $latestSuspended = MerchantApplication::where('user_id', $locked->id)
                ->where('status', 'suspended')
                ->latest('id')
                ->lockForUpdate()
                ->first();
            if ($latestSuspended) {
                $latestSuspended->forceFill([
                    'status' => 'approved',
                    'suspension_reason' => null,
                    'decision_by' => $actor->id,
                    'decision_at' => now(),
                    'version' => $latestSuspended->version + 1,
                ])->save();
            }

            $this->audit($actor, $locked, 'merchant.entitlement_reactivated', [
                'merchant_status' => ['before' => 'suspended', 'after' => 'approved'],
                'reason' => $cleanReason,
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function reviewProfileChange(
        User $actor,
        MerchantProfileChange $change,
        string $decision,
        ?string $reason,
        string $staffPassword
    ): MerchantProfileChange {
        $this->requireAdmin($actor, $staffPassword);

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => __('f17.errors.invalid_decision')]);
        }
        $cleanReason = trim((string) ($reason ?? ''));
        if ($decision === 'rejected' && $cleanReason === '') {
            throw ValidationException::withMessages(['reason' => __('f17.errors.rejection_reason_required')]);
        }

        return DB::transaction(function () use ($actor, $change, $decision, $cleanReason) {
            $locked = MerchantProfileChange::whereKey($change->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new ConflictHttpException(__('accounts.conflict'));
            }

            $app = MerchantApplication::whereKey($locked->application_id)->lockForUpdate()->firstOrFail();
            $target = User::whereKey($locked->user_id)->lockForUpdate()->firstOrFail();

            if ($decision === 'approved') {
                $app->forceFill([
                    'business_name' => $locked->business_name,
                    'responsible_name' => $locked->responsible_name,
                    'business_phone' => $locked->business_phone,
                    'business_email' => $locked->business_email,
                    'country' => $locked->country,
                    'city' => $locked->city,
                    'business_address' => $locked->business_address,
                    'version' => $app->version + 1,
                ])->save();
            }

            $locked->forceFill([
                'status' => $decision,
                'review_reason' => $cleanReason !== '' ? $cleanReason : null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit($actor, $target, 'merchant.profile_change_reviewed', [
                'change_id' => $locked->id,
                'decision' => $decision,
                'reason' => $cleanReason !== '' ? $cleanReason : null,
            ]);

            return $locked->refresh();
        }, 3);
    }

    private function requireAdmin(User $actor, string $staffPassword): void
    {
        abort_unless($actor->active && $actor->account_type === 'owner', 403);
        if (! Hash::check($staffPassword, $actor->password)) {
            throw ValidationException::withMessages(['staff_password' => __('f16.staff.reauth_failed')]);
        }
    }

    private function audit(?User $actor, User $target, string $action, array $changes): void
    {
        AccountAudit::create([
            'actor_id' => $actor?->id,
            'target_id' => $target->id,
            'action' => $action,
            'changes' => $changes,
        ]);
    }
}
