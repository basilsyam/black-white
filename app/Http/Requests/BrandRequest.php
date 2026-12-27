<?php

namespace App\Http\Requests;

use App\Support\CatalogInputNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BrandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage_brands') ?? false;
    }

    public function rules(): array
    {
        $brandId = $this->route('brand')?->id;

        return [
            'internal_code' => ['required', 'string', 'max:64', Rule::unique('brands', 'internal_code')->ignore($brandId)],
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'slug_ar' => ['required', 'string', 'max:180', Rule::unique('brands', 'slug_ar')->ignore($brandId)],
            'slug_en' => ['required', 'string', 'max:180', Rule::unique('brands', 'slug_en')->ignore($brandId)],
            'slug_he' => ['required', 'string', 'max:180', Rule::unique('brands', 'slug_he')->ignore($brandId)],
            'description_ar' => ['nullable', 'string', 'max:5000'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'description_he' => ['nullable', 'string', 'max:5000'],
            'seo_title_ar' => ['nullable', 'string', 'max:160'],
            'seo_title_en' => ['nullable', 'string', 'max:160'],
            'seo_title_he' => ['nullable', 'string', 'max:160'],
            'seo_description_ar' => ['nullable', 'string', 'max:500'],
            'seo_description_en' => ['nullable', 'string', 'max:500'],
            'seo_description_he' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'is_visible' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $brandId = $this->route('brand')?->id;
        $normalized = CatalogInputNormalizer::normalizeLocalizedRecord(
            $this->all(),
            'brands',
            'BR',
            $brandId
        );

        $this->merge(array_merge($normalized, [
            'sort_order' => $this->filled('sort_order') ? $this->input('sort_order') : 0,
            'is_visible' => $this->boolean('is_visible'),
        ]));
    }
}
