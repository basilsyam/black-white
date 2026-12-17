<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class DeliveryRegionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage_delivery_fees') ?? false;
    }

    public function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'delivery_fee' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
        ];
    }

    public function deliveryRegionPayload(): array
    {
        $data = $this->validated();
        $data['delivery_fee_agorot'] = Money::toAgorot($data['delivery_fee']);
        unset($data['delivery_fee']);
        $data['is_active'] = $this->boolean('is_active');

        return $data;
    }
}
