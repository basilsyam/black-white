<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return match ($this->route()->getName()) {
            'admin.employees.store' => $this->user()->can('employees.create'),
            'admin.employees.update' => $this->user()->can('manageEmployee', [$this->route('employee'), 'employees.edit']),
            default => true,
        };
    }

    protected function prepareForValidation(): void
    {
        if (is_string($username = $this->input('username'))) {
            $this->merge(['username' => strtolower(trim($username))]);
        }
        if ($this->routeIs('profile.update')) {
            return;
        }
        if (is_string($phone = $this->input('phone'))) {
            $normalized = $this->filled('phone_region')
                ? PhoneNumber::normalizeWithCallingCode($this->input('country_calling_code'), $phone, $this->input('phone_region'))
                : PhoneNumber::normalizeE164($phone);
            $this->merge(['phone' => $normalized ?? preg_replace('/[\s().-]+/u', '', $phone)]);
        }
    }

    public static function passwordRules(): array
    {
        return ['string', 'min:12', 'max:72', 'confirmed', function ($attribute, $value, $fail) {
            if (is_string($value) && strlen($value) > 72) {
                $fail(__('accounts.password_bytes'));
            }
        }];
    }

    public function rules(): array
    {
        if ($this->routeIs('login.store')) {
            return ['username' => ['required', 'string', 'max:254'], 'password' => ['required', 'string', 'max:255']];
        }

        if ($this->routeIs('profile.update')) {
            return [
                'name' => ['required', 'string', 'max:100'],
                'phone_region' => ['nullable', 'string', 'size:2'],
                'country_calling_code' => ['nullable', 'string', 'regex:/\A\+[1-9][0-9]{0,3}\z/'],
                'phone' => ['nullable', 'string', 'max:32', function ($attribute, $value, $fail) {
                    $raw = trim((string) $value);
                    if ($raw === '') {
                        return;
                    }
                    $region = strtoupper(trim((string) $this->input('phone_region', '')));
                    $regions = PhoneNumber::regions();
                    if ($region === '' || ! isset($regions[$region])) {
                        $fail(__('phone.country_required'));

                        return;
                    }
                    $callingCode = $regions[$region];
                    if (PhoneNumber::hasDuplicateCallingCode($callingCode, $raw)) {
                        $fail(__('phone.duplicate_calling_code', ['code' => $callingCode]));

                        return;
                    }
                    if (PhoneNumber::normalizeWithCallingCode($callingCode, $raw, $region) === null) {
                        $fail(__('phone.invalid_mobile'));
                    }
                }],
            ];
        }

        $target = $this->route('employee');
        $unique = Rule::unique('users', 'username');
        if ($target) {
            $unique->ignore($target);
        }

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'regex:/\A[a-z0-9][a-z0-9._-]{2,39}\z/', $unique],
            'password' => [$target ? 'nullable' : 'required', ...self::passwordRules()],
        ];

        if ($this->routeIs('merchant.register.store')) {
            $rules['phone'] = ['required', 'string', 'regex:/\A\+[1-9][0-9]{6,14}\z/', function ($attribute, $value, $fail) {
                if (PhoneNumber::normalizeE164($value) === null) {
                    $fail(__('accounts.phone_format'));
                }
            }];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['username.regex' => __('accounts.username_format'), 'phone.regex' => __('accounts.phone_format')];
    }
}
