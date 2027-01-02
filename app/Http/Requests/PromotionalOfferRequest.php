<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromotionalOffer;
use App\Models\StoreSetting;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromotionalOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('promotions.manage_discounts') ?? false;
    }

    public function rules(): array
    {
        $offerType = (string) $this->input('offer_type', '');
        $qualifyingScope = (string) $this->input('qualifying_scope', '');
        $giftSource = (string) $this->input('gift_source', 'same_as_qualifying');
        $giftScope = (string) $this->input('gift_scope', '');
        $targetingMode = (string) $this->input('targeting_mode', 'audience');

        $rules = [
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_he' => ['required', 'string', 'max:160'],
            'description_ar' => ['required', 'string', 'max:2000'],
            'description_en' => ['required', 'string', 'max:2000'],
            'description_he' => ['required', 'string', 'max:2000'],
            'audience' => ['required', Rule::in(PromotionalOffer::AUDIENCES)],
            'targeting_mode' => ['nullable', Rule::in(PromotionalOffer::TARGETING_MODES)],
            'placement' => ['nullable', Rule::in(['offers_only', 'home_and_offers'])],
            'targeted_merchant_ids' => [$targetingMode === 'specific_merchants' ? 'required' : 'nullable', 'array', 'max:200'],
            'targeted_merchant_ids.*' => [
                'integer',
                Rule::exists('users', 'id')
                    ->where('account_type', 'merchant')
                    ->where('merchant_status', 'approved')
                    ->where('active', true),
            ],
            'offer_type' => ['required', Rule::in(PromotionalOffer::TYPES)],
            'status' => ['nullable', Rule::in(PromotionalOffer::STATUSES)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'max_total_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'allow_with_coupons' => ['boolean'],
            'allow_with_other_offers' => ['boolean'],
            'stacking_policy' => ['nullable', Rule::in(['stack_different_items', 'exclusive_order', 'no_spend_threshold'])],
            'allow_limit_exception' => ['boolean'],
            'exception_max_quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'can_repeat' => ['boolean'],
        ];

        if ($this->route('promotionalOffer') !== null) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }

        if (in_array($offerType, ['quantity_fixed_price', 'buy_x_get_y_gift'], true)) {
            $rules['qualifying_scope'] = ['required', Rule::in(PromotionalOffer::QUALIFYING_SCOPES)];
            $rules['qualifying_category_ids'] = [$qualifyingScope === 'categories' ? 'required' : 'nullable', 'array'];
            $rules['qualifying_category_ids.*'] = ['integer', Rule::exists('categories', 'id')->whereNull('deleted_at')];
            $rules['qualifying_brand_ids'] = [$qualifyingScope === 'brands' ? 'required' : 'nullable', 'array'];
            $rules['qualifying_brand_ids.*'] = ['integer', Rule::exists('brands', 'id')->whereNull('deleted_at')];
            $rules['qualifying_product_ids'] = [$qualifyingScope === 'products' ? 'required' : 'nullable', 'array'];
            $rules['qualifying_product_ids.*'] = ['integer', Rule::exists('products', 'id')->whereNull('deleted_at')];
            $rules['qualifying_variant_ids'] = [$qualifyingScope === 'variants' ? 'required' : 'nullable', 'array'];
            $rules['qualifying_variant_ids.*'] = ['integer', Rule::exists('product_variants', 'id')->whereNull('deleted_at')];
        }

        if ($offerType === 'quantity_fixed_price') {
            $rules['required_quantity'] = ['required', 'integer', 'min:2', 'max:10000'];
            $rules['fixed_total_price'] = ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'];
        }

        if ($offerType === 'buy_x_get_y_gift') {
            $rules['buy_quantity'] = ['required', 'integer', 'min:1', 'max:10000'];
            $rules['gift_quantity'] = ['required', 'integer', 'min:1', 'max:10000'];
            $rules['gift_source'] = ['required', Rule::in(PromotionalOffer::GIFT_SOURCES)];
            $rules['gift_scope'] = [$giftSource === 'specific_targets' ? 'required' : 'nullable', Rule::in(PromotionalOffer::GIFT_SCOPES)];
            $rules['gift_category_ids'] = [$giftSource === 'specific_targets' && $giftScope === 'categories' ? 'required' : 'nullable', 'array'];
            $rules['gift_category_ids.*'] = ['integer', Rule::exists('categories', 'id')->whereNull('deleted_at')];
            $rules['gift_brand_ids'] = [$giftSource === 'specific_targets' && $giftScope === 'brands' ? 'required' : 'nullable', 'array'];
            $rules['gift_brand_ids.*'] = ['integer', Rule::exists('brands', 'id')->whereNull('deleted_at')];
            $rules['gift_product_ids'] = [$giftSource === 'specific_targets' && $giftScope === 'products' ? 'required' : 'nullable', 'array'];
            $rules['gift_product_ids.*'] = ['integer', Rule::exists('products', 'id')->whereNull('deleted_at')];
            $rules['gift_variant_ids'] = [$giftSource === 'specific_targets' && $giftScope === 'variants' ? 'required' : 'nullable', 'array'];
            $rules['gift_variant_ids.*'] = ['integer', Rule::exists('product_variants', 'id')->whereNull('deleted_at')];

            $rules['qualifying_grouping'] = ['nullable', Rule::in(PromotionalOffer::QUALIFYING_GROUPINGS)];
            $rules['gift_selection_mode'] = ['required', Rule::in(PromotionalOffer::GIFT_SELECTION_MODES)];
            $rules['gift_price_comparison_basis'] = ['required', Rule::in(PromotionalOffer::GIFT_PRICE_COMPARISON_BASES)];
            $rules['gift_selection_priority'] = ['required', Rule::in(PromotionalOffer::GIFT_SELECTION_PRIORITIES)];
            $rules['gift_min_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['gift_max_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['gift_must_not_exceed_bought_price'] = ['boolean'];
        }

        if ($offerType === 'spend_threshold_gift') {
            $rules['spend_threshold'] = ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['gift_quantity'] = ['nullable', 'integer', 'min:1', 'max:100'];
            $rules['gift_scope'] = ['required', Rule::in(PromotionalOffer::GIFT_SCOPES)];
            $rules['gift_category_ids'] = [$giftScope === 'categories' ? 'required' : 'nullable', 'array'];
            $rules['gift_category_ids.*'] = ['integer', Rule::exists('categories', 'id')->whereNull('deleted_at')];
            $rules['gift_brand_ids'] = [$giftScope === 'brands' ? 'required' : 'nullable', 'array'];
            $rules['gift_brand_ids.*'] = ['integer', Rule::exists('brands', 'id')->whereNull('deleted_at')];
            $rules['gift_product_ids'] = [$giftScope === 'products' ? 'required' : 'nullable', 'array'];
            $rules['gift_product_ids.*'] = ['integer', Rule::exists('products', 'id')->whereNull('deleted_at')];
            $rules['gift_variant_ids'] = [$giftScope === 'variants' ? 'required' : 'nullable', 'array'];
            $rules['gift_variant_ids.*'] = ['integer', Rule::exists('product_variants', 'id')->whereNull('deleted_at')];
            $rules['gift_selection_mode'] = ['required', Rule::in(PromotionalOffer::GIFT_SELECTION_MODES)];
            $rules['gift_price_comparison_basis'] = ['required', Rule::in(PromotionalOffer::GIFT_PRICE_COMPARISON_BASES)];
            $rules['gift_selection_priority'] = ['required', Rule::in(PromotionalOffer::GIFT_SELECTION_PRIORITIES)];
            $rules['gift_min_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['gift_max_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['retail_gift_min_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['retail_gift_max_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['wholesale_gift_min_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['wholesale_gift_max_price'] = ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'];
        }

        if ($offerType === 'fixed_price_bundle') {
            $rules['bundle_price'] = ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'];
            $rules['bundle_items'] = ['required', 'array', 'min:1', 'max:50'];
            $rules['bundle_items.*.item_type'] = ['required', Rule::in(['product', 'variant'])];
            $rules['bundle_items.*.target_id'] = ['required', 'integer', 'min:1'];
            $rules['bundle_items.*.quantity'] = ['required', 'integer', 'min:1', 'max:1000'];
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $timezone = $this->boolean('utc_timestamps') ? 'UTC' : config('app.business_timezone', 'Asia/Hebron');
            $startsAt = $this->filled('starts_at') ? Carbon::parse((string) $this->input('starts_at'), $timezone)->utc() : null;
            $endsAt = $this->filled('ends_at') ? Carbon::parse((string) $this->input('ends_at'), $timezone)->utc() : null;

            if ($startsAt !== null && $endsAt !== null && $endsAt->lte($startsAt)) {
                $validator->errors()->add('ends_at', __('promotional_offers.errors.ends_after_starts'));
            }

            $maxTotal = $this->filled('max_total_uses') ? (int) $this->input('max_total_uses') : null;
            $maxPerCustomer = $this->filled('max_uses_per_customer') ? (int) $this->input('max_uses_per_customer') : null;
            if ($maxTotal !== null && $maxPerCustomer !== null && $maxPerCustomer > $maxTotal) {
                $validator->errors()->add('max_uses_per_customer', __('promotional_offers.errors.per_customer_exceeds_total'));
            }

            $offerType = (string) $this->input('offer_type');
            $audience = (string) $this->input('audience');
            $targetingMode = (string) $this->input('targeting_mode', 'audience');
            $explicitVariantIds = [];

            if ($audience === 'both' && $offerType !== 'spend_threshold_gift') {
                $validator->errors()->add('audience', __('promotional_offers.errors.both_audience_spend_only'));
            }

            if ($targetingMode === 'specific_merchants' && $audience !== 'wholesale') {
                $validator->errors()->add('targeting_mode', __('promotional_offers.errors.specific_merchants_wholesale_only'));
            }

            if ($this->boolean('allow_limit_exception')) {
                if ($audience !== 'retail' || $targetingMode !== 'audience') {
                    $validator->errors()->add('allow_limit_exception', __('promotional_offers.errors.limit_exception_retail_only'));
                } elseif (! $this->filled('exception_max_quantity')) {
                    $validator->errors()->add('exception_max_quantity', __('promotional_offers.errors.exception_max_required'));
                }
            }

            $baseRetailLimit = StoreSetting::current()->effectiveRetailPerfumeLimit();
            if ($audience === 'retail' && in_array($offerType, ['quantity_fixed_price', 'buy_x_get_y_gift'], true)) {
                $neededUnits = $offerType === 'quantity_fixed_price'
                    ? (int) $this->input('required_quantity', 0)
                    : (int) $this->input('buy_quantity', 0);

                if ($neededUnits > $baseRetailLimit) {
                    if (! $this->boolean('allow_limit_exception') || (int) $this->input('exception_max_quantity', 0) < $neededUnits) {
                        $validator->errors()->add('exception_max_quantity', __('promotional_offers.errors.retail_limit_exception_required', ['limit' => $baseRetailLimit, 'needed' => $neededUnits]));
                    }
                }
            }

            if ($offerType === 'spend_threshold_gift') {
                $spendAgorot = Money::toAgorot((string) $this->input('spend_threshold'));
                if ($spendAgorot <= 0) {
                    $validator->errors()->add('spend_threshold', __('promotional_offers.errors.price_must_be_positive'));
                }
                if ($this->input('gift_scope') === 'variants') {
                    $explicitVariantIds = array_merge($explicitVariantIds, array_map('intval', (array) $this->input('gift_variant_ids', [])));
                }
                foreach (['' => '', 'retail_' => 'retail_', 'wholesale_' => 'wholesale_'] as $prefix => $_) {
                    $minAg = $this->filled("{$prefix}gift_min_price") ? Money::toAgorot((string) $this->input("{$prefix}gift_min_price")) : null;
                    $maxAg = $this->filled("{$prefix}gift_max_price") ? Money::toAgorot((string) $this->input("{$prefix}gift_max_price")) : null;
                    if ($maxAg !== null && $maxAg <= 0) {
                        $validator->errors()->add("{$prefix}gift_max_price", __('promotional_offers.errors.price_must_be_positive'));
                    }
                    if ($minAg !== null && $maxAg !== null && $maxAg < $minAg) {
                        $validator->errors()->add("{$prefix}gift_max_price", __('promotional_offers.errors.gift_max_below_min'));
                    }
                }
            }

            if ($offerType === 'quantity_fixed_price') {
                $priceAgorot = Money::toAgorot((string) $this->input('fixed_total_price'));
                if ($priceAgorot <= 0) {
                    $validator->errors()->add('fixed_total_price', __('promotional_offers.errors.price_must_be_positive'));
                }
                if ($this->input('qualifying_scope') === 'variants') {
                    $explicitVariantIds = array_merge($explicitVariantIds, array_map('intval', (array) $this->input('qualifying_variant_ids', [])));
                }
            }

            if ($offerType === 'buy_x_get_y_gift') {
                $minAgorot = $this->filled('gift_min_price') ? Money::toAgorot((string) $this->input('gift_min_price')) : null;
                $maxAgorot = $this->filled('gift_max_price') ? Money::toAgorot((string) $this->input('gift_max_price')) : null;

                if ($maxAgorot !== null && $maxAgorot <= 0) {
                    $validator->errors()->add('gift_max_price', __('promotional_offers.errors.price_must_be_positive'));
                }

                if ($minAgorot !== null && $maxAgorot !== null && $maxAgorot < $minAgorot) {
                    $validator->errors()->add('gift_max_price', __('promotional_offers.errors.gift_max_below_min'));
                }

                if ($this->input('qualifying_scope') === 'variants') {
                    $explicitVariantIds = array_merge($explicitVariantIds, array_map('intval', (array) $this->input('qualifying_variant_ids', [])));
                }
                if ($this->input('gift_source') === 'specific_targets' && $this->input('gift_scope') === 'variants') {
                    $explicitVariantIds = array_merge($explicitVariantIds, array_map('intval', (array) $this->input('gift_variant_ids', [])));
                }
            }

            if ($offerType === 'fixed_price_bundle') {
                $bundlePriceAgorot = Money::toAgorot((string) $this->input('bundle_price'));
                if ($bundlePriceAgorot <= 0) {
                    $validator->errors()->add('bundle_price', __('promotional_offers.errors.price_must_be_positive'));
                }

                $items = (array) $this->input('bundle_items', []);
                $totalUnits = 0;
                $seen = [];
                $productIds = [];
                $variantIds = [];

                foreach ($items as $index => $row) {
                    $itemType = (string) ($row['item_type'] ?? '');
                    $targetId = (int) ($row['target_id'] ?? 0);
                    $qty = (int) ($row['quantity'] ?? 0);
                    $totalUnits += $qty;

                    $key = "{$itemType}:{$targetId}";
                    if (isset($seen[$key])) {
                        $validator->errors()->add("bundle_items.{$index}.target_id", __('promotional_offers.errors.duplicate_bundle_item'));
                    }
                    $seen[$key] = true;

                    if ($itemType === 'product') {
                        $productIds[] = $targetId;
                    } elseif ($itemType === 'variant') {
                        $variantIds[] = $targetId;
                    }
                }

                if ($totalUnits < 2) {
                    $validator->errors()->add('bundle_items', __('promotional_offers.errors.bundle_min_units'));
                }

                if ($productIds !== []) {
                    $existingProducts = Product::query()->whereIn('id', array_unique($productIds))->pluck('id')->all();
                    foreach ($items as $index => $row) {
                        if (($row['item_type'] ?? '') === 'product' && ! in_array((int) $row['target_id'], $existingProducts, true)) {
                            $validator->errors()->add("bundle_items.{$index}.target_id", __('promotional_offers.errors.invalid_bundle_target'));
                        }
                    }
                }

                if ($variantIds !== []) {
                    $existingVariants = ProductVariant::query()
                        ->whereIn('id', array_unique($variantIds))
                        ->whereHas('product', fn ($q) => $q->whereNull('deleted_at'))
                        ->pluck('id')
                        ->all();
                    foreach ($items as $index => $row) {
                        if (($row['item_type'] ?? '') === 'variant' && ! in_array((int) $row['target_id'], $existingVariants, true)) {
                            $validator->errors()->add("bundle_items.{$index}.target_id", __('promotional_offers.errors.invalid_bundle_target'));
                        }
                    }
                    $explicitVariantIds = array_merge($explicitVariantIds, $variantIds);
                }
            }

            if ($explicitVariantIds !== []) {
                $variants = ProductVariant::query()
                    ->with('product')
                    ->whereIn('id', array_unique($explicitVariantIds))
                    ->get();

                foreach ($variants as $variant) {
                    if ($variant->product === null || $variant->product->trashed()) {
                        $validator->errors()->add('qualifying_variant_ids', __('promotional_offers.errors.variant_product_deleted', ['sku' => $variant->sku]));
                    } elseif (in_array($audience, ['wholesale', 'both'], true) && ! $variant->hasWholesalePrice()) {
                        $validator->errors()->add('audience', __('promotional_offers.errors.wholesale_variant_missing_price', ['sku' => $variant->sku]));
                    }
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function offerPayload(): array
    {
        $data = $this->validated();
        $timezone = $this->boolean('utc_timestamps') ? 'UTC' : config('app.business_timezone', 'Asia/Hebron');
        $offerType = $data['offer_type'];

        $startsAt = ! empty($data['starts_at'])
            ? Carbon::parse((string) $data['starts_at'], $timezone)->utc()
            : null;
        $endsAt = ! empty($data['ends_at'])
            ? Carbon::parse((string) $data['ends_at'], $timezone)->utc()
            : null;

        $ruleConfig = [];
        $qualifyingScope = null;
        $qualifyingTargets = [];
        $giftTargets = [];
        $bundleItems = [];

        $stackingPolicy = (string) ($data['stacking_policy'] ?? (($data['allow_with_other_offers'] ?? true) ? 'stack_different_items' : 'exclusive_order'));

        if ($offerType === 'quantity_fixed_price') {
            $qualifyingScope = $data['qualifying_scope'];
            $ruleConfig = [
                'required_quantity' => (int) $data['required_quantity'],
                'fixed_total_price_agorot' => Money::toAgorot((string) $data['fixed_total_price']),
                'can_repeat' => (bool) ($data['can_repeat'] ?? true),
                'stacking_policy' => $stackingPolicy,
            ];
            $qualifyingTargets = $this->extractTargetRows('qualifying', $qualifyingScope, $data);
        } elseif ($offerType === 'buy_x_get_y_gift') {
            $qualifyingScope = $data['qualifying_scope'];
            $giftSource = $data['gift_source'];
            $giftScope = $giftSource === 'specific_targets' ? ($data['gift_scope'] ?? null) : null;
            $defaultGrouping = $data['audience'] === 'wholesale' ? 'per_variant' : 'any_matching';

            $ruleConfig = [
                'buy_quantity' => (int) $data['buy_quantity'],
                'gift_quantity' => (int) $data['gift_quantity'],
                'qualifying_grouping' => $data['qualifying_grouping'] ?? $defaultGrouping,
                'can_repeat' => (bool) ($data['can_repeat'] ?? true),
                'stacking_policy' => $stackingPolicy,
                'gift_source' => $giftSource,
                'gift_scope' => $giftScope,
                'gift_selection_mode' => $data['gift_selection_mode'],
                'gift_price_comparison_basis' => $data['gift_price_comparison_basis'],
                'gift_selection_priority' => $data['gift_selection_priority'],
                'gift_min_price_agorot' => isset($data['gift_min_price']) && $data['gift_min_price'] !== '' ? Money::toAgorot((string) $data['gift_min_price']) : null,
                'gift_max_price_agorot' => isset($data['gift_max_price']) && $data['gift_max_price'] !== '' ? Money::toAgorot((string) $data['gift_max_price']) : null,
                'gift_must_not_exceed_bought_price' => (bool) ($data['gift_must_not_exceed_bought_price'] ?? false),
            ];

            $qualifyingTargets = $this->extractTargetRows('qualifying', $qualifyingScope, $data);
            if ($giftSource === 'specific_targets' && $giftScope !== null) {
                $giftTargets = $this->extractTargetRows('gift', $giftScope, $data);
            }
        } elseif ($offerType === 'spend_threshold_gift') {
            $giftScope = $data['gift_scope'];
            $ruleConfig = [
                'spend_threshold_agorot' => Money::toAgorot((string) $data['spend_threshold']),
                'gift_quantity' => (int) ($data['gift_quantity'] ?? 1),
                'can_repeat' => false,
                'stacking_policy' => $stackingPolicy,
                'gift_source' => 'specific_targets',
                'gift_scope' => $giftScope,
                'gift_selection_mode' => $data['gift_selection_mode'],
                'gift_price_comparison_basis' => $data['gift_price_comparison_basis'],
                'gift_selection_priority' => $data['gift_selection_priority'],
                'gift_min_price_agorot' => isset($data['gift_min_price']) && $data['gift_min_price'] !== '' ? Money::toAgorot((string) $data['gift_min_price']) : null,
                'gift_max_price_agorot' => isset($data['gift_max_price']) && $data['gift_max_price'] !== '' ? Money::toAgorot((string) $data['gift_max_price']) : null,
                'retail_gift_min_price_agorot' => isset($data['retail_gift_min_price']) && $data['retail_gift_min_price'] !== '' ? Money::toAgorot((string) $data['retail_gift_min_price']) : null,
                'retail_gift_max_price_agorot' => isset($data['retail_gift_max_price']) && $data['retail_gift_max_price'] !== '' ? Money::toAgorot((string) $data['retail_gift_max_price']) : null,
                'wholesale_gift_min_price_agorot' => isset($data['wholesale_gift_min_price']) && $data['wholesale_gift_min_price'] !== '' ? Money::toAgorot((string) $data['wholesale_gift_min_price']) : null,
                'wholesale_gift_max_price_agorot' => isset($data['wholesale_gift_max_price']) && $data['wholesale_gift_max_price'] !== '' ? Money::toAgorot((string) $data['wholesale_gift_max_price']) : null,
            ];

            $giftTargets = $this->extractTargetRows('gift', $giftScope, $data);
        } elseif ($offerType === 'fixed_price_bundle') {
            $ruleConfig = [
                'bundle_price_agorot' => Money::toAgorot((string) $data['bundle_price']),
                'can_repeat' => (bool) ($data['can_repeat'] ?? true),
                'stacking_policy' => $stackingPolicy,
            ];

            foreach (array_values($data['bundle_items'] ?? []) as $sortOrder => $row) {
                $itemType = $row['item_type'];
                $targetId = (int) $row['target_id'];
                $bundleItems[] = [
                    'item_type' => $itemType,
                    'product_id' => $itemType === 'product' ? $targetId : null,
                    'variant_id' => $itemType === 'variant' ? $targetId : null,
                    'quantity' => (int) $row['quantity'],
                    'sort_order' => $sortOrder,
                ];
            }
        }

        return [
            'name_ar' => trim((string) $data['name_ar']),
            'name_en' => trim((string) $data['name_en']),
            'name_he' => trim((string) $data['name_he']),
            'description_ar' => trim((string) $data['description_ar']),
            'description_en' => trim((string) $data['description_en']),
            'description_he' => trim((string) $data['description_he']),
            'audience' => $data['audience'],
            'targeting_mode' => $data['targeting_mode'] ?? 'audience',
            'placement' => $data['placement'] ?? null,
            'targeted_merchant_ids' => array_values(array_unique(array_map('intval', $data['targeted_merchant_ids'] ?? []))),
            'offer_type' => $offerType,
            'qualifying_scope' => $qualifyingScope,
            'status' => $data['status'] ?? 'draft',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'rule_config' => $ruleConfig,
            'max_total_uses' => isset($data['max_total_uses']) ? (int) $data['max_total_uses'] : null,
            'max_uses_per_customer' => isset($data['max_uses_per_customer']) ? (int) $data['max_uses_per_customer'] : null,
            'allow_with_coupons' => (bool) ($data['allow_with_coupons'] ?? false),
            'allow_with_other_offers' => $stackingPolicy !== 'exclusive_order',
            'allow_limit_exception' => (bool) ($data['allow_limit_exception'] ?? false),
            'exception_max_quantity' => ! empty($data['allow_limit_exception']) && isset($data['exception_max_quantity']) ? (int) $data['exception_max_quantity'] : null,
            'version' => isset($data['version']) ? (int) $data['version'] : null,
            'targets' => array_merge($qualifyingTargets, $giftTargets),
            'bundle_items' => $bundleItems,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function extractTargetRows(string $role, string $scope, array $data): array
    {
        if ($scope === 'all') {
            return [];
        }

        $map = [
            'categories' => ['type' => 'category', 'field' => "{$role}_category_ids", 'column' => 'category_id'],
            'brands' => ['type' => 'brand', 'field' => "{$role}_brand_ids", 'column' => 'brand_id'],
            'products' => ['type' => 'product', 'field' => "{$role}_product_ids", 'column' => 'product_id'],
            'variants' => ['type' => 'variant', 'field' => "{$role}_variant_ids", 'column' => 'variant_id'],
        ];

        $meta = $map[$scope] ?? null;
        if ($meta === null) {
            return [];
        }

        $ids = array_values(array_unique(array_map('intval', $data[$meta['field']] ?? [])));

        return array_map(fn (int $id) => [
            'role' => $role,
            'target_type' => $meta['type'],
            'category_id' => $meta['column'] === 'category_id' ? $id : null,
            'brand_id' => $meta['column'] === 'brand_id' ? $id : null,
            'product_id' => $meta['column'] === 'product_id' ? $id : null,
            'variant_id' => $meta['column'] === 'variant_id' ? $id : null,
        ], $ids);
    }

    protected function prepareForValidation(): void
    {
        $bundleItems = collect((array) $this->input('bundle_items', []))
            ->filter(fn ($row) => is_array($row) && (! empty($row['target_id']) || ! empty($row['quantity'])))
            ->values()
            ->all();

        $this->merge([
            'allow_with_coupons' => $this->boolean('allow_with_coupons'),
            'allow_with_other_offers' => $this->has('allow_with_other_offers') ? $this->boolean('allow_with_other_offers') : true,
            'allow_limit_exception' => $this->boolean('allow_limit_exception'),
            'can_repeat' => $this->has('can_repeat') ? $this->boolean('can_repeat') : true,
            'gift_must_not_exceed_bought_price' => $this->boolean('gift_must_not_exceed_bought_price'),
            'targeting_mode' => $this->input('targeting_mode') ?: 'audience',
            'starts_at' => $this->input('starts_at') ?: null,
            'ends_at' => $this->input('ends_at') ?: null,
            'max_total_uses' => $this->input('max_total_uses') !== '' && $this->input('max_total_uses') !== null ? $this->input('max_total_uses') : null,
            'max_uses_per_customer' => $this->input('max_uses_per_customer') !== '' && $this->input('max_uses_per_customer') !== null ? $this->input('max_uses_per_customer') : null,
            'exception_max_quantity' => $this->input('exception_max_quantity') !== '' && $this->input('exception_max_quantity') !== null ? $this->input('exception_max_quantity') : null,
            'gift_min_price' => $this->input('gift_min_price') !== '' && $this->input('gift_min_price') !== null ? trim((string) $this->input('gift_min_price')) : null,
            'gift_max_price' => $this->input('gift_max_price') !== '' && $this->input('gift_max_price') !== null ? trim((string) $this->input('gift_max_price')) : null,
            'retail_gift_min_price' => $this->input('retail_gift_min_price') !== '' && $this->input('retail_gift_min_price') !== null ? trim((string) $this->input('retail_gift_min_price')) : null,
            'retail_gift_max_price' => $this->input('retail_gift_max_price') !== '' && $this->input('retail_gift_max_price') !== null ? trim((string) $this->input('retail_gift_max_price')) : null,
            'wholesale_gift_min_price' => $this->input('wholesale_gift_min_price') !== '' && $this->input('wholesale_gift_min_price') !== null ? trim((string) $this->input('wholesale_gift_min_price')) : null,
            'wholesale_gift_max_price' => $this->input('wholesale_gift_max_price') !== '' && $this->input('wholesale_gift_max_price') !== null ? trim((string) $this->input('wholesale_gift_max_price')) : null,
            'bundle_items' => $bundleItems,
        ]);
    }
}
