<x-admin-layout>
    <h2>{{ $coupon ? __('coupon.edit') : __('coupon.create') }}</h2>
    <form method="post" action="{{ $coupon ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" class="admin-catalog-form" data-coupon-form>
        @csrf
        @if ($coupon)
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $coupon->version }}">
        @endif

        <label>{{ __('coupon.code') }} <input class="admin-code-input" name="code" dir="ltr" value="{{ old('code', $coupon?->code) }}" placeholder="{{ __('coupon.code_placeholder') }}" required></label>
        @if ($coupon)
            <p class="admin-note admin-form-full" data-coupon-unsaved hidden role="status">{{ __('coupon.unsaved_changes') }}</p>
        @endif
        <label>{{ __('coupon.name') }} <input name="name" value="{{ old('name', $coupon?->name) }}" required></label>
        <details class="admin-seo-details admin-form-full">
            <summary>{{ __('coupon.description_optional') }}</summary>
            <div class="admin-seo-details__body">
                @foreach (['ar', 'en', 'he'] as $loc)
                    <label>{{ __("coupon.description_$loc") }} <textarea name="description_{{ $loc }}">{{ old("description_$loc", $coupon?->{"description_$loc"}) }}</textarea></label>
                @endforeach
            </div>
        </details>

        <label>{{ __('coupon.type') }}
            <select name="type" data-coupon-type>
                @foreach (\App\Models\Coupon::TYPES as $type)
                    <option value="{{ $type }}" @selected(old('type', $coupon?->type ?? 'merchandise') === $type)>{{ __("coupon.types.$type") }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('coupon.audience') }}
            <select name="audience" data-coupon-audience>
                @foreach (\App\Models\Coupon::AUDIENCES as $audience)
                    <option value="{{ $audience }}" @selected(old('audience', $coupon?->audience ?? 'both') === $audience)>{{ __("coupon.audiences.$audience") }}</option>
                @endforeach
            </select>
        </label>

        @foreach (['retail', 'wholesale'] as $audience)
            <fieldset data-coupon-audience-card="{{ $audience }}">
                <legend>{{ __("coupon.audiences.$audience") }}</legend>
                <label>{{ __('coupon.method') }}
                    <select name="{{ $audience }}_method" data-coupon-method="{{ $audience }}">
                        <option value="">—</option>
                        @foreach (\App\Models\Coupon::MERCHANDISE_METHODS as $method)
                            <option value="{{ $method }}" data-method-type="merchandise" @selected(old("{$audience}_method", $coupon?->{"{$audience}_method"}) === $method)>{{ __("coupon.methods.$method") }}</option>
                        @endforeach
                        @foreach (\App\Models\Coupon::DELIVERY_METHODS as $method)
                            <option value="{{ $method }}" data-method-type="delivery" @selected(old("{$audience}_method", $coupon?->{"{$audience}_method"}) === $method)>{{ __("coupon.methods.$method") }}</option>
                        @endforeach
                    </select>
                </label>
                @php
                    $rawVal = $coupon?->{"{$audience}_value"};
                    $formattedVal = ($rawVal !== null && $coupon?->{"{$audience}_method"} !== 'free')
                        ? \App\Support\Money::fromAgorot((int) $rawVal)
                        : '';
                @endphp
                <label data-coupon-value-wrap="{{ $audience }}">{{ __('coupon.value') }} <input name="{{ $audience }}_value" value="{{ old("{$audience}_value", $formattedVal) }}"></label>
            </fieldset>
        @endforeach

        <label>{{ __('coupon.scope') }}
            <select name="scope_type" data-coupon-scope>
                @foreach (\App\Models\Coupon::MERCHANDISE_SCOPES as $scope)
                    <option value="{{ $scope }}" data-scope-type="merchandise" @selected(old('scope_type', $coupon?->scope_type ?? 'all') === $scope)>{{ __("coupon.scopes.$scope") }}</option>
                @endforeach
                @foreach (\App\Models\Coupon::DELIVERY_SCOPES as $scope)
                    @continue($scope === 'all')
                    <option value="{{ $scope }}" data-scope-type="delivery" @selected(old('scope_type', $coupon?->scope_type ?? 'all') === $scope)>{{ __("coupon.scopes.$scope") }}</option>
                @endforeach
            </select>
        </label>
        <fieldset data-coupon-scope-panel="product_types">
            <legend>{{ __('coupon.product_types_label') }}</legend>
            @foreach (\App\Models\Product::TYPES as $type)
                <label><input type="checkbox" name="scope_product_types[]" value="{{ $type }}" @checked(in_array($type, old('scope_product_types', $coupon?->scope_product_types ?? []), true))>{{ __("coupon.product_types.$type") }}</label>
            @endforeach
        </fieldset>
        <fieldset data-coupon-scope-panel="products">
            <legend>{{ __('coupon.products') }}</legend>
            @foreach ($products as $product)
                <label><input type="checkbox" name="product_ids[]" value="{{ $product->id }}" @checked(in_array($product->id, old('product_ids', $coupon?->products->pluck('id')->all() ?? [])))>{{ $product->localized('name') }}</label>
            @endforeach
        </fieldset>
        <fieldset data-coupon-scope-panel="categories">
            <legend>{{ __('coupon.categories') }}</legend>
            @foreach ($categories as $category)
                <label><input type="checkbox" name="category_ids[]" value="{{ $category->id }}" @checked(in_array($category->id, old('category_ids', $coupon?->categories->pluck('id')->all() ?? [])))>{{ $category->localized('name') }}</label>
            @endforeach
        </fieldset>
        <fieldset data-coupon-scope-panel="regions">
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
        <div class="admin-form-actions">
            <button type="submit">{{ __('coupon.save') }}</button>
        </div>
        <div class="admin-note" role="note">
            <span>• {{ __('coupon.fixed_order_help') }}</span>
            <span>• {{ __('coupon.fixed_unit_help') }}</span>
        </div>
    </form>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-coupon-form]');
    if (!form) return;
    const typeEl = form.querySelector('[data-coupon-type]');
    const audienceEl = form.querySelector('[data-coupon-audience]');
    const scopeEl = form.querySelector('[data-coupon-scope]');
    const unsavedNotice = form.querySelector('[data-coupon-unsaved]');
    const showUnsavedNotice = () => { if (unsavedNotice) unsavedNotice.hidden = false; };

    const sync = () => {
        const type = typeEl?.value || 'merchandise';
        const audience = audienceEl?.value || 'both';
        const scope = scopeEl?.value || 'all';

        ['retail', 'wholesale'].forEach((aud) => {
            const card = form.querySelector(`[data-coupon-audience-card="${aud}"]`);
            const active = audience === 'both' || audience === aud;
            if (card) {
                card.hidden = !active;
                card.disabled = !active;
            }
            const methodEl = form.querySelector(`[data-coupon-method="${aud}"]`);
            if (methodEl) {
                [...methodEl.options].forEach((opt) => {
                    if (!opt.value) return;
                    const match = opt.dataset.methodType === type;
                    opt.hidden = !match;
                    opt.disabled = !match;
                });
                if (methodEl.selectedOptions[0]?.disabled) methodEl.value = '';
                const valueWrap = form.querySelector(`[data-coupon-value-wrap="${aud}"]`);
                if (valueWrap) valueWrap.hidden = methodEl.value === 'free';
            }
        });

        if (scopeEl) {
            [...scopeEl.options].forEach((opt) => {
                if (opt.value === 'all') return;
                const match = opt.dataset.scopeType === type;
                opt.hidden = !match;
                opt.disabled = !match;
            });
            if (scopeEl.selectedOptions[0]?.disabled) scopeEl.value = 'all';
        }

        const activeScope = scopeEl?.value || 'all';
        form.querySelectorAll('[data-coupon-scope-panel]').forEach((panel) => {
            const show = panel.dataset.couponScopePanel === activeScope;
            panel.hidden = !show;
            panel.disabled = !show;
        });
    };

    form.addEventListener('change', sync);
    form.addEventListener('input', showUnsavedNotice);
    form.addEventListener('change', showUnsavedNotice);
    sync();
});
</script>
</x-admin-layout>
