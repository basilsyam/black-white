<?php

namespace App\Http\Requests;

use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('promotions.manage_discounts') ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'collection_type' => ['required', Rule::in(Offer::COLLECTION_TYPES)],
            'scope_type' => ['required', Rule::in(Offer::SCOPE_TYPES)],
            'scope_product_types' => ['nullable', 'array', 'required_if:scope_type,product_types'],
            'scope_product_types.*' => [Rule::in(Product::TYPES)],
            'category_ids' => ['nullable', 'array', 'required_if:scope_type,categories'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'brand_ids' => ['nullable', 'array', 'required_if:scope_type,brands'],
            'brand_ids.*' => ['integer', 'exists:brands,id'],
            'product_ids' => ['nullable', 'array', 'required_if:scope_type,products'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'variant_ids' => ['nullable', 'array', 'required_if:scope_type,variants'],
            'variant_ids.*' => ['integer', 'exists:product_variants,id'],
            'status' => ['nullable', Rule::in(['active', 'stopped', 'draft'])],
            'placement' => ['nullable', Rule::in(['home_and_offers', 'offers_only'])],
            'command_key' => ['nullable', 'uuid'],
            'f07_contract' => ['nullable', 'boolean'],
            'review_replacements' => ['nullable', 'boolean'],
            'exclude_offer_id' => ['nullable', 'integer', 'exists:offers,id'],
            'quick_product_id' => ['nullable', 'integer', 'exists:products,id'],
        ];

        foreach (['retail', 'wholesale'] as $audience) {
            $rules["{$audience}_enabled"] = ['boolean'];
            $rules["{$audience}_method"] = ['nullable', "required_if:{$audience}_enabled,1", Rule::in(Offer::METHODS)];
            $rules["{$audience}_amount"] = [
                'bail',
                'nullable',
                "required_if:{$audience}_enabled,1",
                'regex:/^\d+(?:\.\d{1,2})?$/',
                function (string $attribute, mixed $value, \Closure $fail) use ($audience) {
                    if (! $this->boolean("{$audience}_enabled") || $value === null || $value === '') {
                        return;
                    }
                    $method = $this->input("{$audience}_method");
                    if ($method === 'percentage') {
                        if (! is_numeric($value) || (float) $value <= 0 || (float) $value > 100) {
                            $fail(__('pricing.invalid_percentage'));

                            return;
                        }
                        $bps = Money::toBasisPoints((string) $value);
                        if ($bps <= 0 || $bps > 10000) {
                            $fail(__('pricing.invalid_percentage'));
                        }
                    } elseif ($method === 'fixed_price') {
                        $agorot = Money::toAgorot((string) $value);
                        if ($agorot <= 0) {
                            $fail(__('pricing.invalid_fixed_price'));
                        }
                    }
                },
            ];
            $rules["{$audience}_with_direct_discount"] = ['boolean'];
            $rules["{$audience}_active"] = ['boolean'];
            $rules["{$audience}_starts_at"] = ['nullable', 'date'];
            $rules["{$audience}_ends_at"] = ['nullable', 'date', "after:{$audience}_starts_at"];
        }

        if ($this->route('offer') !== null) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->boolean('retail_enabled') && ! $this->boolean('wholesale_enabled')) {
                $validator->errors()->add('retail_enabled', __('pricing.audience_required'));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function offerPayload(): array
    {
        $data = $this->validated();
        if (! empty($data['quick_product_id'])) {
            if (($data['scope_type'] ?? '') === 'variants') {
                $ids = array_unique($data['variant_ids'] ?? []);
                if (ProductVariant::where('product_id', $data['quick_product_id'])->whereIn('id', $ids)->count() !== count($ids)) {
                    throw ValidationException::withMessages(['variant_ids' => __('validation.exists', ['attribute' => __('catalog.variants')])]);
                }
            } else {
                $data['scope_type'] = 'products';
                $data['product_ids'] = [(int) $data['quick_product_id']];
            }
        }

        if ($this->boolean('business_timezone')) {
            foreach (['retail', 'wholesale'] as $audience) {
                foreach (['starts_at', 'ends_at'] as $suffix) {
                    $key = "{$audience}_{$suffix}";
                    if (! empty($data[$key])) {
                        $data[$key] = BusinessTime::parseLocalToUtc((string) $data[$key])?->toDateTimeString();
                    }
                }
            }
        }

        foreach (['retail', 'wholesale'] as $audience) {
            if ($this->boolean("{$audience}_enabled")) {
                $raw = (string) ($data["{$audience}_amount"] ?? '0');
                $data["{$audience}_value"] = ($data["{$audience}_method"] ?? '') === 'percentage'
                    ? Money::toBasisPoints($raw)
                    : Money::toAgorot($raw);
            } else {
                $data["{$audience}_method"] = null;
                $data["{$audience}_value"] = null;
            }
            unset($data["{$audience}_amount"]);
        }

        return $data;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'retail_enabled' => $this->boolean('retail_enabled'),
            'retail_with_direct_discount' => $this->boolean('retail_with_direct_discount', false),
            'retail_active' => $this->has('retail_active') ? $this->boolean('retail_active') : true,
            'retail_starts_at' => $this->input('retail_starts_at') ?: null,
            'retail_ends_at' => $this->input('retail_ends_at') ?: null,
            'wholesale_enabled' => $this->boolean('wholesale_enabled'),
            'wholesale_with_direct_discount' => $this->boolean('wholesale_with_direct_discount', false),
            'wholesale_active' => $this->has('wholesale_active') ? $this->boolean('wholesale_active') : true,
            'wholesale_starts_at' => $this->input('wholesale_starts_at') ?: null,
            'wholesale_ends_at' => $this->input('wholesale_ends_at') ?: null,
        ]);
    }
}
