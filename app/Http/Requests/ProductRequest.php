<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\CatalogInputNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    private ?Product $replayedProduct = null;

    public function authorize(): bool
    {
        return $this->user()?->can('catalog.manage_products') ?? false;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product?->id;
        $isCreate = $product === null;
        $replay = $this->replayedProduct;
        $productId = $replay?->id ?? $productId;

        $rules = [
            'add_offer' => ['nullable', 'boolean'],
            'add_to_picks' => ['nullable', 'boolean'],
            'initial_offer' => ['nullable', 'array'],
            'creation_command' => ['nullable', 'uuid'],
            'internal_code' => ['required', 'string', 'max:64', Rule::unique('products', 'internal_code')->ignore($productId)],
            'product_type' => ['required', Rule::in(Product::TYPES)],
            'perfume_gender' => ['nullable', Rule::in(Product::PERFUME_GENDERS)],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->whereNull('deleted_at')],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['required', 'string', 'max:200'],
            'name_he' => ['required', 'string', 'max:200'],
            'slug_ar' => ['required', 'string', 'max:220', Rule::unique('products', 'slug_ar')->ignore($productId)],
            'slug_en' => ['required', 'string', 'max:220', Rule::unique('products', 'slug_en')->ignore($productId)],
            'slug_he' => ['required', 'string', 'max:220', Rule::unique('products', 'slug_he')->ignore($productId)],
            'description_ar' => ['nullable', 'string', 'max:10000'],
            'description_en' => ['nullable', 'string', 'max:10000'],
            'description_he' => ['nullable', 'string', 'max:10000'],
            'seo_title_ar' => ['nullable', 'string', 'max:160'],
            'seo_title_en' => ['nullable', 'string', 'max:160'],
            'seo_title_he' => ['nullable', 'string', 'max:160'],
            'seo_description_ar' => ['nullable', 'string', 'max:500'],
            'seo_description_en' => ['nullable', 'string', 'max:500'],
            'seo_description_he' => ['nullable', 'string', 'max:500'],
            'specifications' => ['nullable', 'array'],
            'additional_info_ar' => ['nullable', 'string', 'max:5000'],
            'additional_info_en' => ['nullable', 'string', 'max:5000'],
            'additional_info_he' => ['nullable', 'string', 'max:5000'],
            'specifications.*' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:-9999', 'max:999999'],
            'is_coming_soon' => ['boolean'],
            'hide_when_sold_out' => ['boolean'],
            'allow_sold_out_page' => ['boolean'],
            'is_new_arrival' => ['boolean'],
            'new_arrival_until' => ['nullable', 'date'],
            'is_best_seller' => ['boolean'],
            'is_original' => ['boolean'],
            'is_featured_home' => ['boolean'],
            'publication_status' => ['nullable', Rule::in(Product::PUBLICATION_STATUSES)],
            'published_at' => ['nullable', 'date', 'required_if:publication_status,scheduled'],
            'stock_display_mode' => ['required', Rule::in(Product::STOCK_DISPLAY_MODES)],
            'stock_display_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000', 'required_if:stock_display_mode,custom'],
        ];

        if (! $isCreate) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        } else {
            $rules['variants'] = ['required', 'array', 'min:1'];
            $rules['variants.*.sku'] = ['required', 'string', 'max:80', 'distinct', 'unique:product_variants,sku'];
            if ($replay !== null) {
                $rules['variants.*.sku'] = ['required', 'string', 'max:80', 'distinct'];
                $existingSkus = $replay->variants()->pluck('id', 'sku');
                foreach ((array) $this->input('variants', []) as $index => $variant) {
                    $sku = $variant['sku'] ?? null;
                    $existingId = is_string($sku) ? $existingSkus->get($sku) : null;
                    $rules["variants.{$index}.sku"] = ['required', Rule::unique('product_variants', 'sku')->ignore($existingId)];
                }
            }
            $rules['variants.*.label_ar'] = ['required', 'string', 'max:120'];
            $rules['variants.*.label_en'] = ['required', 'string', 'max:120'];
            $rules['variants.*.label_he'] = ['required', 'string', 'max:120'];
            $rules['variants.*.retail_price'] = ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['variants.*.wholesale_price'] = ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['variants.*.stock_quantity'] = ['nullable', 'integer', 'min:0', 'max:1000000'];
            $rules['variants.*.is_active'] = ['nullable', 'boolean'];
            $rules['variants.*.sort_order'] = ['nullable', 'integer', 'min:-9999', 'max:999999'];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $productId = $this->route('product')?->id;
        $command = $this->input('creation_command');
        if ($productId === null && $this->user() && is_string($command) && Str::isUuid($command)) {
            $key = hash('sha256', $this->user()->id.'|'.$command);
            $this->replayedProduct = Product::where('create_command_key', $key)->first(['id']);
            $productId = $this->replayedProduct?->id;
        }
        $normalized = CatalogInputNormalizer::normalizeLocalizedRecord(
            $this->all(),
            'products',
            'PRD',
            $productId
        );

        $effectiveCode = (string) ($normalized['internal_code'] ?? $this->input('internal_code', 'PRD'));
        if (is_array($this->input('variants'))) {
            $normalized['variants'] = CatalogInputNormalizer::normalizeVariants(
                $this->input('variants'),
                $effectiveCode,
                $this->replayedProduct?->id
            );
        }

        $this->merge(array_merge($normalized, [
            'brand_id' => $this->input('brand_id') ?: null,
            'perfume_gender' => $this->input('product_type') === 'perfume' ? ($this->input('perfume_gender') ?: null) : null,
            'add_to_picks' => $this->boolean('add_to_picks'),
            'sort_order' => $this->filled('sort_order') ? $this->input('sort_order') : 0,
            'is_coming_soon' => $this->boolean('is_coming_soon'),
            'hide_when_sold_out' => $this->boolean('hide_when_sold_out'),
            'allow_sold_out_page' => $this->has('allow_sold_out_page') ? $this->boolean('allow_sold_out_page') : true,
            'is_new_arrival' => $this->boolean('is_new_arrival'),
            'new_arrival_until' => $this->input('new_arrival_until') ?: null,
            'is_best_seller' => $this->boolean('is_best_seller'),
            'is_featured_home' => $this->boolean('is_featured_home'),
            'stock_display_quantity' => $this->input('stock_display_quantity') !== '' ? $this->input('stock_display_quantity') : null,
        ]));
    }
}
