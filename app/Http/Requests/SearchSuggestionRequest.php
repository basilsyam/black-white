<?php

namespace App\Http\Requests;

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
            'target_id' => ['nullable', 'integer', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'target_id' => $this->input('target_id') ?: null,
            'sort_order' => $this->input('sort_order', 0),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }
}
