<x-admin-layout>
    <h2>{{ $banner ? __('catalog.edit') : __('catalog.create') }} — {{ __('media.banners') }}</h2>
    <form method="post" action="{{ $banner ? route('admin.banners.update', $banner) : route('admin.banners.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($banner) @method('PATCH') @endif

        <label for="desktop_image">{{ __('media.desktop_image') }}</label>
        <input id="desktop_image" type="file" name="desktop_image" accept="image/jpeg,image/png,image/webp" @if (! $banner) required @endif>

        <label for="mobile_image">{{ __('media.mobile_image') }}</label>
        <input id="mobile_image" type="file" name="mobile_image" accept="image/jpeg,image/png,image/webp">

        @foreach (['ar', 'en', 'he'] as $loc)
            <fieldset>
                <legend>{{ strtoupper($loc) }}</legend>
                <input name="title_{{ $loc }}" value="{{ old("title_{$loc}", $banner?->{"title_{$loc}"}) }}" placeholder="{{ __('ui.common.title') }} ({{ $loc }})">
                <textarea name="description_{{ $loc }}" placeholder="{{ __('ui.common.description') }} ({{ $loc }})">{{ old("description_{$loc}", $banner?->{"description_{$loc}"}) }}</textarea>
                <input name="button_text_{{ $loc }}" value="{{ old("button_text_{$loc}", $banner?->{"button_text_{$loc}"}) }}" placeholder="{{ __('ui.common.button') }} ({{ $loc }})">
            </fieldset>
        @endforeach

        <label for="destination_type">{{ __('media.destination_type') }}</label>
        <select id="destination_type" name="destination_type">
            @foreach (\App\Models\Banner::DESTINATION_TYPES as $type)
                <option value="{{ $type }}" @selected(old('destination_type', $banner?->destination_type ?? 'none') === $type)>{{ $type }}</option>
            @endforeach
        </select>

        <label for="destination_value">{{ __('media.destination_value') }}</label>
        <input id="destination_value" name="destination_value" value="{{ old('destination_value', $banner?->destination_value) }}">

        <label for="sort_order">{{ __('catalog.sort_order') }}</label>
        <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', $banner?->sort_order ?? 0) }}">

        <label for="starts_at">{{ __('media.starts_at') }}</label>
        <input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at', $banner?->starts_at?->format('Y-m-d\TH:i')) }}">

        <label for="ends_at">{{ __('media.ends_at') }}</label>
        <input id="ends_at" type="datetime-local" name="ends_at" value="{{ old('ends_at', $banner?->ends_at?->format('Y-m-d\TH:i')) }}">

        <label>
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $banner?->is_active ?? true))>
            {{ __('catalog.is_active') }}
        </label>

        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
