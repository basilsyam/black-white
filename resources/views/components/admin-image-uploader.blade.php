@props(['action', 'variants' => null, 'showAlts' => false])
<form method="post" action="{{ $action }}" enctype="multipart/form-data" data-bw-uploader data-no-pending class="bw-uploader">
    @csrf
    <input type="hidden" name="upload_command" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <div class="bw-uploader__drop" data-drop-zone>
        <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple data-uploader-input>
        <div class="bw-uploader__previews" data-uploader-previews hidden></div>
    </div>
    <div class="bw-uploader__controls">
        @if($variants && $variants->isNotEmpty())
            <label class="bw-uploader__field">
                <span>{{ __('catalog.variants') }}</span>
                <select name="variant_id">
                    <option value="">{{ __('cu04.all') }}</option>
                    @foreach ($variants as $variant)
                        <option value="{{ $variant->id }}">{{ $variant->localized('label') }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if($showAlts)
            <input name="alt_ar" placeholder="{{ __('ui.common.alt') }} (AR)">
            <input name="alt_en" placeholder="{{ __('ui.common.alt') }} (EN)">
            <input name="alt_he" placeholder="{{ __('ui.common.alt') }} (HE)">
        @endif
        <button type="submit" class="promo-btn promo-btn-primary" data-uploader-submit>{{ __('media.upload_images') }}</button>
    </div>
    <div role="status" aria-live="polite" class="bw-alert" data-uploader-status hidden></div>
</form>
