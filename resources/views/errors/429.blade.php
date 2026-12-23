<x-layout :title="__('f19.errors.throttle_title')">
    <section class="error-404" aria-labelledby="error-429-title">
        <div class="error-404__card">
            <span class="error-404__code" aria-hidden="true">429</span>
            <h1 id="error-429-title">{{ __('f19.errors.throttle_title') }}</h1>
            <p class="error-404__message">{{ __('f19.errors.throttle_body') }}</p>
            <div class="error-404__actions">
                <a href="{{ route('home') }}">{{ __('f19.actions.home') }}</a>
            </div>
        </div>
    </section>
</x-layout>
