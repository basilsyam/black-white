<x-layout :title="__('f19.errors.forbidden_title')">
    <section class="error-404" aria-labelledby="error-403-title">
        <div class="error-404__card">
            <span class="error-404__code" aria-hidden="true">403</span>
            <h1 id="error-403-title">{{ __('f19.errors.forbidden_title') }}</h1>
            <p class="error-404__message">{{ __('f19.errors.forbidden_body') }}</p>
            <div class="error-404__actions">
                <a href="{{ route('home') }}">{{ __('f19.actions.home') }}</a>
                <a href="{{ route('catalog.index') }}">{{ __('f19.actions.browse') }}</a>
            </div>
        </div>
    </section>
</x-layout>
