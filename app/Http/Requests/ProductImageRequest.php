<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage_media') ?? false;
    }

    public function rules(): array
    {
        $maxKb = (int) config('media.max_file_size_kb', 5120);
        $product = $this->route('product') ?? $this->route('image')?->product;

        return [
            'images' => ['required_without:image', 'array', 'min:1', 'max:3'],
            'images.*' => ['file', "max:{$maxKb}", 'mimetypes:image/jpeg,image/png,image/webp'],
            'image' => ['required_without:images', 'file', "max:{$maxKb}", 'mimetypes:image/jpeg,image/png,image/webp'],
            'upload_command' => ['nullable', 'uuid'],
            'variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where(fn ($q) => $product ? $q->where('product_id', $product->id) : $q),
            ],
            'alt_ar' => ['nullable', 'string', 'max:200'],
            'alt_en' => ['nullable', 'string', 'max:200'],
            'alt_he' => ['nullable', 'string', 'max:200'],
        ];
    }
}
