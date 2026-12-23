<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CustomerPasswordChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'customer' && $this->user()?->active === true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', ...AccountRequest::passwordRules()],
        ];
    }
}
