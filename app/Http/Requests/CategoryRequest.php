<?php

namespace App\Http\Requests;

use App\Support\CatalogInputNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage_categories') ?? false;
    }

    public function rules(): array
    {
        $categoryId = $this->route('category')?->id;

        return [
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'internal_code' => ['required', 'string', 'max:64', Rule::unique('categories', 'internal_code')->ignore($categoryId)],
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'slug_ar' => ['required', 'string', 'max:180', Rule::unique('categories', 'slug_ar')->ignore($categoryId)],
            'slug_en' => ['required', 'string', 'max:180', Rule::unique('categories', 'slug_en')->ignore($categoryId)],
            'slug_he' => ['required', 'string', 'max:180', Rule::unique('categories', 'slug_he')->ignore($categoryId)],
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
        $categoryId = $this->route('category')?->id;
        $normalized = CatalogInputNormalizer::normalizeLocalizedRecord(
            $this->all(),
            'categories',
            'CAT',
            $categoryId
        );

        $this->merge(array_merge($normalized, [
            'parent_id' => $this->input('parent_id') ?: null,
            'sort_order' => $this->filled('sort_order') ? $this->input('sort_order') : 0,
            'is_visible' => $this->boolean('is_visible'),
        ]));
    }
}
