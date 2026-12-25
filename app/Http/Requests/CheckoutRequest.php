<?php

namespace App\Http\Requests;

use App\Rules\InternationalPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('payment_method')) {
            $this->merge(['payment_method' => 'cash_on_delivery']);
        }
    }

    public function rules(): array
    {
        return [
            'cart' => ['required', 'json'],
            'full_name' => ['required', 'string', 'min:2', 'max:160'],
            'country_calling_code' => ['required', 'regex:/^\+[1-9][0-9]{0,3}$/'],
            'phone_region' => ['nullable', 'string', 'size:2'],
            'phone' => ['required', 'string', 'max:32', new InternationalPhone($this->input('country_calling_code'), $this->input('phone_region'))],
            'payment_method' => ['required', Rule::in(array_keys(array_filter(config('checkout.payment_methods', []))))],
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
            'policy_acknowledged' => ['required', 'accepted'],
            'terms_version' => ['required', 'string', 'max:60'],
            'returns_version' => ['required', 'string', 'max:60'],
            'privacy_version' => ['required', 'string', 'max:60'],
        ];
    }

    public function cartPayload(): array
    {
        $payload = json_decode((string) $this->input('cart'), true, 512, JSON_THROW_ON_ERROR);

        return [
            'lines' => is_array($payload['lines'] ?? null) ? $payload['lines'] : [],
            'codes' => is_array($payload['codes'] ?? null) ? $payload['codes'] : [],
            'gift_selections' => is_array($payload['gift_selections'] ?? null) ? $payload['gift_selections'] : [],
            'selected_offer_ids' => is_array($payload['selected_offer_ids'] ?? null) ? $payload['selected_offer_ids'] : [],
            'declined_offer_ids' => is_array($payload['declined_offer_ids'] ?? null) ? $payload['declined_offer_ids'] : [],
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
