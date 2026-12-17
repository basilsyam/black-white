<?php

namespace App\Http\Requests;

use App\Models\Banner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage_banners') ?? false;
    }

    public function rules(): array
    {
        $maxKb = (int) config('media.max_file_size_kb', 5120);
        $isCreate = $this->route('banner') === null;

        return [
            'desktop_image' => [$isCreate ? 'required' : 'nullable', 'file', "max:{$maxKb}", 'mimetypes:image/jpeg,image/png,image/webp'],
            'mobile_image' => ['nullable', 'file', "max:{$maxKb}", 'mimetypes:image/jpeg,image/png,image/webp'],
            'title_ar' => ['nullable', 'string', 'max:160'],
            'title_en' => ['nullable', 'string', 'max:160'],
            'title_he' => ['nullable', 'string', 'max:160'],
            'description_ar' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_he' => ['nullable', 'string', 'max:2000'],
            'button_text_ar' => ['nullable', 'string', 'max:80'],
            'button_text_en' => ['nullable', 'string', 'max:80'],
            'button_text_he' => ['nullable', 'string', 'max:80'],
            'destination_type' => ['required', Rule::in(Banner::DESTINATION_TYPES)],
            'destination_value' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($this->input('destination_type') !== 'url' || ! is_string($value) || trim($value) === '') {
                        return;
                    }
                    $trimmed = trim($value);
                    if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
                        return;
                    }
                    $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
                    if (! in_array($scheme, ['http', 'https'], true)) {
                        $fail(__('media.invalid_destination_url'));
                    }
                },
            ],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'is_active' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sort_order' => $this->input('sort_order', 0),
            'is_active' => $this->boolean('is_active'),
            'starts_at' => $this->input('starts_at') ?: null,
            'ends_at' => $this->input('ends_at') ?: null,
        ]);
    }
}
