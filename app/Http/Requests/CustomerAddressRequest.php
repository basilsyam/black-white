<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class CustomerAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'customer' && $this->user()?->active === true;
    }

    public function rules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:80'],
            'recipient_name' => ['required', 'string', 'min:2', 'max:120'],
            'country_calling_code' => ['required', 'string', 'regex:/^\+[1-9][0-9]{0,3}$/'],
            'phone_region' => ['nullable', 'string', 'size:2'],
            'phone' => ['required', 'string', 'max:32', function ($attribute, $value, $fail) {
                $normalized = PhoneNumber::normalizeWithCallingCode(
                    $this->input('country_calling_code'),
                    is_string($value) ? $value : null,
                    $this->input('phone_region'),
                );
                if ($normalized === null) {
                    $fail(__('accounts.phone_format'));
                }
            }],
            'delivery_region_id' => ['required', 'string', 'max:60'],
            'governorate' => ['required', 'string', 'min:2', 'max:120'],
            'street' => ['required', 'string', 'min:2', 'max:255'],
            'building_identifier' => ['required', 'string', 'min:1', 'max:120'],
            'additional_address' => ['nullable', 'string', 'max:255'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
