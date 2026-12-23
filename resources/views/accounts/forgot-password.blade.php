<x-f15-auth-shell :title="__('f15.forgot.title')" active="forgot">
    <div class="f15-card">
        <header class="f15-header">
            <h1>{{ __('f15.forgot.title') }}</h1>
            <p class="f15-subtitle">{{ __('f15.forgot.description') }}</p>
        </header>

        <div class="f15-recovery-box">
            <a class="f15-btn-primary f15-whatsapp-cta" href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer">
                {{ __('f15.forgot.contact_sales') }}
            </a>
            <p class="f15-hint">{{ __('f15.forgot.security_note') }}</p>
        </div>

        <div class="f15-footer-actions">
            <a class="f15-link-gold" href="{{ route('login') }}">{{ __('f15.forgot.back_to_login') }}</a>
        </div>
    </div>
</x-f15-auth-shell>
