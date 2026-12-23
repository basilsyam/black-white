<?php

namespace App\Services;

use App\Models\CustomerAddress;
use App\Models\DeliveryRegion;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerAddressService
{
    /**
     * @return Collection<int, CustomerAddress>
     */
    public function listFor(User $user): Collection
    {
        return CustomerAddress::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderByDesc('updated_at')
            ->get();
    }

    public function create(User $user, array $data): CustomerAddress
    {
        $normalized = $this->normalizePayload($data);

        return DB::transaction(function () use ($user, $normalized) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $hasAny = CustomerAddress::where('user_id', $user->id)->exists();
            $makeDefault = (bool) ($normalized['is_default'] || ! $hasAny);

            if ($makeDefault) {
                CustomerAddress::where('user_id', $user->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $address = new CustomerAddress($normalized);
            $address->user_id = $user->id;
            $address->is_default = $makeDefault;
            $address->save();

            return $address->refresh();
        }, 3);
    }

    public function update(User $user, CustomerAddress $address, array $data): CustomerAddress
    {
        abort_unless($address->user_id === $user->id, 403);
        $normalized = $this->normalizePayload($data);

        return DB::transaction(function () use ($user, $address, $normalized) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = CustomerAddress::whereKey($address->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $makeDefault = (bool) $normalized['is_default'];
            if ($makeDefault && ! $locked->is_default) {
                CustomerAddress::where('user_id', $user->id)
                    ->where('is_default', true)
                    ->where('id', '!=', $locked->id)
                    ->update(['is_default' => false]);
            }

            // If unchecking default while it's the only address, keep it default.
            if (! $makeDefault && $locked->is_default) {
                $hasOther = CustomerAddress::where('user_id', $user->id)->where('id', '!=', $locked->id)->exists();
                if (! $hasOther) {
                    $makeDefault = true;
                }
            }

            $locked->fill($normalized);
            $locked->is_default = $makeDefault;
            $locked->save();

            if (! $makeDefault && ! CustomerAddress::where('user_id', $user->id)->where('is_default', true)->exists()) {
                $replacement = CustomerAddress::where('user_id', $user->id)
                    ->where('id', '!=', $locked->id)
                    ->orderByDesc('updated_at')
                    ->first();
                if ($replacement) {
                    $replacement->is_default = true;
                    $replacement->save();
                }
            }

            return $locked->refresh();
        }, 3);
    }

    public function setDefault(User $user, CustomerAddress $address): CustomerAddress
    {
        abort_unless($address->user_id === $user->id, 403);

        return DB::transaction(function () use ($user, $address) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = CustomerAddress::whereKey($address->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_default) {
                CustomerAddress::where('user_id', $user->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
                $locked->is_default = true;
                $locked->save();
            }

            return $locked->refresh();
        }, 3);
    }

    public function delete(User $user, CustomerAddress $address): void
    {
        abort_unless($address->user_id === $user->id, 403);

        DB::transaction(function () use ($user, $address) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = CustomerAddress::whereKey($address->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $wasDefault = $locked->is_default;
            $locked->delete();

            if ($wasDefault) {
                $next = CustomerAddress::where('user_id', $user->id)->orderByDesc('updated_at')->first();
                if ($next) {
                    $next->is_default = true;
                    $next->save();
                }
            }
        }, 3);
    }

    private function normalizePayload(array $data): array
    {
        $regionExists = DeliveryRegion::query()
            ->where('identifier', $data['delivery_region_id'] ?? '')
            ->where('is_active', true)
            ->exists();
        if (! $regionExists) {
            throw ValidationException::withMessages(['delivery_region_id' => __('f16.addresses.invalid_region')]);
        }

        $phone = PhoneNumber::normalizeWithCallingCode(
            $data['country_calling_code'] ?? null,
            $data['phone'] ?? null,
            $data['phone_region'] ?? null,
        ) ?? PhoneNumber::normalizeE164($data['phone'] ?? null);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('accounts.phone_format')]);
        }

        return [
            'label' => isset($data['label']) && trim((string) $data['label']) !== '' ? trim((string) $data['label']) : null,
            'recipient_name' => trim((string) $data['recipient_name']),
            'phone' => $phone,
            'delivery_region_id' => (string) $data['delivery_region_id'],
            'governorate' => trim((string) $data['governorate']),
            'street' => trim((string) $data['street']),
            'building_identifier' => trim((string) $data['building_identifier']),
            'additional_address' => isset($data['additional_address']) && trim((string) $data['additional_address']) !== '' ? trim((string) $data['additional_address']) : null,
            'delivery_instructions' => isset($data['delivery_instructions']) && trim((string) $data['delivery_instructions']) !== '' ? trim((string) $data['delivery_instructions']) : null,
            'is_default' => (bool) ($data['is_default'] ?? false),
        ];
    }
}
