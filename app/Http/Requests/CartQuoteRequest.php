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
            'codes' => ['nullable', 'array', 'max:1'],
            'codes.*' => ['nullable', 'string', 'max:64'],
            'gift_selections' => ['nullable', 'array', 'max:50'],
            'gift_selections.*.offer_id' => ['required', 'integer', 'min:1'],
            'gift_selections.*.variant_id' => ['required', 'integer', 'min:1'],
            'gift_selections.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'selected_offer_ids' => ['nullable', 'array', 'max:20'],
            'selected_offer_ids.*' => ['integer', 'min:1'],
            'declined_offer_ids' => ['nullable', 'array', 'max:20'],
            'declined_offer_ids.*' => ['integer', 'min:1'],
            'delivery_region_id' => ['required', 'string', 'exists:delivery_regions,identifier'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];
    }
}
