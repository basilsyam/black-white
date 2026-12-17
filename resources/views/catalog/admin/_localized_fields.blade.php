@php
    $record = $record ?? null;
@endphp
<fieldset>
    <legend>{{ __('catalog.internal_code') }}</legend>
    <label for="internal_code">{{ __('catalog.internal_code') }}</label>
    <input id="internal_code" name="internal_code" value="{{ old('internal_code', $record?->internal_code) }}" required>

    <label for="sort_order">{{ __('catalog.sort_order') }}</label>
    <input id="sort_order" name="sort_order" type="number" value="{{ old('sort_order', $record?->sort_order ?? 0) }}">
</fieldset>

@foreach (['ar', 'en', 'he'] as $loc)
    <fieldset>
        <legend>{{ strtoupper($loc) }}</legend>
        <label for="name_{{ $loc }}">{{ __("catalog.name_{$loc}") }}</label>
        <input id="name_{{ $loc }}" name="name_{{ $loc }}" value="{{ old("name_{$loc}", $record?->{"name_{$loc}"}) }}" required>

        <label for="slug_{{ $loc }}">{{ __("catalog.slug_{$loc}") }}</label>
        <input id="slug_{{ $loc }}" name="slug_{{ $loc }}" value="{{ old("slug_{$loc}", $record?->{"slug_{$loc}"}) }}" required>

        <label for="description_{{ $loc }}">{{ __("catalog.description_{$loc}") }}</label>
        <textarea id="description_{{ $loc }}" name="description_{{ $loc }}">{{ old("description_{$loc}", $record?->{"description_{$loc}"}) }}</textarea>

        <label for="seo_title_{{ $loc }}">{{ __("catalog.seo_title_{$loc}") }}</label>
        <input id="seo_title_{{ $loc }}" name="seo_title_{{ $loc }}" value="{{ old("seo_title_{$loc}", $record?->{"seo_title_{$loc}"}) }}">

        <label for="seo_description_{{ $loc }}">{{ __("catalog.seo_description_{$loc}") }}</label>
        <textarea id="seo_description_{{ $loc }}" name="seo_description_{{ $loc }}">{{ old("seo_description_{$loc}", $record?->{"seo_description_{$loc}"}) }}</textarea>
    </fieldset>
@endforeach
