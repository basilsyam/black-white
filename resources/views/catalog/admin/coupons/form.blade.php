<x-admin-layout>
    <h2>{{ $coupon ? __('coupon.edit') : __('coupon.create') }}</h2>
    <form method="post" action="{{ $coupon ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}">
        @csrf
        @if ($coupon)
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $coupon->version }}">
        @endif

        <label>{{ __('coupon.code') }} <input name="code" value="{{ old('code', $coupon?->code) }}" required></label>
        <label>{{ __('coupon.name') }} <input name="name" value="{{ old('name', $coupon?->name) }}" required></label>
        @foreach (['ar', 'en', 'he'] as $loc)
            <label>{{ __("coupon.description_$loc") }} <textarea name="description_{{ $loc }}">{{ old("description_$loc", $coupon?->{"description_$loc"}) }}</textarea></label>
        @endforeach

        <label>{{ __('coupon.type') }}
            <select name="type">
                @foreach (\App\Models\Coupon::TYPES as $type)
                    <option value="{{ $type }}" @selected(old('type', $coupon?->type ?? 'merchandise') === $type)>{{ __("coupon.types.$type") }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('coupon.audience') }}
            <select name="audience">
                @foreach (\App\Models\Coupon::AUDIENCES as $audience)
                    <option value="{{ $audience }}" @selected(old('audience', $coupon?->audience ?? 'both') === $audience)>{{ __("coupon.audiences.$audience") }}</option>
                @endforeach
            </select>
        </label>

        @foreach (['retail', 'wholesale'] as $audience)
            <fieldset>
                <legend>{{ __("coupon.audiences.$audience") }}</legend>
                <label>{{ __('coupon.method') }}
                    <select name="{{ $audience }}_method">
                        <option value="">—</option>
                        @foreach (array_merge(\App\Models\Coupon::MERCHANDISE_METHODS, \App\Models\Coupon::DELIVERY_METHODS) as $method)
                            <option value="{{ $method }}" @selected(old("{$audience}_method", $coupon?->{"{$audience}_method"}) === $method)>{{ __("coupon.methods.$method") }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('coupon.value') }} <input name="{{ $audience }}_value" value="{{ old("{$audience}_value", $coupon?->{"{$audience}_value"}) }}"></label>
            </fieldset>
        @endforeach

        <label>{{ __('coupon.scope') }}
            <select name="scope_type">
                @foreach (array_merge(\App\Models\Coupon::MERCHANDISE_SCOPES, \App\Models\Coupon::DELIVERY_SCOPES) as $scope)
                    <option value="{{ $scope }}" @selected(old('scope_type', $coupon?->scope_type ?? 'all') === $scope)>{{ __("coupon.scopes.$scope") }}</option>
                @endforeach
            </select>
        </label>
        <fieldset>
            <legend>{{ __('coupon.product_types') }}</legend>
            @foreach (\App\Models\Product::TYPES as $type)
                <label><input type="checkbox" name="scope_product_types[]" value="{{ $type }}" @checked(in_array($type, old('scope_product_types', $coupon?->scope_product_types ?? []), true))>{{ __("coupon.product_types.$type") }}</label>
            @endforeach
        </fieldset>
        <fieldset>
            <legend>{{ __('coupon.products') }}</legend>
            @foreach ($products as $product)
                <label><input type="checkbox" name="product_ids[]" value="{{ $product->id }}" @checked(in_array($product->id, old('product_ids', $coupon?->products->pluck('id')->all() ?? [])))>{{ $product->localized('name') }}</label>
            @endforeach
        </fieldset>
        <fieldset>
            <legend>{{ __('coupon.categories') }}</legend>
            @foreach ($categories as $category)
                <label><input type="checkbox" name="category_ids[]" value="{{ $category->id }}" @checked(in_array($category->id, old('category_ids', $coupon?->categories->pluck('id')->all() ?? [])))>{{ $category->localized('name') }}</label>
            @endforeach
        </fieldset>
        <fieldset>
            <legend>{{ __('coupon.delivery_regions') }}</legend>
            @foreach (config('coupons.delivery_regions', []) as $region => $fee)
                <label><input type="checkbox" name="region_ids[]" value="{{ $region }}" @checked(in_array($region, old('region_ids', $coupon?->scope_regions ?? []), true))>{{ __("coupon.regions.$region") }}</label>
            @endforeach
        </fieldset>

        <label>{{ __('coupon.starts_at') }} <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $coupon?->starts_at?->format('Y-m-d\TH:i')) }}"></label>
        <label>{{ __('coupon.ends_at') }} <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $coupon?->ends_at?->format('Y-m-d\TH:i')) }}"></label>
        <label>{{ __('coupon.max_uses') }} <input type="number" min="1" name="max_uses" value="{{ old('max_uses', $coupon?->max_uses) }}"></label>
        <label>{{ __('coupon.per_phone_limit') }} <input type="number" min="1" name="per_phone_limit" value="{{ old('per_phone_limit', $coupon?->per_phone_limit) }}"></label>
        <label>{{ __('coupon.minimum_merchandise_amount') }} <input name="minimum_merchandise_amount" value="{{ old('minimum_merchandise_amount', $coupon?->minimum_merchandise_agorot ? \App\Support\Money::fromAgorot($coupon->minimum_merchandise_agorot) : '') }}"></label>
        <label>{{ __('coupon.status') }}
            <select name="status">
                @foreach (['active', 'inactive'] as $status)
                    <option value="{{ $status }}" @selected(old('status', $coupon?->status ?? 'active') === $status)>{{ __("coupon.statuses.$status") }}</option>
                @endforeach
            </select>
        </label>
        <p>{{ __('coupon.fixed_order_help') }}</p>
        <p>{{ __('coupon.fixed_unit_help') }}</p>
        <button>{{ __('coupon.save') }}</button>
    </form>
</x-admin-layout>
