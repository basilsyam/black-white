<x-admin-layout>
    <h2>{{ $product ? __('catalog.edit') : __('catalog.create') }} — {{ __('catalog.products') }}</h2>
    <form method="post" action="{{ $product ? route('admin.products.update', $product) : route('admin.products.store') }}">
        @csrf
        @if ($product)
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $product->version }}">
        @endif

        <label for="product_type">{{ __('catalog.product_type') }}</label>
        <select id="product_type" name="product_type" required>
            @foreach (\App\Models\Product::TYPES as $type)
                <option value="{{ $type }}" @selected(old('product_type', $product?->product_type ?? 'perfume') === $type)>
                    {{ __("catalog.types.{$type}") }}
                </option>
            @endforeach
        </select>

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

        @include('catalog.admin._localized_fields', ['record' => $product])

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
        </fieldset>

        @if (! $product)
            <fieldset>
                <legend>{{ __('catalog.variants') }}</legend>
                <label for="v0_sku">{{ __('catalog.sku') }}</label>
                <input id="v0_sku" name="variants[0][sku]" value="{{ old('variants.0.sku') }}" required>
                <label for="v0_label_ar">{{ __('catalog.label_ar') }}</label>
                <input id="v0_label_ar" name="variants[0][label_ar]" value="{{ old('variants.0.label_ar') }}" required>
                <label for="v0_label_en">{{ __('catalog.label_en') }}</label>
                <input id="v0_label_en" name="variants[0][label_en]" value="{{ old('variants.0.label_en') }}" required>
                <label for="v0_label_he">{{ __('catalog.label_he') }}</label>
                <input id="v0_label_he" name="variants[0][label_he]" value="{{ old('variants.0.label_he') }}" required>
                <label for="v0_retail">{{ __('catalog.retail_price') }}</label>
                <input id="v0_retail" name="variants[0][retail_price]" value="{{ old('variants.0.retail_price') }}" required>
                <label for="v0_wholesale">{{ __('catalog.wholesale_price') }}</label>
                <input id="v0_wholesale" name="variants[0][wholesale_price]" value="{{ old('variants.0.wholesale_price') }}" required>
                <input type="hidden" name="variants[0][is_active]" value="1">
            </fieldset>
        @endif

        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
