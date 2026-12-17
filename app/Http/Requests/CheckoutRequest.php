<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cart' => ['required', 'json'],
            'full_name' => ['required', 'string', 'min:2', 'max:160'],
            'country_calling_code' => ['required', 'regex:/^\+?[0-9]{1,4}$/'],
            'phone' => ['required', 'string', 'regex:/^[0-9][0-9 ()-]{5,31}$/'],
            'delivery_region_id' => ['required', 'string', 'exists:delivery_regions,identifier'],
            'governorate' => ['required', 'string', 'min:2', 'max:160'],
            'street' => ['required', 'string', 'min:2', 'max:240'],
            'building_identifier' => ['required', 'string', 'min:1', 'max:160'],
            'additional_address' => ['nullable', 'string', 'max:1000'],
            'delivery_instructions' => ['nullable', 'string', 'max:1000'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
            'quote_fingerprint' => ['required', 'string', 'size:64'],
            'idempotency_key' => ['required', 'string', 'max:100'],
            'reconfirm' => ['nullable', 'boolean'],
        ];
    }

    public function cartPayload(): array
    {
        $payload = json_decode((string) $this->input('cart'), true, 512, JSON_THROW_ON_ERROR);

        return [
            'lines' => $payload['lines'] ?? [],
            'codes' => $payload['codes'] ?? [],
            'delivery_region_id' => $this->input('delivery_region_id'),
        ];
    }

    public function checkoutPayload(): array
    {
        $data = $this->validated();
        unset($data['cart']);

        return array_merge($data, $this->cartPayload());
    }
}
