<x-admin-layout>
    <h2>{{ $product ? __('catalog.edit') : __('catalog.create') }} — {{ __('catalog.products') }}</h2>
    <div data-async-product-status data-pending="{{ __('accounts.loading') }}" role="status" aria-live="polite" hidden></div>
    <form method="post" action="{{ $product ? route('admin.products.update', $product) : route('admin.products.store') }}" data-async-product-form @if (! $product) data-creating @endif data-image-url-template="{{ route('admin.products.images.store', ['product' => '__PRODUCT__']) }}">
        @csrf
        @if ($product)
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $product->version }}">
        @endif

        <label for="product_type">{{ __('catalog.product_type') }}</label>
        <select id="product_type" name="product_type" required data-product-type>
            @foreach (\App\Models\Product::TYPES as $type)
                <option value="{{ $type }}" @selected(old('product_type', $product?->product_type ?? 'perfume') === $type)>
                    {{ __("catalog.types.{$type}") }}
                </option>
            @endforeach
        </select>

        @php
            $defaultPublicationStatus = auth()->user()?->can('catalog.publish') ? 'published' : 'draft';
            $selectedPublicationStatus = old('publication_status', $product?->publication_status ?? $defaultPublicationStatus);
        @endphp
        <label for="publication_status">{{ __('catalog.publication_status') }}</label>
        <select id="publication_status" name="publication_status" data-publication-status>
            @can('catalog.publish')
                <option value="published" @selected($selectedPublicationStatus === 'published')>{{ __('catalog.statuses.published') }}</option>
            @endcan
            <option value="draft" @selected($selectedPublicationStatus === 'draft')>{{ __('catalog.statuses.draft') }}</option>
            @can('catalog.publish')
                <option value="scheduled" @selected($selectedPublicationStatus === 'scheduled')>{{ __('catalog.statuses.scheduled') }}</option>
            @endcan
        </select>

        <div data-published-at-wrap @if($selectedPublicationStatus !== 'scheduled') hidden @endif>
            <label for="published_at">{{ __('catalog.published_at') }}</label>
            <input id="published_at" name="published_at" type="datetime-local" value="{{ old('published_at', $product?->published_at?->format('Y-m-d\TH:i')) }}">
        </div>

        <label for="brand_id">{{ __('catalog.brand') }}</label>
        <select id="brand_id" name="brand_id">
            <option value="">—</option>
            @foreach ($brands as $brand)
                <option value="{{ $brand->id }}" @selected(old('brand_id', $product?->brand_id) == $brand->id)>
                    {{ $brand->localized('name') }}
                </option>
            @endforeach
        </select>

        <fieldset>
            <legend>{{ __('catalog.categories') }}</legend>
            @php
                $selectedCategories = collect(old('category_ids', $product?->categories->pluck('id')->all() ?? []));
            @endphp
            @foreach ($categories as $category)
                <label>
                    <input type="checkbox" name="category_ids[]" value="{{ $category->id }}" @checked($selectedCategories->contains($category->id))>
                    {{ $category->localized('name') }}
                </label>
            @endforeach
        </fieldset>

        @include('catalog.admin._localized_fields', ['record' => $product, 'withDescription' => true])
        <p class="admin-catalog-tip">{{ __('catalog.ux.product_image_after_save') }}</p>
        <details class="admin-advanced-details" hidden>
            <summary>{{ __('catalog.ux.advanced_product_fields') }}</summary>
        @foreach (['ar', 'en', 'he'] as $locale)
            <label>{{ __('f11.additional_info') }} ({{ strtoupper($locale) }}) <textarea name="additional_info_{{ $locale }}" maxlength="5000">{{ old('additional_info_'.$locale, $product?->{'additional_info_'.$locale}) }}</textarea></label>
        @endforeach

        <fieldset>
            <legend>{{ __('catalog.specifications') }}</legend>
            @foreach (\App\Models\Product::SPECIFICATION_FIELDS as $type => $fields)
                <div data-spec-group="{{ $type }}">
                    <h4>{{ __("catalog.types.{$type}") }}</h4>
                    @foreach ($fields as $field)
                        <label for="spec_{{ $field }}">{{ __("catalog.spec_labels.{$field}") }}</label>
                        <input id="spec_{{ $field }}" name="specifications[{{ $field }}]" value="{{ old("specifications.{$field}", $product?->specifications[$field] ?? '') }}">
                    @endforeach
                </div>
            @endforeach
        </fieldset>

        <fieldset>
            <legend>{{ __('catalog.stock_display_mode') }}</legend>
            <select name="stock_display_mode">
                @foreach (\App\Models\Product::STOCK_DISPLAY_MODES as $mode)
                    <option value="{{ $mode }}" @selected(old('stock_display_mode', $product?->stock_display_mode ?? 'available_label') === $mode)>
                        {{ __("catalog.display_modes.{$mode}") }}
                    </option>
                @endforeach
            </select>
            <label for="stock_display_quantity">{{ __('catalog.stock_display_quantity') }}</label>
            <input id="stock_display_quantity" name="stock_display_quantity" type="number" min="0" value="{{ old('stock_display_quantity', $product?->stock_display_quantity) }}">
        </fieldset>

        <fieldset>
            <label><input type="checkbox" name="is_coming_soon" value="1" @checked(old('is_coming_soon', $product?->is_coming_soon))> {{ __('catalog.is_coming_soon') }}</label>
            <label><input type="checkbox" name="hide_when_sold_out" value="1" @checked(old('hide_when_sold_out', $product?->hide_when_sold_out))> {{ __('catalog.hide_when_sold_out') }}</label>
            <label><input type="checkbox" name="allow_sold_out_page" value="1" @checked(old('allow_sold_out_page', $product?->allow_sold_out_page ?? true))> {{ __('catalog.allow_sold_out_page') }}</label>
            <label><input type="checkbox" name="is_new_arrival" value="1" @checked(old('is_new_arrival', $product?->is_new_arrival))> {{ __('catalog.is_new_arrival') }}</label>
            <label for="new_arrival_until">{{ __('catalog.new_arrival_until') }}</label>
            <input id="new_arrival_until" name="new_arrival_until" type="datetime-local" value="{{ old('new_arrival_until', $product?->new_arrival_until?->format('Y-m-d\TH:i')) }}">
            <label><input type="checkbox" name="is_best_seller" value="1" @checked(old('is_best_seller', $product?->is_best_seller))> {{ __('catalog.is_best_seller') }}</label>
            <input type="hidden" name="is_original" value="0">
            <label><input type="checkbox" name="is_original" value="1" @checked(old('is_original', $product?->is_original))> {{ __('f11.original') }}</label>
            <label><input type="checkbox" name="is_featured_home" value="1" @checked(old('is_featured_home', $product?->is_featured_home))> {{ __('f03.featured_admin') }}</label>
            @can('settings.manage_home_picks')
                <input type="hidden" name="picks_field_present" value="1">
                <label><input type="checkbox" name="add_to_picks" value="1" @checked(old('add_to_picks', $inPicks ?? false))> {{ __('f08.picks.add_checkbox') }}</label>
                <small class="admin-note admin-note--inline">{{ __('f08.picks.add_hint') }}</small>
            @endcan
            <label for="sort_order">{{ __('catalog.sort_order') }}</label>
            <input id="sort_order" type="number" name="sort_order" min="-9999" max="999999" value="{{ old('sort_order', $product?->sort_order ?? 0) }}">
        </fieldset>

        </details>
        @if (! $product)
            <fieldset data-variant-builder>
                <legend>{{ __('catalog.variants') }}</legend>
                <p class="admin-catalog-tip" data-variant-help>أضف كل حجم للعطر. لكل حجم سعر تجزئة وسعر جملة مستقلان.</p>
                <div data-variant-rows>
                    @php $oldVariants = old('variants', [['sku'=>'','label_ar'=>'','label_en'=>'','label_he'=>'','retail_price'=>'','wholesale_price'=>'','stock_quantity'=>'']]); @endphp
                    @foreach ($oldVariants as $i => $variant)
                        <div class="admin-variant-row" data-variant-row>
                            <label><span data-variant-label>الحجم (مل)</span> <input name="variants[{{ $i }}][label_ar]" value="{{ $variant['label_ar'] ?? '' }}" required placeholder="مثال: 50 مل" data-variant-input></label>
                            <input type="hidden" name="variants[{{ $i }}][label_en]" value="{{ $variant['label_en'] ?? ($variant['label_ar'] ?? '') }}">
                            <input type="hidden" name="variants[{{ $i }}][label_he]" value="{{ $variant['label_he'] ?? ($variant['label_ar'] ?? '') }}">
                            <input type="hidden" name="variants[{{ $i }}][sku]" value="{{ $variant['sku'] ?? '' }}">
                            <label>سعر التجزئة (₪) <input type="number" min="0" step="0.01" name="variants[{{ $i }}][retail_price]" value="{{ $variant['retail_price'] ?? '' }}" required></label>
                            <label>سعر الجملة (₪) <input type="number" min="0" step="0.01" name="variants[{{ $i }}][wholesale_price]" value="{{ $variant['wholesale_price'] ?? '' }}" required></label>
                            <label>الكمية <input type="number" min="0" step="1" name="variants[{{ $i }}][stock_quantity]" value="{{ $variant['stock_quantity'] ?? '' }}" required></label>
                            <input type="hidden" name="variants[{{ $i }}][is_active]" value="1">
                            <button type="button" data-remove-variant>حذف</button>
                        </div>
                    @endforeach
                </div>
                <button type="button" data-add-variant>إضافة حجم آخر</button>
            </fieldset>
        @endif

        <details class="admin-advanced-details">
            <summary>{{ __('catalog.ux.advanced_product_fields') }}</summary>
        @if(! $product)
            <input type="hidden" name="creation_command" value="{{ old('creation_command', (string) \Illuminate\Support\Str::uuid()) }}">
            @can('promotions.manage_discounts')
                <label><input type="checkbox" name="add_offer" value="1" data-new-product-offer>{{ __('f07.add_offer') }}</label>
                <fieldset data-initial-offer hidden disabled>
                    <label>{{ __('catalog.variants') }}<select name="initial_offer[variant_selection]" data-draft-variant-selection><option value="all">{{ __('f07.all_variants') }}</option><option value="selected">{{ __('f07.selected_variants') }}</option></select></label>
                    <div data-draft-variants hidden></div>
                    <button type="button" data-initial-offer-preview data-url="{{ route('admin.products.offer_preview') }}" data-error="{{ __('ui.common.error') }}">{{ __('f07.preview') }}</button>
                    <div data-initial-offer-preview-result role="status" aria-live="polite"></div>
                    @include('catalog.admin.offers.audiences', ['offer' => null, 'fieldPrefix' => 'initial_offer[', 'fieldSuffix' => ']'])
                    <label>{{ __('f07.placement') }}<select name="initial_offer[placement]"><option value="offers_only">{{ __('f07.offers_only') }}</option><option value="home_and_offers">{{ __('f07.home_and_offers') }}</option></select></label>
                    <label>{{ __('ui.common.status') }}<select name="initial_offer[status]"><option value="draft">{{ __('f07.draft') }}</option>@can('catalog.publish')<option value="active">{{ __('f07.active') }}</option>@endcan</select></label>
                </fieldset>
            @endcan
        @endif
        </details>
        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
    @can('catalog.manage_media')
        <section
            class="admin-inline-image-upload"
            data-inline-image-upload
            data-upload-error="{{ __('catalog.ux.retry_images') }}"
            data-success-text="{{ __('media.uploaded') }}"
            data-saved-prompt="{{ __('catalog.ux.product_saved_upload_images') }}"
            data-max-error="{{ __('catalog.ux.max_images_error') }}"
            hidden
        >
            <h3>{{ __('media.product_images') }}</h3>
            <p class="admin-catalog-tip">{{ __('catalog.ux.max_images_hint') }}</p>
            <form method="post" enctype="multipart/form-data" data-inline-image-form>
                @csrf
                <input type="hidden" name="upload_command" value="{{ (string) \Illuminate\Support\Str::uuid() }}" data-upload-command>
                <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required data-max-files="3">
                <label>{{ __('ui.common.alt') }} (AR) <input name="alt_ar"></label>
                <label>{{ __('ui.common.alt') }} (EN) <input name="alt_en"></label>
                <label>{{ __('ui.common.alt') }} (HE) <input name="alt_he"></label>
                <button type="submit">{{ __('media.upload_images') }}</button>
            </form>
            <p data-inline-image-status data-pending="{{ __('f01.loading') }}" role="status" aria-live="polite" hidden></p>
            <div class="promo-actions" data-inline-post-actions>
                <a class="promo-btn promo-btn-primary" href="#" data-product-preview-link>{{ __('catalog.ux.preview_product') }}</a>
                <a class="promo-btn" href="{{ route('admin.products.create') }}" data-product-add-another>{{ __('catalog.ux.add_new_product') }}</a>
            </div>
        </section>
    @endcan
<script>
document.addEventListener('DOMContentLoaded', () => {
    const pubStatus = document.querySelector('[data-publication-status]');
    const pubAtWrap = document.querySelector('[data-published-at-wrap]');
    if (pubStatus && pubAtWrap) {
        const syncPubAt = () => { pubAtWrap.hidden = pubStatus.value !== 'scheduled'; };
        pubStatus.addEventListener('change', syncPubAt);
        syncPubAt();
    }
    const rows = document.querySelector('[data-variant-rows]');
    const add = document.querySelector('[data-add-variant]');
    const type = document.querySelector('[data-product-type]');
    if (!rows || !add) return;
    const template = (i) => `<div class="admin-variant-row" data-variant-row>
        <label><span data-variant-label>الحجم (مل)</span> <input name="variants[${i}][label_ar]" required placeholder="مثال: 100 مل" data-variant-input></label>
        <input type="hidden" name="variants[${i}][label_en]">
        <input type="hidden" name="variants[${i}][label_he]">
        <input type="hidden" name="variants[${i}][sku]">
        <label>سعر التجزئة (₪) <input type="number" min="0" step="0.01" name="variants[${i}][retail_price]" required></label>
        <label>سعر الجملة (₪) <input type="number" min="0" step="0.01" name="variants[${i}][wholesale_price]" required></label>
        <label>الكمية <input type="number" min="0" step="1" name="variants[${i}][stock_quantity]" required></label>
        <input type="hidden" name="variants[${i}][is_active]" value="1">
        <button type="button" data-remove-variant>حذف</button>
    </div>`;
    add.addEventListener('click', () => { rows.insertAdjacentHTML('beforeend', template(rows.querySelectorAll('[data-variant-row]').length)); });
    const updateType = () => {
        const isBakhoor = type?.value === 'bakhoor';
        const isBox = type?.value === 'gift_box';
        const label = isBakhoor ? 'الوزن (غرام)' : isBox ? 'الحجم' : 'الحجم (مل)';
        const placeholder = isBakhoor ? 'مثال: 250 غرام' : isBox ? 'مثال: صغير' : 'مثال: 50 مل';
        document.querySelectorAll('[data-variant-label]').forEach(el => el.textContent = label);
        document.querySelectorAll('[data-variant-input]').forEach(el => el.placeholder = placeholder);
        const help = document.querySelector('[data-variant-help]');
        if (help) help.textContent = isBakhoor ? 'أضف أوزان البخور بالغرام.' : isBox ? 'أضف أحجام البوكس: صغير، وسط أو كبير.' : 'أضف كل حجم للعطر مثل 50 مل و100 مل.';
    };
    type?.addEventListener('change', updateType);
    updateType();
    rows.addEventListener('click', (e) => { if (e.target.matches('[data-remove-variant]') && rows.querySelectorAll('[data-variant-row]').length > 1) e.target.closest('[data-variant-row]').remove(); });
    rows.addEventListener('input', (e) => {
        if (e.target.name?.match(/label_ar\]$/)) {
            const row = e.target.closest('[data-variant-row]');
            row.querySelector('[name$="[label_en]"]').value = e.target.value;
            row.querySelector('[name$="[label_he]"]').value = e.target.value;
        }
    });
});
</script>
</x-admin-layout>
