<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CartQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'codes' => ['nullable', 'array', 'max:8'],
            'codes.*' => ['nullable', 'string', 'max:64'],
            'delivery_region_id' => ['required', 'string', 'exists:delivery_regions,identifier'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];
    }
}
