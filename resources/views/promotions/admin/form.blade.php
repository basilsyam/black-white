@php
    $tz = config('app.business_timezone', 'Asia/Hebron');
    $isEdit = $offer !== null && $offer->exists;
    $rule = $offer?->rule_config ?? [];

    $selectedOfferType = old('offer_type', $offer?->offer_type ?? 'quantity_fixed_price');
    $selectedAudience = old('audience', $offer?->audience ?? 'retail');
    $selectedTargetingMode = old('targeting_mode', $offer?->targeting_mode ?? 'audience');
    $selectedStackingPolicy = old('stacking_policy', $rule['stacking_policy'] ?? (($offer?->allow_with_other_offers ?? true) ? 'stack_different_items' : 'exclusive_order'));
    $selectedQualifyingGrouping = old('qualifying_grouping', $rule['qualifying_grouping'] ?? ($selectedAudience === 'wholesale' ? 'per_variant' : 'any_matching'));
    $selectedStatus = old('status', $offer?->status ?? 'draft');
    $selectedQualifyingScope = old('qualifying_scope', $offer?->qualifying_scope ?? 'products');
    $selectedGiftSource = old('gift_source', $rule['gift_source'] ?? 'same_as_qualifying');
    $selectedGiftScope = old('gift_scope', $rule['gift_scope'] ?? 'products');
    $selectedMerchantIds = array_map('intval', (array) old('targeted_merchant_ids', $offer ? $offer->targetedMerchants->pluck('user_id')->all() : []));
    $selectedMerchants = $offer ? $offer->targetedMerchants->map(fn ($m) => $m->user)->filter()->values() : collect();
    $spendThresholdValue = old('spend_threshold', isset($rule['spend_threshold_agorot']) ? \App\Support\Money::fromAgorot((int) $rule['spend_threshold_agorot']) : '');
    $retailGiftMinValue = old('retail_gift_min_price', isset($rule['retail_gift_min_price_agorot']) && $rule['retail_gift_min_price_agorot'] !== null ? \App\Support\Money::fromAgorot((int) $rule['retail_gift_min_price_agorot']) : '');
    $retailGiftMaxValue = old('retail_gift_max_price', isset($rule['retail_gift_max_price_agorot']) && $rule['retail_gift_max_price_agorot'] !== null ? \App\Support\Money::fromAgorot((int) $rule['retail_gift_max_price_agorot']) : '');
    $wholesaleGiftMinValue = old('wholesale_gift_min_price', isset($rule['wholesale_gift_min_price_agorot']) && $rule['wholesale_gift_min_price_agorot'] !== null ? \App\Support\Money::fromAgorot((int) $rule['wholesale_gift_min_price_agorot']) : '');
    $wholesaleGiftMaxValue = old('wholesale_gift_max_price', isset($rule['wholesale_gift_max_price_agorot']) && $rule['wholesale_gift_max_price_agorot'] !== null ? \App\Support\Money::fromAgorot((int) $rule['wholesale_gift_max_price_agorot']) : '');
    $allowLimitExceptionChecked = old('allow_limit_exception') !== null ? (bool) old('allow_limit_exception') : (bool) ($offer?->allow_limit_exception ?? false);
    $exceptionMaxQuantityValue = old('exception_max_quantity', $offer?->exception_max_quantity);

    $existingTargetIds = function (string $role, string $type) use ($offer): array {
        if (! $offer) {
            return [];
        }
        $col = "{$type}_id";

        return $offer->targets
            ->where('role', $role)
            ->where('target_type', $type)
            ->pluck($col)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    };

    $qualifyingCategoryIds = array_map('intval', (array) old('qualifying_category_ids', $existingTargetIds('qualifying', 'category')));
    $qualifyingBrandIds = array_map('intval', (array) old('qualifying_brand_ids', $existingTargetIds('qualifying', 'brand')));
    $qualifyingProductIds = array_map('intval', (array) old('qualifying_product_ids', $existingTargetIds('qualifying', 'product')));
    $qualifyingVariantIds = array_map('intval', (array) old('qualifying_variant_ids', $existingTargetIds('qualifying', 'variant')));

    $giftCategoryIds = array_map('intval', (array) old('gift_category_ids', $existingTargetIds('gift', 'category')));
    $giftBrandIds = array_map('intval', (array) old('gift_brand_ids', $existingTargetIds('gift', 'brand')));
    $giftProductIds = array_map('intval', (array) old('gift_product_ids', $existingTargetIds('gift', 'product')));
    $giftVariantIds = array_map('intval', (array) old('gift_variant_ids', $existingTargetIds('gift', 'variant')));

    $bundleRows = old('bundle_items');
    if (! is_array($bundleRows)) {
        $bundleRows = $offer
            ? $offer->bundleItems->map(fn ($item) => [
                'item_type' => $item->item_type,
                'target_id' => $item->item_type === 'variant' ? $item->variant_id : $item->product_id,
                'quantity' => $item->quantity,
            ])->all()
            : [
                ['item_type' => 'product', 'target_id' => '', 'quantity' => 1],
                ['item_type' => 'product', 'target_id' => '', 'quantity' => 1],
            ];
    }
    if ($bundleRows === []) {
        $bundleRows = [
            ['item_type' => 'product', 'target_id' => '', 'quantity' => 1],
        ];
    }

    $fixedTotalPriceValue = old(
        'fixed_total_price',
        isset($rule['fixed_total_price_agorot']) ? \App\Support\Money::fromAgorot((int) $rule['fixed_total_price_agorot']) : ''
    );
    $bundlePriceValue = old(
        'bundle_price',
        isset($rule['bundle_price_agorot']) ? \App\Support\Money::fromAgorot((int) $rule['bundle_price_agorot']) : ''
    );
    $giftMinPriceValue = old(
        'gift_min_price',
        isset($rule['gift_min_price_agorot']) && $rule['gift_min_price_agorot'] !== null
            ? \App\Support\Money::fromAgorot((int) $rule['gift_min_price_agorot'])
            : ''
    );
    $giftMaxPriceValue = old(
        'gift_max_price',
        isset($rule['gift_max_price_agorot']) && $rule['gift_max_price_agorot'] !== null
            ? \App\Support\Money::fromAgorot((int) $rule['gift_max_price_agorot'])
            : ''
    );

    $startsAtValue = old('starts_at', $offer?->starts_at?->copy()->timezone($tz)->format('Y-m-d\TH:i'));
    $endsAtValue = old('ends_at', $offer?->ends_at?->copy()->timezone($tz)->format('Y-m-d\TH:i'));

    $canRepeatChecked = old('can_repeat') !== null
        ? (bool) old('can_repeat')
        : (bool) ($rule['can_repeat'] ?? true);
    $giftCapChecked = old('gift_must_not_exceed_bought_price') !== null
        ? (bool) old('gift_must_not_exceed_bought_price')
        : (bool) ($rule['gift_must_not_exceed_bought_price'] ?? false);
    $allowCouponsChecked = old('allow_with_coupons') !== null
        ? (bool) old('allow_with_coupons')
        : (bool) ($offer?->allow_with_coupons ?? false);
@endphp

<x-admin-layout :title="$isEdit ? __('promotional_offers.edit') : __('promotional_offers.create')">
    <div class="promo-header">
        <div>
            <h2>{{ $isEdit ? __('promotional_offers.edit') : __('promotional_offers.create') }}</h2>
            <p class="promo-muted">{{ __('promotional_offers.subtitle') }}</p>
        </div>
        <a class="promo-btn" href="{{ route('admin.promotional-offers.index') }}">{{ __('promotional_offers.back_to_list') }}</a>
    </div>

    <form
        class="promo-form"
        method="post"
        action="{{ $isEdit ? route('admin.promotional-offers.update', $offer) : route('admin.promotional-offers.store') }}"
        data-promo-offer-form
        data-preview-url="{{ route('admin.promotional-offers.preview') }}"
        data-preview-error="{{ __('promotional_offers.preview.validation_failed') }}"
    >
        @csrf
        @if ($isEdit)
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $offer->version }}">
        @endif

        <section class="promo-card">
            <h3>{{ __('promotional_offers.sections.identity') }}</h3>
            <p class="promo-help">{{ __('promotional_offers.help.manual_translations') }}</p>
            <div class="promo-grid-3">
                @foreach (['ar', 'en', 'he'] as $loc)
                    <div class="promo-field">
                        <label for="promo-name-{{ $loc }}">{{ __('promotional_offers.fields.name_'.$loc) }}</label>
                        <input id="promo-name-{{ $loc }}" type="text" name="name_{{ $loc }}" value="{{ old('name_'.$loc, $offer?->{'name_'.$loc}) }}" required maxlength="160">
                    </div>
                @endforeach
            </div>
            <div class="promo-grid-3">
                @foreach (['ar', 'en', 'he'] as $loc)
                    <div class="promo-field">
                        <label for="promo-desc-{{ $loc }}">{{ __('promotional_offers.fields.description_'.$loc) }}</label>
                        <textarea id="promo-desc-{{ $loc }}" name="description_{{ $loc }}" rows="3" required maxlength="2000">{{ old('description_'.$loc, $offer?->{'description_'.$loc}) }}</textarea>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="promo-card">
            <h3>{{ __('promotional_offers.sections.audience_type') }}</h3>
            <div class="promo-grid-3">
                <div class="promo-field">
                    <label for="promo-placement">{{ __('f07.placement') }}</label>
                    <select id="promo-placement" name="placement">
                        @foreach(['offers_only', 'home_and_offers'] as $place)
                            <option value="{{ $place }}" @selected(old('placement', $offer?->placement ?? 'home_and_offers') === $place)>{{ __('f07.'.$place) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="promo-field">
                    <label for="promo-audience">{{ __('promotional_offers.fields.audience') }}</label>
                    <select id="promo-audience" name="audience" data-promo-audience required>
                        <option value="retail" @selected($selectedAudience === 'retail')>{{ __('promotional_offers.audiences.retail') }}</option>
                        <option value="wholesale" @selected($selectedAudience === 'wholesale')>{{ __('promotional_offers.audiences.wholesale') }}</option>
                        <option value="both" data-promo-both-option @selected($selectedAudience === 'both')>{{ __('promotional_offers.audiences.both') }}</option>
                    </select>
                    <small class="promo-help">{{ __('promotional_offers.help.audience') }}</small>
                </div>

                <div class="promo-field" data-promo-targeting-wrap>
                    <label for="promo-targeting-mode">{{ __('promotional_offers.fields.targeting_mode') }}</label>
                    <select id="promo-targeting-mode" name="targeting_mode" data-promo-targeting-mode>
                        <option value="audience" @selected($selectedTargetingMode === 'audience')>{{ __('promotional_offers.targeting_modes.audience') }}</option>
                        <option value="specific_merchants" @selected($selectedTargetingMode === 'specific_merchants')>{{ __('promotional_offers.targeting_modes.specific_merchants') }}</option>
                    </select>
                </div>

                <div class="promo-field">
                    <label for="promo-type">{{ __('promotional_offers.fields.offer_type') }}</label>
                    <select id="promo-type" name="offer_type" data-promo-type required>
                        @foreach (\App\Models\PromotionalOffer::TYPES as $type)
                            <option value="{{ $type }}" @selected($selectedOfferType === $type)>{{ __('promotional_offers.types.'.$type) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="promo-field">
                    <label for="promo-status">{{ __('promotional_offers.fields.status') }}</label>
                    <select id="promo-status" name="status">
                        @foreach (\App\Models\PromotionalOffer::STATUSES as $state)
                            <option value="{{ $state }}" @selected($selectedStatus === $state)>{{ __('promotional_offers.statuses.'.$state) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="promo-field" data-promo-merchants-picker data-merchants-url="{{ route('admin.promotional-offers.targets', ['kind' => 'merchants']) }}" @if($selectedTargetingMode !== 'specific_merchants' || $selectedAudience !== 'wholesale') hidden @endif>
                <label for="promo-merchant-search">{{ __('promotional_offers.fields.targeted_merchants') }}</label>
                <input id="promo-merchant-search" type="search" class="promo-filter-input" data-promo-merchant-search placeholder="{{ __('promotional_offers.search_merchants') }}">
                <div class="promo-checkbox-list" data-promo-merchant-selected>
                    @foreach ($selectedMerchants as $merchant)
                        <label>
                            <input type="checkbox" name="targeted_merchant_ids[]" value="{{ $merchant->id }}" checked>
                            <span>{{ $merchant->name }} ({{ $merchant->email }})</span>
                        </label>
                    @endforeach
                </div>
                <div class="promo-checkbox-list" data-promo-merchant-results></div>
            </div>
        </section>

        <section class="promo-card" data-promo-section="qualifying">
            <h3>{{ __('promotional_offers.sections.qualifying') }}</h3>
            <p class="promo-help">{{ __('promotional_offers.help.dynamic_scope') }}</p>

            <div class="promo-field">
                <label for="promo-qualifying-scope">{{ __('promotional_offers.fields.qualifying_scope') }}</label>
                <select id="promo-qualifying-scope" name="qualifying_scope" data-promo-scope="qualifying">
                    @foreach (\App\Models\PromotionalOffer::QUALIFYING_SCOPES as $scope)
                        <option value="{{ $scope }}" @selected($selectedQualifyingScope === $scope)>{{ __('promotional_offers.scopes.'.$scope) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="promo-target-panel" data-promo-target-panel="qualifying:categories">
                <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                <div class="promo-checkbox-list">
                    @forelse ($categories as $category)
                        <label data-filter-item>
                            <input type="checkbox" name="qualifying_category_ids[]" value="{{ $category->id }}" @checked(in_array($category->id, $qualifyingCategoryIds, true))>
                            <span>{{ $category->localized('name') }}</span>
                        </label>
                    @empty
                        <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                    @endforelse
                </div>
            </div>

            <div class="promo-target-panel" data-promo-target-panel="qualifying:brands">
                <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                <div class="promo-checkbox-list">
                    @forelse ($brands as $brand)
                        <label data-filter-item>
                            <input type="checkbox" name="qualifying_brand_ids[]" value="{{ $brand->id }}" @checked(in_array($brand->id, $qualifyingBrandIds, true))>
                            <span>{{ $brand->localized('name') }}</span>
                        </label>
                    @empty
                        <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                    @endforelse
                </div>
            </div>

            <div class="promo-target-panel" data-promo-target-panel="qualifying:products">
                <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                <div class="promo-checkbox-list">
                    @forelse ($products as $product)
                        <label data-filter-item>
                            <input type="checkbox" name="qualifying_product_ids[]" value="{{ $product->id }}" @checked(in_array($product->id, $qualifyingProductIds, true))>
                            <span>{{ $product->localized('name') }} ({{ $product->internal_code }})</span>
                        </label>
                    @empty
                        <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                    @endforelse
                </div>
            </div>

            <div class="promo-target-panel" data-promo-target-panel="qualifying:variants">
                <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                <div class="promo-checkbox-list">
                    @forelse ($variants as $variant)
                        <label data-filter-item>
                            <input type="checkbox" name="qualifying_variant_ids[]" value="{{ $variant->id }}" @checked(in_array($variant->id, $qualifyingVariantIds, true))>
                            <span>{{ $variant->product?->localized('name') }} — {{ $variant->localized('label') }} ({{ $variant->sku }})</span>
                        </label>
                    @empty
                        <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                    @endforelse
                </div>
            </div>
        </section>

        <section class="promo-card" data-promo-section="quantity_fixed_price">
            <h3>{{ __('promotional_offers.sections.quantity_rules') }}</h3>
            <div class="promo-grid-2">
                <div class="promo-field">
                    <label for="promo-req-qty">{{ __('promotional_offers.fields.required_quantity') }}</label>
                    <input id="promo-req-qty" type="number" min="2" max="10000" name="required_quantity" value="{{ old('required_quantity', $rule['required_quantity'] ?? 10) }}">
                </div>
                <div class="promo-field">
                    <label for="promo-fixed-price">{{ __('promotional_offers.fields.fixed_total_price') }}</label>
                    <input id="promo-fixed-price" type="text" inputmode="decimal" name="fixed_total_price" value="{{ $fixedTotalPriceValue }}" placeholder="900.00">
                </div>
            </div>
        </section>

        <section class="promo-card" data-promo-section="buy_x_get_y_gift">
            <h3>{{ __('promotional_offers.sections.gift_rules') }}</h3>
            <div class="promo-grid-2" data-promo-spend-only hidden>
                <div class="promo-field">
                    <label for="promo-spend-threshold">{{ __('promotional_offers.fields.spend_threshold') }}</label>
                    <input id="promo-spend-threshold" type="text" inputmode="decimal" name="spend_threshold" value="{{ $spendThresholdValue }}" placeholder="500.00">
                </div>
                <div class="promo-field">
                    <label for="promo-spend-gift-qty">{{ __('promotional_offers.fields.gift_quantity') }}</label>
                    <input id="promo-spend-gift-qty" type="number" min="1" max="100" name="gift_quantity" value="{{ old('gift_quantity', $rule['gift_quantity'] ?? 1) }}">
                </div>
            </div>

            <div class="promo-grid-2" data-promo-spend-both-ceilings hidden>
                <div class="promo-field">
                    <label for="promo-retail-gift-min">{{ __('promotional_offers.fields.retail_gift_min_price') }}</label>
                    <input id="promo-retail-gift-min" type="text" inputmode="decimal" name="retail_gift_min_price" value="{{ $retailGiftMinValue }}">
                </div>
                <div class="promo-field">
                    <label for="promo-retail-gift-max">{{ __('promotional_offers.fields.retail_gift_max_price') }}</label>
                    <input id="promo-retail-gift-max" type="text" inputmode="decimal" name="retail_gift_max_price" value="{{ $retailGiftMaxValue }}">
                </div>
                <div class="promo-field">
                    <label for="promo-wholesale-gift-min">{{ __('promotional_offers.fields.wholesale_gift_min_price') }}</label>
                    <input id="promo-wholesale-gift-min" type="text" inputmode="decimal" name="wholesale_gift_min_price" value="{{ $wholesaleGiftMinValue }}">
                </div>
                <div class="promo-field">
                    <label for="promo-wholesale-gift-max">{{ __('promotional_offers.fields.wholesale_gift_max_price') }}</label>
                    <input id="promo-wholesale-gift-max" type="text" inputmode="decimal" name="wholesale_gift_max_price" value="{{ $wholesaleGiftMaxValue }}">
                </div>
            </div>

            <div class="promo-grid-3" data-promo-buy-x-only>
                <div class="promo-field">
                    <label for="promo-buy-qty">{{ __('promotional_offers.fields.buy_quantity') }}</label>
                    <input id="promo-buy-qty" type="number" min="1" max="10000" name="buy_quantity" value="{{ old('buy_quantity', $rule['buy_quantity'] ?? ($selectedAudience === 'wholesale' ? 6 : 2)) }}">
                </div>
                <div class="promo-field">
                    <label for="promo-gift-qty">{{ __('promotional_offers.fields.gift_quantity') }}</label>
                    <input id="promo-gift-qty" type="number" min="1" max="10000" name="gift_quantity" value="{{ old('gift_quantity', $rule['gift_quantity'] ?? 1) }}">
                </div>
                <div class="promo-field">
                    <label for="promo-qualifying-grouping">{{ __('promotional_offers.fields.qualifying_grouping') }}</label>
                    <select id="promo-qualifying-grouping" name="qualifying_grouping" data-promo-grouping>
                        <option value="per_variant" @selected($selectedQualifyingGrouping === 'per_variant')>{{ __('promotional_offers.groupings.per_variant') }}</option>
                        <option value="any_matching" @selected($selectedQualifyingGrouping === 'any_matching')>{{ __('promotional_offers.groupings.any_matching') }}</option>
                    </select>
                </div>
            </div>

            <div class="promo-grid-2">
                <div class="promo-field" data-promo-buy-x-only>
                    <label for="promo-gift-source">{{ __('promotional_offers.fields.gift_source') }}</label>
                    <select id="promo-gift-source" name="gift_source" data-promo-gift-source>
                        @foreach (\App\Models\PromotionalOffer::GIFT_SOURCES as $source)
                            <option value="{{ $source }}" @selected($selectedGiftSource === $source)>{{ __('promotional_offers.gift_sources.'.$source) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="promo-field" data-promo-gift-scope-wrap>
                    <label for="promo-gift-scope">{{ __('promotional_offers.fields.gift_scope') }}</label>
                    <select id="promo-gift-scope" name="gift_scope" data-promo-scope="gift">
                        @foreach (\App\Models\PromotionalOffer::GIFT_SCOPES as $scope)
                            <option value="{{ $scope }}" @selected($selectedGiftScope === $scope)>{{ __('promotional_offers.scopes.'.$scope) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div data-promo-gift-targets-wrap>
                <div class="promo-target-panel" data-promo-target-panel="gift:categories">
                    <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                    <div class="promo-checkbox-list">
                        @forelse ($categories as $category)
                            <label data-filter-item>
                                <input type="checkbox" name="gift_category_ids[]" value="{{ $category->id }}" @checked(in_array($category->id, $giftCategoryIds, true))>
                                <span>{{ $category->localized('name') }}</span>
                            </label>
                        @empty
                            <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                        @endforelse
                    </div>
                </div>

                <div class="promo-target-panel" data-promo-target-panel="gift:brands">
                    <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                    <div class="promo-checkbox-list">
                        @forelse ($brands as $brand)
                            <label data-filter-item>
                                <input type="checkbox" name="gift_brand_ids[]" value="{{ $brand->id }}" @checked(in_array($brand->id, $giftBrandIds, true))>
                                <span>{{ $brand->localized('name') }}</span>
                            </label>
                        @empty
                            <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                        @endforelse
                    </div>
                </div>

                <div class="promo-target-panel" data-promo-target-panel="gift:products">
                    <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                    <div class="promo-checkbox-list">
                        @forelse ($products as $product)
                            <label data-filter-item>
                                <input type="checkbox" name="gift_product_ids[]" value="{{ $product->id }}" @checked(in_array($product->id, $giftProductIds, true))>
                                <span>{{ $product->localized('name') }} ({{ $product->internal_code }})</span>
                            </label>
                        @empty
                            <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                        @endforelse
                    </div>
                </div>

                <div class="promo-target-panel" data-promo-target-panel="gift:variants">
                    <input type="search" class="promo-filter-input" data-promo-list-filter placeholder="{{ __('promotional_offers.search_targets') }}">
                    <div class="promo-checkbox-list">
                        @forelse ($variants as $variant)
                            <label data-filter-item>
                                <input type="checkbox" name="gift_variant_ids[]" value="{{ $variant->id }}" @checked(in_array($variant->id, $giftVariantIds, true))>
                                <span>{{ $variant->product?->localized('name') }} — {{ $variant->localized('label') }} ({{ $variant->sku }})</span>
                            </label>
                        @empty
                            <p class="promo-muted">{{ __('promotional_offers.no_items_available') }}</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="promo-grid-3">
                <div class="promo-field">
                    <label for="promo-gift-mode">{{ __('promotional_offers.fields.gift_selection_mode') }}</label>
                    <select id="promo-gift-mode" name="gift_selection_mode">
                        @foreach (\App\Models\PromotionalOffer::GIFT_SELECTION_MODES as $mode)
                            <option value="{{ $mode }}" @selected(old('gift_selection_mode', $rule['gift_selection_mode'] ?? 'automatic') === $mode)>{{ __('promotional_offers.gift_selection_modes.'.$mode) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="promo-field">
                    <label for="promo-gift-basis">{{ __('promotional_offers.fields.gift_price_comparison_basis') }}</label>
                    <select id="promo-gift-basis" name="gift_price_comparison_basis">
                        @foreach (\App\Models\PromotionalOffer::GIFT_PRICE_COMPARISON_BASES as $basis)
                            <option value="{{ $basis }}" @selected(old('gift_price_comparison_basis', $rule['gift_price_comparison_basis'] ?? 'original_price') === $basis)>{{ __('promotional_offers.gift_price_bases.'.$basis) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="promo-field">
                    <label for="promo-gift-priority">{{ __('promotional_offers.fields.gift_selection_priority') }}</label>
                    <select id="promo-gift-priority" name="gift_selection_priority">
                        @foreach (\App\Models\PromotionalOffer::GIFT_SELECTION_PRIORITIES as $priority)
                            <option value="{{ $priority }}" @selected(old('gift_selection_priority', $rule['gift_selection_priority'] ?? 'lowest_price') === $priority)>{{ __('promotional_offers.gift_priorities.'.$priority) }}</option>
                        @endforeach
                    </select>
                    <small class="promo-help">{{ __('promotional_offers.help.gift_priority') }}</small>
                </div>
            </div>

            <div class="promo-grid-2">
                <div class="promo-field">
                    <label for="promo-gift-min">{{ __('promotional_offers.fields.gift_min_price') }}</label>
                    <input id="promo-gift-min" type="text" inputmode="decimal" name="gift_min_price" value="{{ $giftMinPriceValue }}">
                </div>
                <div class="promo-field">
                    <label for="promo-gift-max">{{ __('promotional_offers.fields.gift_max_price') }}</label>
                    <input id="promo-gift-max" type="text" inputmode="decimal" name="gift_max_price" value="{{ $giftMaxPriceValue }}">
                </div>
            </div>

            <label class="promo-check-row">
                <input type="checkbox" name="gift_must_not_exceed_bought_price" value="1" @checked($giftCapChecked)>
                <span>{{ __('promotional_offers.fields.gift_must_not_exceed_bought_price') }}</span>
            </label>
        </section>

        <section class="promo-card" data-promo-section="fixed_price_bundle">
            <h3>{{ __('promotional_offers.sections.bundle_rules') }}</h3>
            <p class="promo-help">{{ __('promotional_offers.help.bundle_variants') }}</p>

            <div class="promo-field">
                <label for="promo-bundle-price">{{ __('promotional_offers.fields.bundle_price') }}</label>
                <input id="promo-bundle-price" type="text" inputmode="decimal" name="bundle_price" value="{{ $bundlePriceValue }}" placeholder="250.00">
            </div>

            <div class="promo-bundle-rows" data-bundle-rows>
                @foreach ($bundleRows as $idx => $row)
                    @php($rowType = $row['item_type'] ?? 'product')
                    @php($rowTargetId = (string) ($row['target_id'] ?? ''))
                    <div class="promo-bundle-row" data-bundle-row>
                        <select name="bundle_items[{{ $idx }}][item_type]" data-bundle-item-type aria-label="{{ __('promotional_offers.fields.bundle_item_type') }}">
                            <option value="product" @selected($rowType === 'product')>{{ __('promotional_offers.bundle_item_types.product') }}</option>
                            <option value="variant" @selected($rowType === 'variant')>{{ __('promotional_offers.bundle_item_types.variant') }}</option>
                        </select>

                        <select name="bundle_items[{{ $idx }}][target_id]" data-bundle-target-select="product" aria-label="{{ __('promotional_offers.fields.bundle_item_target') }}" @disabled($rowType !== 'product') @if($rowType !== 'product') hidden @endif>
                            <option value="">—</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected($rowType === 'product' && $rowTargetId === (string) $product->id)>{{ $product->localized('name') }} ({{ $product->internal_code }})</option>
                            @endforeach
                        </select>

                        <select name="bundle_items[{{ $idx }}][target_id]" data-bundle-target-select="variant" aria-label="{{ __('promotional_offers.fields.bundle_item_target') }}" @disabled($rowType !== 'variant') @if($rowType !== 'variant') hidden @endif>
                            <option value="">—</option>
                            @foreach ($variants as $variant)
                                <option value="{{ $variant->id }}" @selected($rowType === 'variant' && $rowTargetId === (string) $variant->id)>{{ $variant->product?->localized('name') }} — {{ $variant->localized('label') }} ({{ $variant->sku }})</option>
                            @endforeach
                        </select>

                        <input type="number" min="1" max="1000" name="bundle_items[{{ $idx }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" aria-label="{{ __('promotional_offers.fields.bundle_item_quantity') }}">
                        <button type="button" class="promo-btn" data-bundle-remove>{{ __('promotional_offers.remove_row') }}</button>
                    </div>
                @endforeach
            </div>

            <button type="button" class="promo-btn" data-bundle-add>{{ __('promotional_offers.add_bundle_item') }}</button>

            <template data-bundle-row-template>
                <div class="promo-bundle-row" data-bundle-row>
                    <select name="bundle_items[__INDEX__][item_type]" data-bundle-item-type aria-label="{{ __('promotional_offers.fields.bundle_item_type') }}">
                        <option value="product">{{ __('promotional_offers.bundle_item_types.product') }}</option>
                        <option value="variant">{{ __('promotional_offers.bundle_item_types.variant') }}</option>
                    </select>
                    <select name="bundle_items[__INDEX__][target_id]" data-bundle-target-select="product" aria-label="{{ __('promotional_offers.fields.bundle_item_target') }}">
                        <option value="">—</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->localized('name') }} ({{ $product->internal_code }})</option>
                        @endforeach
                    </select>
                    <select name="bundle_items[__INDEX__][target_id]" data-bundle-target-select="variant" aria-label="{{ __('promotional_offers.fields.bundle_item_target') }}" disabled hidden>
                        <option value="">—</option>
                        @foreach ($variants as $variant)
                            <option value="{{ $variant->id }}">{{ $variant->product?->localized('name') }} — {{ $variant->localized('label') }} ({{ $variant->sku }})</option>
                        @endforeach
                    </select>
                    <input type="number" min="1" max="1000" name="bundle_items[__INDEX__][quantity]" value="1" aria-label="{{ __('promotional_offers.fields.bundle_item_quantity') }}">
                    <button type="button" class="promo-btn" data-bundle-remove>{{ __('promotional_offers.remove_row') }}</button>
                </div>
            </template>
        </section>

        <section class="promo-card">
            <h3>{{ __('promotional_offers.sections.schedule_limits') }}</h3>
            <p class="promo-help">{{ __('promotional_offers.help.timezone') }}</p>

            <div class="promo-grid-2">
                <div class="promo-field">
                    <label for="promo-starts-at">{{ __('promotional_offers.fields.starts_at') }}</label>
                    <input id="promo-starts-at" type="datetime-local" name="starts_at" value="{{ $startsAtValue }}">
                </div>
                <div class="promo-field">
                    <label for="promo-ends-at">{{ __('promotional_offers.fields.ends_at') }}</label>
                    <input id="promo-ends-at" type="datetime-local" name="ends_at" value="{{ $endsAtValue }}">
                </div>
            </div>

            <div class="promo-grid-2">
                <div class="promo-field">
                    <label for="promo-max-total">{{ __('promotional_offers.fields.max_total_uses') }}</label>
                    <input id="promo-max-total" type="number" min="1" max="1000000" name="max_total_uses" value="{{ old('max_total_uses', $offer?->max_total_uses) }}">
                </div>
                <div class="promo-field">
                    <label for="promo-max-customer">{{ __('promotional_offers.fields.max_uses_per_customer') }}</label>
                    <input id="promo-max-customer" type="number" min="1" max="1000000" name="max_uses_per_customer" value="{{ old('max_uses_per_customer', $offer?->max_uses_per_customer) }}">
                    <small class="promo-help">{{ __('promotional_offers.help.per_customer_limit') }}</small>
                </div>
            </div>

            <label class="promo-check-row">
                <input type="hidden" name="can_repeat" value="0">
                <input type="checkbox" name="can_repeat" value="1" @checked($canRepeatChecked)>
                <span>{{ __('promotional_offers.fields.can_repeat') }}</span>
            </label>
            <small class="promo-help">{{ __('promotional_offers.help.can_repeat') }}</small>

            <label class="promo-check-row">
                <input type="hidden" name="allow_with_coupons" value="0">
                <input type="checkbox" name="allow_with_coupons" value="1" @checked($allowCouponsChecked)>
                <span>{{ __('promotional_offers.fields.allow_with_coupons') }}</span>
            </label>
            <small class="promo-help">{{ __('promotional_offers.help.coupons') }}</small>

            <div class="promo-field">
                <label for="promo-stacking-policy">{{ __('promotional_offers.fields.stacking_policy') }}</label>
                <select id="promo-stacking-policy" name="stacking_policy">
                    <option value="stack_different_items" @selected($selectedStackingPolicy === 'stack_different_items')>{{ __('promotional_offers.stacking_policies.stack_different_items') }}</option>
                    <option value="exclusive_order" @selected($selectedStackingPolicy === 'exclusive_order')>{{ __('promotional_offers.stacking_policies.exclusive_order') }}</option>
                    <option value="no_spend_threshold" @selected($selectedStackingPolicy === 'no_spend_threshold')>{{ __('promotional_offers.stacking_policies.no_spend_threshold') }}</option>
                </select>
            </div>

            <div data-promo-limit-exception-wrap @if($selectedAudience !== 'retail' || $selectedTargetingMode !== 'audience') hidden @endif>
                <label class="promo-check-row">
                    <input type="hidden" name="allow_limit_exception" value="0">
                    <input type="checkbox" name="allow_limit_exception" value="1" data-promo-limit-exception @checked($allowLimitExceptionChecked)>
                    <span>{{ __('promotional_offers.fields.allow_limit_exception') }}</span>
                </label>
                <div class="promo-field" data-promo-exception-max-wrap>
                    <label for="promo-exception-max">{{ __('promotional_offers.fields.exception_max_quantity') }}</label>
                    <input id="promo-exception-max" type="number" min="1" max="10000" name="exception_max_quantity" value="{{ $exceptionMaxQuantityValue }}" placeholder="{{ $baseRetailLimit ?? 2 }}">
                </div>
            </div>
        </section>

        <section class="promo-card promo-preview-card">
            <h3>{{ __('promotional_offers.live_preview_title') }}</h3>
            <p class="promo-help">{{ __('promotional_offers.live_preview_hint') }}</p>
            <div data-promo-preview-box role="status" aria-live="polite"></div>
            <div class="promo-actions">
                <button type="button" class="promo-btn" data-promo-preview-trigger>{{ __('promotional_offers.preview_button') }}</button>
                <button type="submit" class="promo-btn promo-btn-primary">{{ __('promotional_offers.save') }}</button>
            </div>
        </section>
    </form>
</x-admin-layout>
