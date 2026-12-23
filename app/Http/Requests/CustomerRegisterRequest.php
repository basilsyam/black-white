<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class CustomerRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($email = $this->input('email'))) {
            $this->merge(['email' => strtolower(trim($email))]);
        }
        if (is_string($name = $this->input('name'))) {
            $this->merge(['name' => trim($name)]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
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

                    return;
                }
                if (User::where('phone_canonical', $normalized)->exists()) {
                    $fail(__('f15.errors.phone_taken'));
                }
            }],
            'email' => ['required', 'string', 'email:rfc', 'max:254', 'unique:users,email'],
            'password' => ['required', ...AccountRequest::passwordRules()],
            'terms_accepted' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => __('f15.errors.email_taken'),
            'terms_accepted.required' => __('f15.errors.terms_required'),
            'terms_accepted.accepted' => __('f15.errors.terms_required'),
        ];
    }
}
