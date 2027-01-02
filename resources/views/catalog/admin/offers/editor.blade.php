<header style="display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem;">
    <div>
        <h1 style="margin:0;">{{ $offer?->exists ? __('catalog.edit') : __('catalog.create') }} — {{ __('pricing.offers') }}</h1>
        @if(!empty($quickProductId))
            <p class="f15-muted" style="margin:.25rem 0 0;"><strong>{{ $offer->products->first()?->localized('name') }}</strong></p>
        @endif
    </div>
    <a href="{{ route('admin.offers.index') }}" class="cu04-btn-ghost">{{ __('f07.back_to_list') }}</a>
</header>

<form method="post" action="{{ $offer?->exists ? route('admin.offers.update', $offer) : route('admin.offers.store') }}"
    data-offer-form data-no-pending
    data-preview-url="{{ route('admin.offers.preview') }}"
    data-target-url="{{ route('admin.offers.targets') }}"
    data-index-url="{{ route('admin.offers.index') }}"
    data-saved="{{ __('f07.saved') }}"
    data-error="{{ __('ui.common.error') }}"
    data-confirm-clear="{{ __('pricing.confirm_clear') }}"
    data-confirm-reset="{{ __('f07.confirm_reset') }}"
    data-preview-labels="{{ json_encode([
        'products_count' => __('f07.preview_products_count'),
        'variants_count' => __('f07.preview_variants_count'),
        'conflicts_count' => __('f07.preview_conflicts_count'),
        'product' => __('catalog.products'),
        'variant' => __('order.variant'),
        'sku' => __('catalog.sku'),
        'audience' => __('ui.common.audience'),
        'original' => __('f07.original_price'),
        'direct' => __('f07.direct_discount'),
        'offer_disc' => __('f07.offer_discount'),
        'mode' => __('pricing.direct_discount_mode'),
        'final' => __('f07.final_price'),
        'total_pct' => __('f07.total_discount_pct'),
        'savings' => __('f07.you_save'),
        'conflict' => __('f07.conflict_status'),
        'no_conflict' => __('f07.no_conflict'),
        'conflict_with' => __('f07.conflict_with'),
        'price_increase_warning' => __('f07.price_increase_warning'),
        'with_direct' => __('pricing.with_direct_discount'),
        'without_direct' => __('pricing.without_direct_discount'),
        'excluded' => __('f07.direct_excluded'),
        'selected_count' => __('f07.selected_count'),
        'empty_targets' => __('f07.empty_targets'),
    ]) }}">
    @csrf
    @if(!empty($quickProductId))<input type="hidden" name="quick_product_id" value="{{ $quickProductId }}">@endif
    <input type="hidden" name="f07_contract" value="1">
    @unless($offer?->exists)<input type="hidden" name="command_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}" data-offer-command-key>@endunless
    @if($offer?->exists) @method('PATCH') <input type="hidden" name="version" value="{{ $offer->version }}"><input type="hidden" name="exclude_offer_id" value="{{ $offer->id }}"> @endif
    <input type="hidden" name="business_timezone" value="1">
    <input type="hidden" name="collection_type" value="{{ $offer?->collection_type ?? 'offer' }}">

    {{-- A. Basic Info --}}
    <section class="cu04-card" style="margin-block-end:1rem;">
        <h2 style="margin:0 0 .75rem; font-size:1.05rem;">{{ __('f07.section_basic_info') }}</h2>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:.85rem;">
            @foreach(['ar','en','he'] as $loc)
                <label>
                    <span>{{ __('catalog.name_'.$loc) }} <abbr title="{{ __('f07.required_field') }}">*</abbr></span>
                    <input name="name_{{ $loc }}" dir="{{ $loc === 'en' ? 'ltr' : 'rtl' }}" value="{{ old('name_'.$loc, $offer?->{'name_'.$loc}) }}" placeholder="{{ __('pricing.offer_name_placeholder') }}" required maxlength="160">
                </label>
            @endforeach
            <label>
                <span>{{ __('ui.common.status') }} <abbr title="{{ __('f07.required_field') }}">*</abbr></span>
                <select name="status">
                    @foreach(['draft','active','stopped'] as $state)
                        <option value="{{ $state }}" @selected(old('status', $offer?->status ?? 'draft') === $state)>{{ __('f07.'.$state) }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span>{{ __('f07.placement') }} <abbr title="{{ __('f07.required_field') }}">*</abbr></span>
                <select name="placement">
                    @foreach(['offers_only','home_and_offers'] as $place)
                        <option value="{{ $place }}" @selected(old('placement', $offer?->placement ?? 'offers_only') === $place)>{{ __('f07.'.$place) }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="admin-note" role="note" style="margin-top:.65rem;">
            <span>• {{ __('f07.placement_help') }}</span>
            <span>• {{ __('f07.timezone') }}</span>
        </div>
    </section>

    {{-- B. Targeting Scope --}}
    <section class="cu04-card" style="margin-block-end:1rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap; margin-bottom:.75rem;">
            <h2 style="margin:0; font-size:1.05rem;">{{ __('f07.section_targeting') }}</h2>
            <span class="cu04-badge" data-offer-selected-count>0</span>
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:.85rem; align-items:end;">
            <label>
                <span>{{ __('pricing.scope_type') }}</span>
                <select name="scope_type" data-offer-scope>
                    @foreach(!empty($quickProductId) ? ['products','variants'] : \App\Models\Offer::SCOPE_TYPES as $scope)
                        <option value="{{ $scope }}" @selected(old('scope_type', $offer?->scope_type ?? 'products') === $scope)>{{ __('pricing.scopes.'.$scope) }}</option>
                    @endforeach
                </select>
            </label>
            <div data-offer-search-wrap>
                <label>
                    <span>{{ __('f07.search') }}</span>
                    <input type="search" data-offer-search maxlength="120" placeholder="{{ __('f08.picks.search_placeholder') }}">
                </label>
            </div>
        </div>

        <div data-offer-targets style="margin-top:.75rem;">
            <div data-offer-selected style="display:flex; flex-wrap:wrap; gap:.45rem; margin-block:.5rem;">
                @foreach(['products'=>'product_ids','variants'=>'variant_ids','brands'=>'brand_ids','categories'=>'category_ids'] as $relation=>$field)
                    @foreach($offer?->{$relation} ?? [] as $target)
                        <label class="cu04-badge" style="display:inline-flex; align-items:center; gap:.35rem; cursor:pointer;">
                            <input type="checkbox" name="{{ $field }}[]" value="{{ $target->id }}" checked>
                            <bdi>{{ $target->localized($relation === 'variants' ? 'label' : 'name') }}</bdi>
                        </label>
                    @endforeach
                @endforeach
            </div>
            <div data-offer-options-skeleton hidden style="display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:.5rem; margin-top:.5rem;">
                <div class="bw-skeleton" style="height:40px; border-radius:8px;"></div>
                <div class="bw-skeleton" style="height:40px; border-radius:8px;"></div>
                <div class="bw-skeleton" style="height:40px; border-radius:8px;"></div>
            </div>
            <div data-offer-options style="display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:.5rem; margin-top:.5rem;"></div>
            <button type="button" class="cu04-btn-ghost" data-offer-more hidden style="margin-top:.65rem;">{{ __('f07.load_more') }}</button>
        </div>

        <fieldset data-offer-types hidden style="margin-top:.75rem; border:1px solid var(--border); border-radius:10px; padding:.75rem;">
            <legend>{{ __('catalog.product_type') }}</legend>
            <div style="display:flex; flex-wrap:wrap; gap:.75rem;">
                @foreach(\App\Models\Product::TYPES as $type)
                    <label class="cu04-check"><input type="checkbox" name="scope_product_types[]" value="{{ $type }}" @checked(in_array($type, $offer?->scope_product_types ?? []))> {{ __('catalog.types.'.$type) }}</label>
                @endforeach
            </div>
        </fieldset>
    </section>

    {{-- C & D. Retail & Wholesale Settings (2 columns on wide screens, 1 column on small) --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(340px, 1fr)); gap:1rem; margin-block-end:1rem;">
        @include('catalog.admin.offers.audiences')
    </div>

    {{-- E. Price & Conflict Preview --}}
    <section class="cu04-card" style="margin-block-end:1rem;">
        <div style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center; justify-content:space-between;">
            <div style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center;">
                <h2 style="margin:0; font-size:1.05rem;">{{ __('f07.section_preview') }}</h2>
                <button type="button" class="cu04-btn-ghost" data-offer-preview>{{ __('f07.preview') }}</button>
            </div>
            <span class="admin-note" data-offer-overlap>{{ __('f07.overlap') }}</span>
        </div>
        <label class="cu04-check" data-offer-ack-wrap hidden style="margin-top:.75rem; padding:.6rem .8rem; border:1px solid var(--gold, #c59b43); border-radius:8px;">
            <input type="checkbox" name="review_replacements" value="1">
            <span>{{ __('f07.acknowledge') }}</span>
        </label>
        <div data-offer-preview-result role="status" aria-live="polite" style="margin-top:.75rem; overflow-x:auto;"></div>
    </section>

    <div role="status" aria-live="polite" class="bw-alert" data-offer-feedback hidden style="margin-block-end:.75rem;"></div>

    {{-- F. Actions --}}
    <div class="cu04-editor-actions" style="display:flex; gap:.65rem; flex-wrap:wrap; align-items:center;">
        <button type="submit" class="cu04-btn-primary" data-offer-save>
            {{ $offer?->exists ? __('f07.save_changes') : __('catalog.save') }}
        </button>
        @if($offer?->exists)
            <button type="button" class="cu04-btn-ghost" data-offer-reset-saved>{{ __('f07.reset_changes') }}</button>
            <a href="{{ route('admin.offers.index') }}" class="cu04-btn-ghost">{{ __('f07.cancel') }}</a>
        @else
            <button type="button" class="cu04-btn-ghost" data-offer-save-another>{{ __('pricing.save_and_add_another') }}</button>
            <button type="button" class="cu04-btn-ghost" data-offer-clear>{{ __('pricing.clear_fields') }}</button>
        @endif
    </div>
</form>
