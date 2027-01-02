<x-admin-layout :title="$product ? __('catalog.edit_product') : __('catalog.create_product')">
    @php
        $cu03Ready = \App\Support\RequestSchema::hasColumn('product_variants', 'barcode')
            && \App\Support\RequestSchema::hasColumn('products', 'audience');
        $hasClassifications = \App\Support\RequestSchema::hasTable('classification_groups')
            && \App\Support\RequestSchema::hasTable('classification_values');
        $hasRelated = \App\Support\RequestSchema::hasTable('product_related_products');

        $selectedType = old('product_type', $product?->product_type ?? 'perfume');
        $defaultPublicationStatus = 'draft';
        $selectedPublicationStatus = old('publication_status', $product?->publication_status ?? $defaultPublicationStatus);
        $selectedCategories = collect(old('category_ids', $product?->categories->pluck('id')->all() ?? []));
        $selectedClassIds = collect(old('classification_value_ids', $hasClassifications ? ($product?->classificationValues->pluck('id')->all() ?? []) : []));
        $selectedAudience = old('audience', $product?->audience ?? 'retail');
        $existingSpecs = is_array($product?->specifications) ? $product->specifications : [];
        $legacyOnlySpecKeys = ['volume', 'weight', 'box_size', 'top_notes', 'middle_notes', 'base_notes'];

        $variantRows = old('variants');
        if (! is_array($variantRows)) {
            if ($product && $product->variants->isNotEmpty()) {
                $variantRows = $product->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'sku' => $v->sku,
                    'barcode' => $v->barcode ?? '',
                    'label_ar' => $v->label_ar,
                    'label_en' => $v->label_en,
                    'label_he' => $v->label_he,
                    'retail_price' => $v->retail_price_agorot !== null ? number_format($v->retail_price_agorot / 100, 2, '.', '') : 'N',
                    'wholesale_price' => $v->wholesale_price_agorot !== null ? number_format($v->wholesale_price_agorot / 100, 2, '.', '') : 'N',
                    'retail_discount' => $cu03Ready ? number_format(($v->retail_discount_bps ?? 0) / 100, 2, '.', '') : '0',
                    'wholesale_discount' => $cu03Ready ? number_format(($v->wholesale_discount_bps ?? 0) / 100, 2, '.', '') : '0',
                    'stock_quantity' => $v->stock_quantity,
                    'reserved_quantity' => $v->reserved_quantity,
                    'added_quantity' => 0,
                    'stock_idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
                    'is_active' => $v->is_active,
                    'sort_order' => $v->sort_order,
                ])->all();
            } else {
                $variantRows = [[
                    'id' => null,
                    'sku' => '',
                    'barcode' => '',
                    'label_ar' => '',
                    'label_en' => '',
                    'label_he' => '',
                    'retail_price' => '0.00',
                    'wholesale_price' => 'N',
                    'retail_discount' => '0',
                    'wholesale_discount' => '0',
                    'stock_quantity' => 0,
                    'reserved_quantity' => 0,
                    'added_quantity' => 0,
                    'stock_idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
                    'is_active' => true,
                    'sort_order' => 0,
                ]];
            }
        }

        $relatedInitial = [];
        if ($hasRelated && $product) {
            $relatedInitial = $product->relatedProducts->map(fn ($rp) => [
                'id' => $rp->id,
                'name' => $rp->localized('name'),
                'brand' => $rp->brand?->localized('name') ?? '',
            ])->values()->all();
        }

        $jsConfig = [
            'isEdit' => $product !== null,
            'cu03Ready' => $cu03Ready,
            'searchRelatedUrl' => $hasRelated ? route('admin.products.search_related') : '',
            'excludeId' => $product?->id ?? 0,
            'brandStoreUrl' => route('admin.brands.store'),
            'groupStoreUrl' => route('admin.classifications.groups.store'),
            'valueStoreUrlTemplate' => route('admin.classifications.values.store', ['group' => '__GROUP__']),
            'labels' => [
                'retail' => __('cu03.retail'),
                'wholesale' => __('cu03.wholesale'),
                'both' => __('cu03.both'),
                'mismatch' => __('cu03.errors.audience_mismatch'),
                'sizeEn' => __('catalog.label_en').' *',
                'sizeAr' => __('catalog.label_ar'),
                'sizeHe' => __('catalog.label_he'),
                'sku' => __('cu03.sku'),
                'barcode' => __('cu03.barcode'),
                'retailPrice' => __('catalog.retail_price').' *',
                'wholesalePrice' => __('catalog.wholesale_price').' *',
                'retailDiscount' => __('cu03.retail_discount'),
                'wholesaleDiscount' => __('cu03.wholesale_discount'),
                'initialStock' => __('catalog.stock_quantity'),
                'removeVariant' => __('cu03.form.remove_variant'),
                'active' => __('cu03.form.is_active'),
                'noResults' => __('cu03.related.no_results'),
                'moveUp' => __('cu03.related.move_up'),
                'moveDown' => __('cu03.related.move_down'),
                'remove' => __('cu03.related.remove'),
                'saveOk' => __('cu03.form.save_ajax_success'),
                'saveErr' => __('cu03.form.save_ajax_error'),
                'add' => '+',
            ],
        ];
    @endphp

    <h1>{{ $product ? __('catalog.edit_product') : __('catalog.create_product') }}</h1>

    @if (! $cu03Ready)
        <p class="admin-note cu03-alert-warn" data-legacy-schema-notice>{{ __('cu03.form.legacy_schema_notice') }}</p>
    @endif

    <div data-form-feedback hidden></div>

    <form method="post"
          action="{{ $product ? route('admin.products.update', $product) : route('admin.products.store') }}"
          class="admin-catalog-form"
          data-product-form
          data-ajax-save="{{ $product ? '1' : '0' }}">
        @csrf
        <input type="hidden" name="stock_display_mode" value="{{ old('stock_display_mode', $product?->stock_display_mode ?? 'actual') }}">
        @if ($product)
            <input type="hidden" name="internal_code" value="{{ old('internal_code', $product->internal_code) }}">
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $product->version }}" data-product-version>
        @else
            <input type="hidden" name="creation_command" value="{{ old('creation_command', (string) \Illuminate\Support\Str::uuid()) }}">
        @endif

        {{-- A. Basic Info, Classifications & Audience --}}
        <fieldset>
            <legend>{{ __('cu03.form.basic_info_title') }}</legend>
            <div class="cu03-form-grid">
                <label for="product_type">
                    <span>{{ __('catalog.product_type') }}</span>
                    <select id="product_type" name="product_type" data-product-type>
                        @foreach (\App\Models\Product::TYPES as $type)
                            <option value="{{ $type }}" @selected($selectedType === $type)>{{ __("catalog.types.{$type}") }}</option>
                        @endforeach
                    </select>
                </label>

                <div>
                    <label for="brand_id">
                        <span>{{ __('catalog.brand') }}</span>
                        <select id="brand_id" name="brand_id" data-brand-select>
                            <option value="">{{ __('catalog.none') }}</option>
                            @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}" @selected((int) old('brand_id', $product?->brand_id) === $brand->id)>{{ $brand->localized('name') }}</option>
                            @endforeach
                        </select>
                    </label>
                    @can('catalog.manage_brands')
                        <button type="button" class="admin-btn-secondary" data-toggle-quick-brand>{{ __('cu03.form.quick_add_brand') }}</button>
                        <div class="cu03-inline-box" data-quick-brand-box hidden>
                            <input type="text" placeholder="{{ __('cu03.form.brand_name_en') }}" data-qb-en>
                            <input type="text" placeholder="{{ __('cu03.form.brand_name_ar') }}" data-qb-ar>
                            <input type="text" placeholder="{{ __('cu03.form.brand_name_he') }}" data-qb-he>
                            <button type="button" data-submit-quick-brand>{{ __('catalog.save') }}</button>
                        </div>
                    @endcan
                </div>

                <label for="publication_status">
                    <span>{{ __('catalog.publication_status') }}</span>
                    <select id="publication_status" name="publication_status" data-publication-status>
                        @can('catalog.publish')
                            <option value="published" @selected($selectedPublicationStatus === 'published')>{{ __('catalog.statuses.published') }}</option>
                        @endcan
                        <option value="draft" @selected($selectedPublicationStatus === 'draft')>{{ __('catalog.statuses.draft') }}</option>
                        @can('catalog.publish')
                            <option value="scheduled" @selected($selectedPublicationStatus === 'scheduled')>{{ __('catalog.statuses.scheduled') }}</option>
                        @endcan
                    </select>
                </label>

                <div data-published-at-wrap @if($selectedPublicationStatus !== 'scheduled') hidden @endif>
                    <label for="published_at">
                        <span>{{ __('catalog.published_at') }}</span>
                        <input id="published_at" name="published_at" type="datetime-local" value="{{ old('published_at', $product?->published_at?->format('Y-m-d\TH:i')) }}">
                    </label>
                </div>

                @if ($cu03Ready)
                    <label for="group_code">
                        <span>{{ __('cu03.group_code') }}</span>
                        <input id="group_code" name="group_code" type="text" value="{{ old('group_code', $product?->group_code) }}">
                    </label>

                    <div>
                        <label for="audience">
                            <span>{{ __('cu03.audience') }}</span>
                            <select id="audience" name="audience" data-audience-select>
                                <option value="retail" @selected($selectedAudience === 'retail')>{{ __('cu03.retail') }}</option>
                                <option value="wholesale" @selected($selectedAudience === 'wholesale')>{{ __('cu03.wholesale') }}</option>
                                <option value="both" @selected($selectedAudience === 'both')>{{ __('cu03.both') }}</option>
                            </select>
                        </label>
                        <small data-audience-live></small>
                    </div>
                @endif
            </div>

            <div style="margin-top:.85rem;">
                <strong>{{ __('catalog.categories') }}</strong>
                <input type="search" data-cat-tree-search placeholder="{{ __('cu04.search') }}" style="margin-top:.35rem; max-width:20rem;">
                <div class="cu03-pill-list" style="margin-top:.4rem;min-height:0;height:auto;" data-cat-tree-list>
                    @php
                        $formCatParents = $categories->whereNull('parent_id');
                        $formCatChildren = $categories->whereNotNull('parent_id')->groupBy('parent_id');
                    @endphp
                    @forelse ($formCatParents as $parent)
                        <label data-cat-item data-label="{{ mb_strtolower($parent->localized('name')) }}">
                            <input type="checkbox" name="category_ids[]" value="{{ $parent->id }}" @checked($selectedCategories->contains($parent->id))>
                            <span>{{ $parent->localized('name') }}</span>
                        </label>
                        @foreach ($formCatChildren->get($parent->id, collect()) as $child)
                            <label data-cat-item data-label="{{ mb_strtolower($parent->localized('name').' '.$child->localized('name')) }}" style="padding-inline-start:1rem;">
                                <input type="checkbox" name="category_ids[]" value="{{ $child->id }}" @checked($selectedCategories->contains($child->id))>
                                <span>↳ {{ $child->localized('name') }}</span>
                            </label>
                        @endforeach
                    @empty
                        <span class="admin-note">{{ __('catalog.none') }}</span>
                    @endforelse
                </div>
            </div>
            @if(\App\Support\RequestSchema::hasTable('homepage_sections'))
                @php
                    $selectedSections = collect(old('home_section_ids', $product?->homeSections->pluck('id')->all() ?? []));
                    $manualSections = \App\Models\HomepageSection::whereNull('system_key')->whereIn('source', ['manual', 'mixed'])->orderBy('sort_order')->get();
                @endphp
                <div class="cu04-product-memberships">
                    <label for="home-section-search">{{ __('cu04.extra_sections') }}</label>
                    @if($manualSections->isNotEmpty())
                        <input id="home-section-search" type="search" data-home-section-search placeholder="{{ __('cu04.search_sections') }}" autocomplete="off">
                    @endif
                    <input type="hidden" name="home_sections_present" value="1">
                    <div class="cu04-product-memberships__options" style="min-height:0;">
                        @forelse($manualSections as $homeSection)
                            <label data-home-section-option data-search="{{ mb_strtolower($homeSection->name_ar.' '.$homeSection->name_en.' '.$homeSection->name_he) }}">
                                <input type="checkbox" name="home_section_ids[]" value="{{ $homeSection->id }}" @checked($selectedSections->contains($homeSection->id))>
                                <span>{{ $homeSection->title() }}</span>
                            </label>
                        @empty
                            <span class="admin-note">{{ __('cu04.empty') }}</span>
                        @endforelse
                    </div>
                </div>
            @endif
        </fieldset>

        {{-- B. Localized Names & Independent Descriptions --}}
        <fieldset>
            <legend>{{ __('cu03.form.names_descriptions_title') }}</legend>
            <div class="admin-locale-grid">
                <div class="admin-locale-card">
                    <h4>{{ __('cu03.form.lang_en') }}</h4>
                    <label for="name_en">
                        <span>{{ __('catalog.name_en') }} *</span>
                        <input id="name_en" name="name_en" type="text" value="{{ old('name_en', $product?->name_en) }}" required>
                    </label>
                    <label for="description_en">
                        <span>{{ __('catalog.description_en') }}</span>
                        <textarea id="description_en" name="description_en" rows="3">{{ old('description_en', $product?->description_en) }}</textarea>
                    </label>
                </div>

                <div class="admin-locale-card">
                    <h4>{{ __('cu03.form.lang_ar') }}</h4>
                    <label for="name_ar">
                        <span>{{ __('catalog.name_ar') }}</span>
                        <input id="name_ar" name="name_ar" type="text" value="{{ old('name_ar', $product?->name_ar) }}">
                    </label>
                    <label for="description_ar">
                        <span>{{ __('catalog.description_ar') }}</span>
                        <textarea id="description_ar" name="description_ar" rows="3">{{ old('description_ar', $product?->description_ar) }}</textarea>
                    </label>
                </div>

                <div class="admin-locale-card">
                    <h4>{{ __('cu03.form.lang_he') }}</h4>
                    <label for="name_he">
                        <span>{{ __('catalog.name_he') }}</span>
                        <input id="name_he" name="name_he" type="text" value="{{ old('name_he', $product?->name_he) }}">
                    </label>
                    <label for="description_he">
                        <span>{{ __('catalog.description_he') }}</span>
                        <textarea id="description_he" name="description_he" rows="3">{{ old('description_he', $product?->description_he) }}</textarea>
                    </label>
                </div>
            </div>
        </fieldset>

        {{-- C. Fragrance Notes (Perfume Only) --}}
        <fieldset data-fragrance-notes-wrap @if($selectedType !== 'perfume') hidden @endif>
            <legend>{{ __('cu03.notes.title') }}</legend>
            <div class="admin-locale-grid">
                <div class="admin-locale-card">
                    <h4>{{ __('cu03.notes.top') }}</h4>
                    <label for="spec_top_notes_en"><span>{{ __('cu03.form.lang_en') }}</span><input id="spec_top_notes_en" name="specifications[top_notes_en]" value="{{ old('specifications.top_notes_en', $existingSpecs['top_notes_en'] ?? '') }}"></label>
                    <label for="spec_top_notes_ar"><span>{{ __('cu03.form.lang_ar') }}</span><input id="spec_top_notes_ar" name="specifications[top_notes_ar]" value="{{ old('specifications.top_notes_ar', $existingSpecs['top_notes_ar'] ?? '') }}"></label>
                    <label for="spec_top_notes_he"><span>{{ __('cu03.form.lang_he') }}</span><input id="spec_top_notes_he" name="specifications[top_notes_he]" value="{{ old('specifications.top_notes_he', $existingSpecs['top_notes_he'] ?? '') }}"></label>
                </div>
                <div class="admin-locale-card">
                    <h4>{{ __('cu03.notes.heart') }}</h4>
                    <label for="spec_heart_notes_en"><span>{{ __('cu03.form.lang_en') }}</span><input id="spec_heart_notes_en" name="specifications[heart_notes_en]" value="{{ old('specifications.heart_notes_en', $existingSpecs['heart_notes_en'] ?? '') }}"></label>
                    <label for="spec_heart_notes_ar"><span>{{ __('cu03.form.lang_ar') }}</span><input id="spec_heart_notes_ar" name="specifications[heart_notes_ar]" value="{{ old('specifications.heart_notes_ar', $existingSpecs['heart_notes_ar'] ?? '') }}"></label>
                    <label for="spec_heart_notes_he"><span>{{ __('cu03.form.lang_he') }}</span><input id="spec_heart_notes_he" name="specifications[heart_notes_he]" value="{{ old('specifications.heart_notes_he', $existingSpecs['heart_notes_he'] ?? '') }}"></label>
                </div>
                <div class="admin-locale-card">
                    <h4>{{ __('cu03.notes.base') }}</h4>
                    <label for="spec_base_notes_en"><span>{{ __('cu03.form.lang_en') }}</span><input id="spec_base_notes_en" name="specifications[base_notes_en]" value="{{ old('specifications.base_notes_en', $existingSpecs['base_notes_en'] ?? '') }}"></label>
                    <label for="spec_base_notes_ar"><span>{{ __('cu03.form.lang_ar') }}</span><input id="spec_base_notes_ar" name="specifications[base_notes_ar]" value="{{ old('specifications.base_notes_ar', $existingSpecs['base_notes_ar'] ?? '') }}"></label>
                    <label for="spec_base_notes_he"><span>{{ __('cu03.form.lang_he') }}</span><input id="spec_base_notes_he" name="specifications[base_notes_he]" value="{{ old('specifications.base_notes_he', $existingSpecs['base_notes_he'] ?? '') }}"></label>
                </div>
            </div>
        </fieldset>

        {{-- D. Unified Variants, Pricing, Direct Discounts & Stock --}}
        <fieldset data-variant-builder>
            <legend>{{ __('cu03.form.variants_title') }}</legend>
            <p class="admin-note">{{ __('cu03.price_hint') }}@if($cu03Ready && $product) — {{ __('cu03.form.barcode_clear_hint') }}@endif</p>
            <div class="cu03-alert-warn" data-wholesale-warning hidden>{{ __('cu03.form.wholesale_gt_retail_warning') }}</div>

            <div data-variant-rows>
                @foreach ($variantRows as $idx => $vRow)
                    @php $isExistingVariant = ! empty($vRow['id']); @endphp
                    <div class="cu03-variant-card" data-variant-row data-index="{{ $idx }}">
                        <div class="cu03-variant-head">
                            <strong>#{{ $idx + 1 }}</strong>
                            @if ($isExistingVariant)
                                <input type="hidden" name="variants[{{ $idx }}][id]" value="{{ $vRow['id'] }}">
                                <div class="cu03-stock-badges">
                                    <span class="cu03-stock-badge" data-stock-current>{{ __('cu03.form.current_stock') }}: {{ (int) ($vRow['stock_quantity'] ?? 0) }}</span>
                                    <span class="cu03-stock-badge">{{ __('cu03.form.reserved_stock') }}: {{ (int) ($vRow['reserved_quantity'] ?? 0) }}</span>
                                    <span class="cu03-stock-badge">{{ __('cu03.form.available_stock') }}: {{ max(0, (int) ($vRow['stock_quantity'] ?? 0) - (int) ($vRow['reserved_quantity'] ?? 0)) }}</span>
                                </div>
                            @elseif ($idx > 0)
                                <button type="button" data-remove-variant>{{ __('cu03.form.remove_variant') }}</button>
                            @endif
                        </div>

                        <div class="cu03-form-grid">
                            <label>
                                <span>{{ __('cu03.form.size_en') }} *</span>
                                <input name="variants[{{ $idx }}][label_en]" value="{{ $vRow['label_en'] ?? '' }}" placeholder="50 ml / 100 ml" required>
                            </label>
                            <label>
                                <span>{{ __('cu03.form.size_ar') }}</span>
                                <input name="variants[{{ $idx }}][label_ar]" value="{{ $vRow['label_ar'] ?? '' }}" placeholder="50 مل / 100 مل">
                            </label>
                            <label>
                                <span>{{ __('cu03.form.size_he') }}</span>
                                <input name="variants[{{ $idx }}][label_he]" value="{{ $vRow['label_he'] ?? '' }}" placeholder="50 מ״ל / 100 מ״ל">
                            </label>
                            <label>
                                <span>{{ __('cu03.sku') }}</span>
                                <input name="variants[{{ $idx }}][sku]" value="{{ $vRow['sku'] ?? '' }}" @if($isExistingVariant) required @endif>
                            </label>
                            @if ($cu03Ready)
                                <label>
                                    <span>{{ __('cu03.barcode') }}</span>
                                    <input name="variants[{{ $idx }}][barcode]" value="{{ $vRow['barcode'] ?? '' }}">
                                </label>
                            @endif
                            <label>
                                <span>{{ __('catalog.retail_price') }} *</span>
                                <input name="variants[{{ $idx }}][retail_price]" value="{{ $vRow['retail_price'] ?? '0.00' }}" data-price-retail required>
                            </label>
                            <label>
                                <span>{{ __('catalog.wholesale_price') }} *</span>
                                <input name="variants[{{ $idx }}][wholesale_price]" value="{{ $vRow['wholesale_price'] ?? 'N' }}" data-price-wholesale required>
                            </label>
                            @if ($cu03Ready)
                                <label>
                                    <span>{{ __('cu03.retail_discount') }}</span>
                                    <input name="variants[{{ $idx }}][retail_discount]" value="{{ $vRow['retail_discount'] ?? '0' }}">
                                </label>
                                <label>
                                    <span>{{ __('cu03.wholesale_discount') }}</span>
                                    <input name="variants[{{ $idx }}][wholesale_discount]" value="{{ $vRow['wholesale_discount'] ?? '0' }}">
                                </label>
                            @endif
                            @if ($isExistingVariant)
                                <label>
                                    <span>{{ __('cu03.form.added_quantity') }}</span>
                                    <input name="variants[{{ $idx }}][added_quantity]" type="number" min="0" value="{{ (int) ($vRow['added_quantity'] ?? 0) }}" data-added-qty>
                                    <input type="hidden" name="variants[{{ $idx }}][stock_idempotency_key]" value="{{ $vRow['stock_idempotency_key'] ?? (string) \Illuminate\Support\Str::uuid() }}" data-stock-idem>
                                </label>
                            @else
                                <label>
                                    <span>{{ __('catalog.stock_quantity') }}</span>
                                    <input name="variants[{{ $idx }}][stock_quantity]" type="number" min="0" value="{{ (int) ($vRow['stock_quantity'] ?? 0) }}">
                                </label>
                            @endif
                            <label style="align-self:end;">
                                <input type="hidden" name="variants[{{ $idx }}][is_active]" value="0">
                                <input type="checkbox" name="variants[{{ $idx }}][is_active]" value="1" @checked(! empty($vRow['is_active']))>
                                <span>{{ __('cu03.form.is_active') }}</span>
                            </label>
                        </div>
                    </div>
                @endforeach
            </div>

            <button type="button" data-add-variant>{{ __('cu03.form.add_size') }}</button>
        </fieldset>

        {{-- E. Manual Related Products (AJAX Search + Order) --}}
        @if ($hasRelated)
            <fieldset data-related-picker>
                <legend>{{ __('cu03.related.title') }}</legend>
                <p class="admin-note">{{ __('cu03.related.hint') }}</p>
                <input type="search" placeholder="{{ __('cu03.related.search_placeholder') }}" data-related-search autocomplete="off">
                <div class="cu03-form-grid" data-related-results style="margin-top:.5rem;max-height:13rem;overflow-y:auto;"></div>
                <div data-related-selected style="display:grid;gap:.4rem;margin-top:.75rem;">
                    @foreach ($relatedInitial as $rp)
                        <div class="cu03-related-row" data-related-item="{{ $rp['id'] }}">
                            <span>{{ $rp['name'] }} @if($rp['brand']) ({{ $rp['brand'] }}) @endif</span>
                            <input type="hidden" name="related_product_ids[]" value="{{ $rp['id'] }}">
                            <div>
                                <button type="button" data-related-up>{{ __('cu03.related.move_up') }}</button>
                                <button type="button" data-related-down>{{ __('cu03.related.move_down') }}</button>
                                <button type="button" data-related-remove>{{ __('cu03.related.remove') }}</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>
        @endif

        {{-- F. Display & SEO Settings --}}
        <fieldset>
            <details class="cu03-details" @if($errors->hasAny(['slug_en','slug_ar','slug_he'])) open @endif>
                <summary>{{ __('cu03.form.seo_display_title') }}</summary>
                <div class="cu03-form-grid" style="margin-top:.75rem;">
                    <label for="sort_order">
                        <span>{{ __('catalog.sort_order') }}</span>
                        <input id="sort_order" name="sort_order" type="number" value="{{ old('sort_order', $product?->sort_order ?? 0) }}">
                    </label>
                </div>

                <div class="cu03-pill-list" style="margin-top:.85rem;">
                    <label><input type="checkbox" name="is_coming_soon" value="1" @checked(old('is_coming_soon', $product?->is_coming_soon))><span>{{ __('catalog.is_coming_soon') }}</span></label>
                    <label><input type="checkbox" name="hide_when_sold_out" value="1" @checked(old('hide_when_sold_out', $product?->hide_when_sold_out))><span>{{ __('catalog.hide_when_sold_out') }}</span></label>
                    <label><input type="checkbox" name="allow_sold_out_page" value="1" @checked(old('allow_sold_out_page', $product?->allow_sold_out_page ?? true))><span>{{ __('catalog.allow_sold_out_page') }}</span></label>
                    <label><input type="checkbox" name="is_original" value="1" @checked(old('is_original', $product?->is_original ?? false))><span>{{ __('catalog.is_original') }}</span></label>
                    <label><input type="checkbox" name="is_featured_home" value="1" @checked(old('is_featured_home', $product?->is_featured_home))><span>{{ __('catalog.is_featured_home') }}</span></label>
                    @can('settings.manage_home_picks')
                        <input type="hidden" name="picks_field_present" value="1">
                        <label><input type="checkbox" name="add_to_picks" value="1" @checked(old('add_to_picks', $inPicks ?? false))><span>{{ __('catalog.add_to_picks') }}</span></label>
                    @endcan
                </div>

                <div class="admin-locale-grid" style="margin-top:.85rem;">
                    @foreach (['en' => 'EN', 'ar' => 'AR', 'he' => 'HE'] as $loc => $tag)
                        <div class="admin-locale-card">
                            <h4>{{ __('cu03.form.seo_lang', ['lang' => $tag]) }}</h4>
                            <label for="slug_{{ $loc }}"><span>{{ __("catalog.slug_{$loc}") }}</span><input id="slug_{{ $loc }}" name="slug_{{ $loc }}" value="{{ old("slug_{$loc}", $product?->{"slug_{$loc}"}) }}"></label>
                            <label for="seo_title_{{ $loc }}"><span>{{ __("catalog.seo_title_{$loc}") }}</span><input id="seo_title_{{ $loc }}" name="seo_title_{{ $loc }}" value="{{ old("seo_title_{$loc}", $product?->{"seo_title_{$loc}"}) }}"></label>
                            <label for="seo_description_{{ $loc }}"><span>{{ __("catalog.seo_description_{$loc}") }}</span><textarea id="seo_description_{{ $loc }}" name="seo_description_{{ $loc }}" rows="2">{{ old("seo_description_{$loc}", $product?->{"seo_description_{$loc}"}) }}</textarea></label>
                        </div>
                    @endforeach
                </div>
            </details>
        </fieldset>

        <div class="admin-catalog-footer">
            <span class="cu03-alert-warn" data-unsaved-indicator hidden>{{ __('cu03.form.unsaved_changes_warning') }}</span>
            <button type="submit" data-submit-btn>{{ __('catalog.save') }}</button>
            @if ($product)
                <a href="{{ route('admin.products.show', $product) }}">{{ __('catalog.back') }}</a>
            @endif
        </div>
    </form>

    <template data-variant-template>
        <div class="cu03-variant-card" data-variant-row data-index="__IDX__">
            <div class="cu03-variant-head">
                <strong>#__0__</strong>
                <button type="button" data-remove-variant>{{ __('cu03.form.remove_variant') }}</button>
            </div>
            <div class="cu03-form-grid">
                <label><span>{{ __('catalog.label_en') }} *</span><input name="variants[__IDX__][label_en]" required></label>
                <label><span>{{ __('catalog.label_ar') }}</span><input name="variants[__IDX__][label_ar]"></label>
                <label><span>{{ __('catalog.label_he') }}</span><input name="variants[__IDX__][label_he]"></label>
                <label><span>{{ __('cu03.sku') }}</span><input name="variants[__IDX__][sku]"></label>
                @if ($cu03Ready)
                    <label><span>{{ __('cu03.barcode') }}</span><input name="variants[__IDX__][barcode]"></label>
                @endif
                <label><span>{{ __('catalog.retail_price') }} *</span><input name="variants[__IDX__][retail_price]" value="0.00" data-price-retail required></label>
                <label><span>{{ __('catalog.wholesale_price') }} *</span><input name="variants[__IDX__][wholesale_price]" value="N" data-price-wholesale required></label>
                @if ($cu03Ready)
                    <label><span>{{ __('cu03.retail_discount') }}</span><input name="variants[__IDX__][retail_discount]" value="0"></label>
                    <label><span>{{ __('cu03.wholesale_discount') }}</span><input name="variants[__IDX__][wholesale_discount]" value="0"></label>
                @endif
                <label><span>{{ __('catalog.stock_quantity') }}</span><input name="variants[__IDX__][stock_quantity]" type="number" min="0" value="0"></label>
                <label style="align-self:end;">
                    <input type="hidden" name="variants[__IDX__][is_active]" value="0">
                    <input type="checkbox" name="variants[__IDX__][is_active]" value="1" checked>
                    <span>{{ __('cu03.form.is_active') }}</span>
                </label>
            </div>
        </div>
    </template>

    <script>
        (function () {
            const cfg = @json($jsConfig);
            const form = document.querySelector('[data-product-form]');
            if (!form) return;

            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || form.querySelector('input[name="_token"]')?.value || '';
            const pubStatus = form.querySelector('[data-publication-status]');
            const pubAtWrap = form.querySelector('[data-published-at-wrap]');
            const typeSelect = form.querySelector('[data-product-type]');
            const genderWrap = form.querySelector('[data-perfume-gender-wrap]');
            const notesWrap = form.querySelector('[data-fragrance-notes-wrap]');
            const specGroups = form.querySelectorAll('[data-spec-group]');
            const unsavedEl = form.querySelector('[data-unsaved-indicator]');
            const feedbackEl = document.querySelector('[data-form-feedback]');
            let isDirty = false;

            const markDirty = () => {
                isDirty = true;
                if (unsavedEl) unsavedEl.hidden = false;
            };
            form.addEventListener('input', markDirty);
            form.addEventListener('change', markDirty);

            const syncPublication = () => {
                if (!pubStatus || !pubAtWrap) return;
                pubAtWrap.hidden = pubStatus.value !== 'scheduled';
            };
            pubStatus?.addEventListener('change', syncPublication);
            syncPublication();

            const syncProductType = () => {
                if (!typeSelect) return;
                const val = typeSelect.value;
                if (genderWrap) genderWrap.hidden = val !== 'perfume';
                if (notesWrap) notesWrap.hidden = val !== 'perfume';
                specGroups.forEach((grp) => {
                    grp.hidden = grp.getAttribute('data-spec-group') !== val;
                });
            };
            typeSelect?.addEventListener('change', syncProductType);
            syncProductType();

            // Live audience & wholesale > retail warning
            const variantRowsWrap = form.querySelector('[data-variant-rows]');
            const addVariantBtn = form.querySelector('[data-add-variant]');
            const audienceSelect = form.querySelector('[data-audience-select]');
            const audienceLive = form.querySelector('[data-audience-live]');
            const wholesaleWarn = form.querySelector('[data-wholesale-warning]');

            const parsePrice = (raw) => {
                const s = String(raw ?? '').trim();
                if (s === '' || s.toLowerCase() === 'n') return null;
                const n = Number(s);
                return Number.isFinite(n) && n >= 0 ? n : null;
            };

            const syncPricingIndicators = () => {
                if (!variantRowsWrap) return;
                const rows = variantRowsWrap.querySelectorAll('[data-variant-row]');
                const audSet = new Set();
                let hasWholesaleGtRetail = false;
                rows.forEach((row) => {
                    const r = parsePrice(row.querySelector('[data-price-retail]')?.value);
                    const w = parsePrice(row.querySelector('[data-price-wholesale]')?.value);
                    if (r !== null && w !== null) {
                        audSet.add('both');
                        if (w > r) hasWholesaleGtRetail = true;
                    } else if (r !== null) {
                        audSet.add('retail');
                    } else if (w !== null) {
                        audSet.add('wholesale');
                    }
                });
                if (wholesaleWarn) wholesaleWarn.hidden = !hasWholesaleGtRetail;
                if (audienceLive) {
                    if (audSet.size === 1) {
                        const aud = [...audSet][0];
                        audienceLive.textContent = cfg.labels[aud] || aud;
                        if (audienceSelect && !cfg.isEdit) audienceSelect.value = aud;
                    } else if (audSet.size > 1) {
                        audienceLive.textContent = cfg.labels.mismatch;
                    } else {
                        audienceLive.textContent = '';
                    }
                }
            };
            variantRowsWrap?.addEventListener('input', syncPricingIndicators);
            syncPricingIndicators();

            const variantTpl = document.querySelector('[data-variant-template]');
            if (addVariantBtn && variantRowsWrap && variantTpl) {
                addVariantBtn.addEventListener('click', () => {
                    const idx = variantRowsWrap.querySelectorAll('[data-variant-row]').length;
                    const wrap = document.createElement('div');
                    wrap.innerHTML = variantTpl.innerHTML
                        .replaceAll('__IDX__', String(idx))
                        .replaceAll('__0__', String(idx + 1));
                    const card = wrap.firstElementChild;
                    if (card) variantRowsWrap.appendChild(card);
                    syncPricingIndicators();
                    markDirty();
                });

                variantRowsWrap.addEventListener('click', (e) => {
                    if (e.target.matches('[data-remove-variant]')) {
                        e.target.closest('[data-variant-row]')?.remove();
                        syncPricingIndicators();
                        markDirty();
                    }
                });
            }

            // Inline Quick-Add Brand
            const qbToggle = form.querySelector('[data-toggle-quick-brand]');
            const qbBox = form.querySelector('[data-quick-brand-box]');
            const qbSubmit = form.querySelector('[data-submit-quick-brand]');
            const brandSelect = form.querySelector('[data-brand-select]');
            qbToggle?.addEventListener('click', () => { if (qbBox) qbBox.hidden = !qbBox.hidden; });
            qbSubmit?.addEventListener('click', async () => {
                const nameEn = qbBox.querySelector('[data-qb-en]')?.value?.trim() || '';
                if (!nameEn) return;
                const res = await fetch(cfg.brandStoreUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        name_en: nameEn,
                        name_ar: qbBox.querySelector('[data-qb-ar]')?.value?.trim() || nameEn,
                        name_he: qbBox.querySelector('[data-qb-he]')?.value?.trim() || nameEn,
                    }),
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data.brand && brandSelect) {
                        const opt = new Option(data.brand.name_ar || data.brand.name_en, data.brand.id, true, true);
                        brandSelect.add(opt);
                        qbBox.hidden = true;
                    }
                }
            });

            // Inline Quick-Add Classification Group & Value
            const qgToggle = form.querySelector('[data-toggle-quick-group]');
            const qgBox = form.querySelector('[data-quick-group-box]');
            const qgSubmit = form.querySelector('[data-submit-quick-group]');
            const groupsWrap = form.querySelector('[data-classification-groups]');
            qgToggle?.addEventListener('click', () => { if (qgBox) qgBox.hidden = !qgBox.hidden; });
            qgSubmit?.addEventListener('click', async () => {
                const nameEn = qgBox.querySelector('[data-qg-en]')?.value?.trim() || '';
                if (!nameEn) return;
                const res = await fetch(cfg.groupStoreUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ name_en: nameEn }),
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data.group && groupsWrap) {
                        const box = document.createElement('div');
                        box.className = 'cu03-inline-box';
                        box.setAttribute('data-class-group-id', String(data.group.id));
                        const strong = document.createElement('strong');
                        strong.textContent = data.group.name_en;
                        const list = document.createElement('div');
                        list.className = 'cu03-pill-list';
                        list.setAttribute('data-class-values-list', '');
                        box.append(strong, list);
                        groupsWrap.appendChild(box);
                        qgBox.hidden = true;
                    }
                }
            });
            groupsWrap?.addEventListener('click', async (e) => {
                const gid = e.target.getAttribute('data-submit-quick-value');
                if (!gid) return;
                const input = groupsWrap.querySelector(`[data-qv-en="${gid}"]`);
                const nameEn = input?.value?.trim() || '';
                if (!nameEn) return;
                const url = cfg.valueStoreUrlTemplate.replace('__GROUP__', gid);
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ name_en: nameEn }),
                });
                if (res.ok) {
                    const data = await res.json();
                    const list = e.target.closest('[data-class-group-id]')?.querySelector('[data-class-values-list]');
                    if (data.value && list) {
                        const lbl = document.createElement('label');
                        const cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.name = 'classification_value_ids[]';
                        cb.value = String(data.value.id);
                        cb.checked = true;
                        const sp = document.createElement('span');
                        sp.textContent = data.value.name_en;
                        lbl.append(cb, sp);
                        list.appendChild(lbl);
                        if (input) input.value = '';
                    }
                }
            });

            const sectionSearch = form.querySelector('[data-home-section-search]');
            sectionSearch?.addEventListener('input', () => {
                const query = sectionSearch.value.trim().toLocaleLowerCase();
                form.querySelectorAll('[data-home-section-option]').forEach((option) => {
                    option.hidden = !option.dataset.search.includes(query);
                });
            });

            // Related Products AJAX Search & Reorder
            const relSearch = form.querySelector('[data-related-search]');
            const relResults = form.querySelector('[data-related-results]');
            const relSelected = form.querySelector('[data-related-selected]');
            let searchTimer = null;
            const loadRelatedResults = async (q) => {
                if (!cfg.searchRelatedUrl || !relResults) return;
                const res = await fetch(`${cfg.searchRelatedUrl}?q=${encodeURIComponent(q)}&exclude_id=${cfg.excludeId}`, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json();
                const items = Array.isArray(data.items) ? data.items : (Array.isArray(data) ? data : []);
                relResults.innerHTML = '';
                if (!items.length) {
                    relResults.textContent = cfg.labels.noResults;
                    return;
                }
                items.forEach((item) => {
                    const row = document.createElement('div');
                    row.className = 'cu03-related-row';
                    const span = document.createElement('span');
                    span.textContent = `${item.name}${item.brand ? ` (${item.brand})` : ''}`;
                    const pickBtn = document.createElement('button');
                    pickBtn.type = 'button';
                    pickBtn.textContent = cfg.labels.add;
                    row.append(span, pickBtn);
                    pickBtn.addEventListener('click', () => {
                        if (relSelected && !relSelected.querySelector(`[data-related-item="${item.id}"]`)) {
                            const sel = document.createElement('div');
                            sel.className = 'cu03-related-row';
                            sel.setAttribute('data-related-item', String(item.id));
                            const selText = document.createElement('span');
                            selText.textContent = span.textContent;
                            const hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = 'related_product_ids[]';
                            hidden.value = String(item.id);
                            const btns = document.createElement('div');
                            const up = document.createElement('button');
                            up.type = 'button';
                            up.setAttribute('data-related-up', '');
                            up.textContent = cfg.labels.moveUp;
                            const down = document.createElement('button');
                            down.type = 'button';
                            down.setAttribute('data-related-down', '');
                            down.textContent = cfg.labels.moveDown;
                            const rm = document.createElement('button');
                            rm.type = 'button';
                            rm.setAttribute('data-related-remove', '');
                            rm.textContent = cfg.labels.remove;
                            btns.append(up, down, rm);
                            sel.append(selText, hidden, btns);
                            relSelected.appendChild(sel);
                            markDirty();
                        }
                    });
                    relResults.appendChild(row);
                });
            };
            relSearch?.addEventListener('focus', () => {
                if (relResults && relResults.children.length === 0) {
                    loadRelatedResults(relSearch.value.trim());
                }
            });
            relSearch?.addEventListener('input', () => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => loadRelatedResults(relSearch.value.trim()), 200);
            });
            relSelected?.addEventListener('click', (e) => {
                const row = e.target.closest('[data-related-item]');
                if (!row) return;
                if (e.target.matches('[data-related-remove]')) row.remove();
                if (e.target.matches('[data-related-up]') && row.previousElementSibling) row.parentNode.insertBefore(row, row.previousElementSibling);
                if (e.target.matches('[data-related-down]') && row.nextElementSibling) row.parentNode.insertBefore(row.nextElementSibling, row);
                markDirty();
            });

            // AJAX Save on Edit (no page reload, updates version & resets added_quantity)
            if (form.getAttribute('data-ajax-save') === '1') {
                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const btn = form.querySelector('[data-submit-btn]');
                    if (btn) btn.disabled = true;
                    try {
                        const res = await fetch(form.action, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: new FormData(form),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok) {
                            if (data.version && form.querySelector('[data-product-version]')) {
                                form.querySelector('[data-product-version]').value = String(data.version);
                            }
                            if (Array.isArray(data.product?.variants)) {
                                const rowEls = form.querySelectorAll('[data-variant-row]');
                                data.product.variants.forEach((v, idx) => {
                                    const idInput = form.querySelector(`input[name$="[id]"][value="${v.id}"]`);
                                    const card = idInput?.closest('[data-variant-row]') || rowEls[idx];
                                    if (card) {
                                        if (!idInput) {
                                            const hiddenId = document.createElement('input');
                                            hiddenId.type = 'hidden';
                                            hiddenId.name = `variants[${card.getAttribute('data-index') || idx}][id]`;
                                            hiddenId.value = String(v.id);
                                            card.appendChild(hiddenId);
                                        }
                                        const addedEl = card.querySelector('[data-added-qty]');
                                        if (addedEl) addedEl.value = '0';
                                        const idemEl = card.querySelector('[data-stock-idem]');
                                        if (idemEl && crypto?.randomUUID) idemEl.value = crypto.randomUUID();
                                        const curBadge = card.querySelector('[data-stock-current]');
                                        if (curBadge) curBadge.textContent = curBadge.textContent.replace(/:\s*\d+/, `: ${v.stock_quantity}`);
                                    }
                                });
                            }
                            isDirty = false;
                            if (unsavedEl) unsavedEl.hidden = true;
                            if (feedbackEl) {
                                feedbackEl.className = 'cu03-alert-ok';
                                feedbackEl.textContent = cfg.labels.saveOk;
                                feedbackEl.hidden = false;
                            }
                        } else {
                            const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : (data?.message || cfg.labels.saveErr);
                            if (feedbackEl) {
                                feedbackEl.className = 'cu03-alert-warn';
                                feedbackEl.textContent = String(firstErr);
                                feedbackEl.hidden = false;
                            }
                        }
                    } finally {
                        if (btn) btn.disabled = false;
                    }
                });
            }
        })();
    </script>
</x-admin-layout>
<script>
document.querySelector('[data-cat-tree-search]')?.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('[data-cat-item]').forEach(function (el) {
        el.hidden = q !== '' && !(el.dataset.label || '').includes(q);
    });
});
</script>
