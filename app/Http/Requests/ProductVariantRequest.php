<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage_products') ?? false;
    }

    public function rules(): array
    {
        $variantId = $this->route('variant')?->id;

        return [
            'sku' => ['required', 'string', 'max:80', Rule::unique('product_variants', 'sku')->ignore($variantId)],
            'label_ar' => ['required', 'string', 'max:120'],
            'label_en' => ['required', 'string', 'max:120'],
            'label_he' => ['required', 'string', 'max:120'],
            'retail_price' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'wholesale_price' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'stock_display_mode' => ['nullable', Rule::in(Product::STOCK_DISPLAY_MODES)],
            'stock_display_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000', 'required_if:stock_display_mode,custom'],
            'deactivate_invalid_fixed_offers' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active', true),
            'sort_order' => $this->input('sort_order', 0),
            'stock_display_mode' => $this->input('stock_display_mode') ?: null,
            'stock_display_quantity' => $this->input('stock_display_quantity') !== '' ? $this->input('stock_display_quantity') : null,
            'deactivate_invalid_fixed_offers' => $this->boolean('deactivate_invalid_fixed_offers'),
        ]);
    }
}
