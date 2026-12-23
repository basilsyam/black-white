<x-layout :title="__('f19.errors.session_title')">
    <section class="error-404" aria-labelledby="error-419-title">
        <div class="error-404__card">
            <span class="error-404__code" aria-hidden="true">419</span>
            <h1 id="error-419-title">{{ __('f19.errors.session_title') }}</h1>
            <p class="error-404__message">{{ __('f19.errors.session_body') }}</p>
            <div class="error-404__actions">
                <a href="{{ route('login') }}">{{ __('f19.actions.login') }}</a>
                <a href="{{ route('home') }}">{{ __('f19.actions.home') }}</a>
            </div>
        </div>
    </section>
</x-layout>
