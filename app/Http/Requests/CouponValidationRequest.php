<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CouponValidationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codes' => ['required', 'array', 'min:1', 'max:8'],
            'codes.*' => ['required', 'string', 'max:64'],
            'phone' => ['nullable', 'string', 'max:32'],
            'delivery_region' => ['nullable', 'string', 'max:32'],
            'delivery_fee_agorot' => ['nullable', 'integer', 'min:0'],
            'lines' => ['nullable', 'array', 'max:50'],
            'lines.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ];
    }
}
