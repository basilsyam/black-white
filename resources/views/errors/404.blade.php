<x-layout :title="__('ui.error_page.not_found_title')">
    <section class="error-404" aria-labelledby="error-404-title">
        <div class="error-404__card">
            <span class="error-404__code" aria-hidden="true">404</span>
            <p class="error-404__eyebrow">{{ __('ui.error_page.eyebrow') }}</p>
            <h1 id="error-404-title">{{ __('ui.error_page.not_found_title') }}</h1>
            <p class="error-404__message">{{ __('ui.error_page.not_found_message') }}</p>
            <div class="error-404__actions">
                <a href="{{ route('home') }}">{{ __('ui.error_page.home') }}</a>
                <a href="{{ route('catalog.index') }}">{{ __('ui.error_page.browse') }}</a>
            </div>
        </div>
    </section>
</x-layout>
