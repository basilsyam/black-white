<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class MerchantApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true
            && in_array($this->user()->account_type, ['customer', 'merchant'], true);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($email = $this->input('email'))) {
            $this->merge(['email' => strtolower(trim($email))]);
        }
    }

    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'min:2', 'max:140'],
            'responsible_name' => ['required', 'string', 'min:2', 'max:120'],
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
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'country' => ['required', 'string', 'min:2', 'max:80'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'business_address' => ['required', 'string', 'min:4', 'max:300'],
        ];
    }
}
