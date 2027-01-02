<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\CatalogInputNormalizer;
use App\Support\CatalogPriceInput;
use App\Support\RequestSchema;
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
        if (RequestSchema::hasColumn('products', 'audience')) {
            $rules['group_code'] = ['nullable', 'string', 'max:80', Rule::unique('products', 'group_code')->ignore($productId)];
            $rules['audience'] = ['nullable', Rule::in(['retail', 'wholesale', 'both'])];
        }
        if (RequestSchema::hasTable('classification_values')) {
            $rules['classification_value_ids'] = ['nullable', 'array'];
            $rules['classification_value_ids.*'] = ['integer', Rule::exists('classification_values', 'id')];
        }
        if (RequestSchema::hasTable('homepage_sections')) {
            $rules['home_section_ids'] = ['nullable', 'array'];
            $rules['home_section_ids.*'] = ['integer', 'distinct', Rule::exists('homepage_sections', 'id')->whereNull('system_key')->whereIn('source', ['manual', 'mixed'])];
        }
        if (RequestSchema::hasTable('product_related_products')) {
            $rules['related_product_ids'] = ['nullable', 'array'];
            $rules['related_product_ids.*'] = ['integer', Rule::exists('products', 'id')];
        }

        $hasCu03Variant = RequestSchema::hasColumn('product_variants', 'barcode');
        $pricePattern = $hasCu03Variant
            ? '/^(?:[Nn]|\d+(?:\.\d{1,2})?)$/'
            : '/^\d+(?:\.\d{1,2})?$/';

        if (! $isCreate) {
            $rules['version'] = ['required', 'integer', 'min:1'];
            $rules['variants'] = ['nullable', 'array', 'min:1'];
            $rules['variants.*.id'] = ['nullable', 'integer', Rule::exists('product_variants', 'id')->where('product_id', $product->id)];
            foreach ((array) $this->input('variants', []) as $index => $variant) {
                $variantId = isset($variant['id']) && $variant['id'] !== '' ? (int) $variant['id'] : null;
                $rules["variants.{$index}.sku"] = ['required', 'string', 'max:80', 'distinct', Rule::unique('product_variants', 'sku')->ignore($variantId)];
                if ($hasCu03Variant) {
                    $rules["variants.{$index}.barcode"] = ['nullable', 'string', 'max:100', 'distinct', Rule::unique('product_variants', 'barcode')->ignore($variantId)];
                }
            }
            $rules['variants.*.sku'] = ['required', 'string', 'max:80', 'distinct'];
            if ($hasCu03Variant) {
                $rules['variants.*.barcode'] = ['nullable', 'string', 'max:100', 'distinct'];
            }
            $rules['variants.*.added_quantity'] = ['nullable', 'integer', 'min:0', 'max:1000000'];
            $rules['variants.*.stock_idempotency_key'] = ['nullable', 'string', 'max:120'];
        } else {
            $rules['variants'] = ['required', 'array', 'min:1'];
            $rules['variants.*.sku'] = ['required', 'string', 'max:80', 'distinct', 'unique:product_variants,sku'];
            if ($hasCu03Variant) {
                $rules['variants.*.barcode'] = ['nullable', 'string', 'max:100', 'distinct', Rule::unique('product_variants', 'barcode')];
            }
            if ($replay !== null) {
                $rules['variants.*.sku'] = ['required', 'string', 'max:80', 'distinct'];
                $existingSkus = $replay->variants()->pluck('id', 'sku');
                foreach ((array) $this->input('variants', []) as $index => $variant) {
                    $sku = $variant['sku'] ?? null;
                    $existingId = is_string($sku) ? $existingSkus->get($sku) : null;
                    $rules["variants.{$index}.sku"] = ['required', Rule::unique('product_variants', 'sku')->ignore($existingId)];
                }
            }
        }

        $rules['variants.*.label_ar'] = ['required', 'string', 'max:120'];
        $rules['variants.*.label_en'] = ['required', 'string', 'max:120'];
        $rules['variants.*.label_he'] = ['required', 'string', 'max:120'];
        $rules['variants.*.retail_price'] = ['required', 'regex:'.$pricePattern];
        $rules['variants.*.wholesale_price'] = ['required', 'regex:'.$pricePattern];
        if ($hasCu03Variant) {
            $rules['variants.*.retail_discount'] = ['nullable', 'regex:/^(?:[Nn]|\d+(?:\.\d{1,2})?)$/'];
            $rules['variants.*.wholesale_discount'] = ['nullable', 'regex:/^(?:[Nn]|\d+(?:\.\d{1,2})?)$/'];
        }
        $rules['variants.*.stock_quantity'] = ['nullable', 'integer', 'min:0', 'max:1000000'];
        $rules['variants.*.is_active'] = ['nullable', 'boolean'];
        $rules['variants.*.sort_order'] = ['nullable', 'integer', 'min:-9999', 'max:999999'];

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $variants = $this->input('variants');
            if ($validator->errors()->isNotEmpty() || ! is_array($variants) || $variants === []) {
                return;
            }
            $audiences = [];
            foreach ($variants as $index => $variant) {
                try {
                    $retail = CatalogPriceInput::amount($variant['retail_price'] ?? null);
                    $wholesale = CatalogPriceInput::amount($variant['wholesale_price'] ?? null);
                    $audiences[] = CatalogPriceInput::audience($retail, $wholesale);
                    foreach (['retail' => $retail, 'wholesale' => $wholesale] as $kind => $price) {
                        $rate = CatalogPriceInput::discount($variant[$kind.'_discount'] ?? null);
                        if ($price === null && $rate !== 0) {
                            $validator->errors()->add("variants.{$index}.{$kind}_discount", __('pricing.audience_required'));
                        }
                    }
                } catch (\Throwable) {
                    $validator->errors()->add("variants.{$index}.retail_price", __('pricing.audience_required'));
                }
            }
            if (count(array_unique($audiences)) > 1 || ($this->filled('audience') && ($audiences[0] ?? null) !== $this->input('audience'))) {
                $validator->errors()->add('audience', __('pricing.audience_required'));
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('home_sections_present') && ! $this->has('home_section_ids')) {
            $this->merge(['home_section_ids' => []]);
        }
        $existingProduct = $this->route('product');
        $productId = $existingProduct?->id;
        $command = $this->input('creation_command');
        if ($productId === null && $this->user() && is_string($command) && Str::isUuid($command)) {
            $key = hash('sha256', $this->user()->id.'|'.$command);
            $this->replayedProduct = Product::where('create_command_key', $key)->first(['id']);
            $productId = $this->replayedProduct?->id;
        }
        $input = $this->all();
        if ($existingProduct instanceof Product) {
            // Blank update fields keep established names and URLs. Slugs change only
            // through an explicit slug edit, never as a side effect of renaming.
            foreach (['name_en', 'name_ar', 'name_he', 'slug_en', 'slug_ar', 'slug_he'] as $field) {
                if (trim((string) ($input[$field] ?? '')) === '') {
                    $input[$field] = $existingProduct->{$field};
                }
            }
        }
        $normalized = CatalogInputNormalizer::normalizeLocalizedRecord(
            $input,
            'products',
            'PRD',
            $productId
        );

        $effectiveCode = (string) ($normalized['internal_code'] ?? $this->input('internal_code', 'PRD'));
        if (is_array($this->input('variants'))) {
            $rawVariants = $this->input('variants');
            $existingVariantsById = $existingProduct instanceof Product
                ? $existingProduct->variants()->pluck('sku', 'id')
                : collect();
            foreach ($rawVariants as $idx => $vRow) {
                if (! is_array($vRow)) {
                    continue;
                }
                if (array_key_exists('barcode', $vRow)) {
                    $rawBarcode = trim((string) ($vRow['barcode'] ?? ''));
                    $rawVariants[$idx]['barcode'] = ($rawBarcode === '' || strcasecmp($rawBarcode, 'N') === 0) ? null : $rawBarcode;
                }
                if (! empty($vRow['id']) && trim((string) ($vRow['sku'] ?? '')) === '') {
                    $rawVariants[$idx]['sku'] = (string) ($existingVariantsById->get((int) $vRow['id']) ?? '');
                }
            }
            $normalized['variants'] = CatalogInputNormalizer::normalizeVariants(
                $rawVariants,
                $effectiveCode,
                $this->replayedProduct?->id
            );
        }

        $this->merge(array_merge($normalized, [
            'group_code' => trim((string) ($this->input('group_code') ?: $existingProduct?->group_code)) ?: null,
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
