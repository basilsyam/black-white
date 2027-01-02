<?php

namespace App\Http\Requests;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SearchSuggestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage_search_suggestions') ?? false;
    }

    public function rules(): array
    {
        return [
            'term_ar' => ['required', 'string', 'max:160'],
            'term_en' => ['required', 'string', 'max:160'],
            'term_he' => ['required', 'string', 'max:160'],
            'target_type' => ['required', Rule::in(SearchSuggestion::TARGET_TYPES)],
            'target_id' => [
                Rule::requiredIf($this->input('target_type') !== 'keyword'),
                'nullable', 'integer', 'min:1',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $this->input('target_type') === 'keyword' || ctype_digit((string) $value) === false) {
                        return;
                    }
                    $exists = match ($this->input('target_type')) {
                        'product' => Product::published()->whereKey($value)->exists(),
                        'brand' => Brand::visible()->whereKey($value)->exists(),
                        'category' => Category::visible()->whereKey($value)->exists(),
                        default => false,
                    };
                    if ($exists === false) {
                        $fail(__('catalog.suggestions.target_unavailable'));
                    }
                },
            ],
            'sort_order' => ['sometimes', 'required', 'integer', 'min:-9999', 'max:999999'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'target_id' => $this->input('target_type') === 'keyword' ? null : ($this->input('target_id') ?: null),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }
}
