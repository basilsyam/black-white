@php
    $record = $record ?? null;
    $withDescription = $withDescription ?? false;
@endphp

<div class="admin-catalog-tip" role="note">
    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg>
    <span>{{ $withDescription ? __('catalog.ux.quick_tip') : __('catalog.ux.quick_tip_names_only') }}</span>
</div>

<fieldset class="admin-catalog-meta">
    <legend>{{ __('catalog.ux.basic_settings') }}</legend>
    <div class="admin-catalog-meta__grid">
        <label for="sort_order">
            <span>{{ __('catalog.sort_order') }} <small class="admin-optional">({{ __('catalog.ux.sort_order_hint') }})</small></span>
            <input id="sort_order" name="sort_order" type="number" min="-9999" max="999999" dir="ltr" value="{{ old('sort_order', $record?->sort_order ?? 0) }}">
        </label>
    </div>
</fieldset>

<div class="admin-locale-grid" data-catalog-locales>
    @php
        $hasCustomSeoEn = filled(old('seo_title_en', $record?->seo_title_en))
            || filled(old('seo_description_en', $record?->seo_description_en))
            || $errors->has('seo_title_en')
            || $errors->has('seo_description_en');
    @endphp

    <fieldset class="admin-locale-card admin-locale-card--primary">
        <legend>{{ __('catalog.ux.locale_en_primary') }}</legend>

        <label for="name_en">
            <span>{{ __('catalog.name_en') }}</span>
            <input
                id="name_en"
                name="name_en"
                dir="ltr"
                value="{{ old('name_en', $record?->name_en) }}"
                placeholder="{{ __('catalog.ux.name_placeholder_en') }}"
                data-catalog-name="en"
            >
        </label>

        <label for="slug_en">
            <span>{{ __('catalog.ux.slug_en_label') }} <small class="admin-optional">({{ __('catalog.ux.optional') }})</small></span>
            <input
                id="slug_en"
                name="slug_en"
                dir="ltr"
                value="{{ old('slug_en', $record?->slug_en) }}"
                placeholder="{{ __('catalog.ux.slug_placeholder') }}"
                data-catalog-slug="en"
            >
        </label>

        @if ($withDescription)
            <label for="description_en">
                <span>{{ __('catalog.description_en') }} <small class="admin-optional">({{ __('catalog.ux.optional') }})</small></span>
                <textarea id="description_en" name="description_en" dir="ltr" rows="3">{{ old('description_en', $record?->description_en) }}</textarea>
            </label>
        @endif

        <details class="admin-seo-details" @if($hasCustomSeoEn) open @endif>
            <summary>{{ __('catalog.ux.seo_toggle_en') }}</summary>
            <div class="admin-seo-details__body">
                <label for="seo_title_en">
                    <span>{{ __('catalog.seo_title_en') }}</span>
                    <input id="seo_title_en" name="seo_title_en" dir="ltr" value="{{ old('seo_title_en', $record?->seo_title_en) }}">
                </label>

                <label for="seo_description_en">
                    <span>{{ __('catalog.seo_description_en') }}</span>
                    <textarea id="seo_description_en" name="seo_description_en" dir="ltr" rows="2">{{ old('seo_description_en', $record?->seo_description_en) }}</textarea>
                </label>
            </div>
        </details>
    </fieldset>

    @foreach (['ar', 'he'] as $loc)
        <fieldset class="admin-locale-card admin-locale-card--secondary">
            <legend>{{ __("catalog.ux.locale_{$loc}") }}</legend>
            <p class="admin-locale-card__hint">{{ $withDescription ? __('catalog.ux.translation_only_hint') : __('catalog.ux.name_only_hint') }}</p>

            <label for="name_{{ $loc }}">
                <span>{{ __("catalog.name_{$loc}") }} <small class="admin-optional">({{ __('catalog.ux.optional') }})</small></span>
                <input
                    id="name_{{ $loc }}"
                    name="name_{{ $loc }}"
                    dir="rtl"
                    value="{{ old("name_{$loc}", $record?->{"name_{$loc}"}) }}"
                    placeholder="{{ __("catalog.ux.name_placeholder_{$loc}") }}"
                    data-catalog-name="{{ $loc }}"
                >
            </label>

            @if ($withDescription)
                <label for="description_{{ $loc }}" class="admin-locale-card__grow">
                    <span>{{ __("catalog.description_{$loc}") }} <small class="admin-optional">({{ __('catalog.ux.optional') }})</small></span>
                    <textarea id="description_{{ $loc }}" name="description_{{ $loc }}" dir="rtl" rows="3">{{ old("description_{$loc}", $record?->{"description_{$loc}"}) }}</textarea>
                </label>
            @endif

        </fieldset>
    @endforeach
</div>
