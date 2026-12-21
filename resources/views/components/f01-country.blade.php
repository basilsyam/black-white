<div class="f01-list">
    <span aria-current="true"><x-f01-icon name="globe" /><x-country-flag />{{ __('storefront.palestine') }} <span aria-hidden="true">✓</span></span>
    @php($egypt = config('services.egypt_storefront.url'))
    @if(is_string($egypt) && filter_var($egypt, FILTER_VALIDATE_URL) && in_array(parse_url($egypt, PHP_URL_SCHEME), ['https', 'http'], true))
        <a href="{{ $egypt }}" rel="noreferrer"><x-f01-icon name="globe" /><x-country-flag country="EG" />{{ __('storefront.egypt') }} <span aria-hidden="true">↗</span></a>
    @else
        <span aria-disabled="true"><x-f01-icon name="globe" /><x-country-flag country="EG" />{{ __('storefront.egypt') }} — {{ __('f01.unavailable') }}</span>
    @endif
</div>
