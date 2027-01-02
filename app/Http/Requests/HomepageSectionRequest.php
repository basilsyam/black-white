<?php

namespace App\Http\Requests;

use App\Models\HomepageSection;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HomepageSectionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->boolean('filters_present') && ! $this->has('filters')) {
            $this->merge(['filters' => []]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage_banners') ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'banner_tagline_ar' => ['nullable', 'string', 'max:255'],
            'banner_tagline_en' => ['nullable', 'string', 'max:255'],
            'banner_tagline_he' => ['nullable', 'string', 'max:255'],
            'source' => ['required', Rule::in(['manual', 'automatic', 'mixed', 'system'])],
            'product_type' => ['nullable', Rule::in(Product::TYPES)],
            'banner_mode' => ['required', Rule::in(['image', 'title', 'both'])],
            'show_title' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'product_limit' => ['required', 'integer', 'between:1,48'],
            'product_sort' => ['required', Rule::in(['manual', 'newest', 'price_asc', 'price_desc', 'bestselling'])],
            'sort_order' => ['required', 'integer', 'between:-9999,999999'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'filters' => ['nullable', 'array:category_ids,brand_ids,min_price,max_price'],
            'filters.category_ids' => ['nullable', 'array'],
            'filters.category_ids.*' => ['integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'filters.brand_ids' => ['nullable', 'array'],
            'filters.brand_ids.*' => ['integer', Rule::exists('brands', 'id')->whereNull('deleted_at')],
            'filters.min_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'filters.max_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'product_ids' => ['nullable', 'array', 'max:500'],
            'product_ids.*' => ['integer', 'distinct', Rule::exists('products', 'id')->whereNull('deleted_at')],
        ];
        foreach (HomepageSection::DEVICES as $device) {
            $rules["images.{$device}"] = ['nullable', 'file', 'max:'.config('media.max_file_size_kb', 5120), 'mimetypes:image/jpeg,image/png,image/webp'];
        }
        $rules['remove_images'] = ['nullable', 'array'];
        $rules['remove_images.*'] = ['boolean'];
        if ($this->input('filters.min_price') !== null) {
            $rules['filters.max_price'][] = 'gte:filters.min_price';
        }

        return $rules;
    }
}
