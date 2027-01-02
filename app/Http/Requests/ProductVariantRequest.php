<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\CatalogPriceInput;
use App\Support\RequestSchema;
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

        $rules = [
            'sku' => ['required', 'string', 'max:80', Rule::unique('product_variants', 'sku')->ignore($variantId)],
            'label_ar' => ['required', 'string', 'max:120'],
            'label_en' => ['required', 'string', 'max:120'],
            'label_he' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'stock_display_mode' => ['nullable', Rule::in(Product::STOCK_DISPLAY_MODES)],
            'stock_display_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000', 'required_if:stock_display_mode,custom'],
            'deactivate_invalid_fixed_offers' => ['boolean'],
        ];
        $ready = RequestSchema::hasColumn('product_variants', 'barcode');
        $pricePattern = $ready ? '/^(?:[Nn]|\d+(?:\.\d{1,2})?)$/' : '/^\d+(?:\.\d{1,2})?$/';
        $rules['retail_price'] = ['required', 'regex:'.$pricePattern];
        $rules['wholesale_price'] = ['required', 'regex:'.$pricePattern];
        if ($ready) {
            $rules['barcode'] = ['nullable', 'string', 'max:100', Rule::unique('product_variants', 'barcode')->ignore($variantId)];
            $rules['retail_discount'] = ['nullable', 'regex:/^(?:[Nn]|\d+(?:\.\d{1,2})?)$/'];
            $rules['wholesale_discount'] = ['nullable', 'regex:/^(?:[Nn]|\d+(?:\.\d{1,2})?)$/'];
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            try {
                $retail = CatalogPriceInput::amount($this->input('retail_price'));
                $wholesale = CatalogPriceInput::amount($this->input('wholesale_price'));
                CatalogPriceInput::audience($retail, $wholesale);
                foreach (['retail' => $retail, 'wholesale' => $wholesale] as $kind => $price) {
                    $rate = CatalogPriceInput::discount($this->input($kind.'_discount'));
                    if ($price === null && $rate !== 0) {
                        $validator->errors()->add($kind.'_discount', __('pricing.audience_required'));
                    }
                }
            } catch (\Throwable) {
                $validator->errors()->add('retail_price', __('pricing.audience_required'));
            }
        });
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
