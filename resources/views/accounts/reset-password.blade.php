<x-f15-auth-shell :title="__('f15.recovery.title')" active="forgot">
    <div class="f15-card">
        @if ($valid)
            <header class="f15-header">
                <h1>{{ __('f15.recovery.title') }}</h1>
                <p class="f15-subtitle">{{ __('f15.recovery.subtitle') }}</p>
            </header>

            <form class="f15-form" method="post" action="{{ route('password.reset.store') }}" data-account-form novalidate>
                @csrf

                <div class="f15-field">
                    <label for="f15-reset-password">{{ __('f15.recovery.new_password') }} <span aria-hidden="true">*</span></label>
                    <div class="f15-password-wrap">
                        <input id="f15-reset-password" name="password" type="password" autocomplete="new-password"
                            minlength="12" maxlength="72" data-password-strength-input required>
                        <button type="button" class="f15-eye" data-password-toggle="f15-reset-password"
                            data-show-label="{{ __('f15.login.show_password') }}"
                            data-hide-label="{{ __('f15.login.hide_password') }}"
                            aria-label="{{ __('f15.login.show_password') }}" aria-pressed="false">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                    <div class="f15-strength" data-password-strength
                        data-weak="{{ __('f15.strength.weak') }}"
                        data-fair="{{ __('f15.strength.fair') }}"
                        data-good="{{ __('f15.strength.good') }}"
                        data-strong="{{ __('f15.strength.strong') }}"
                        aria-live="polite">
                        <span class="f15-strength-label">{{ __('f15.strength.label') }} <strong data-strength-text>—</strong></span>
                        <div class="f15-strength-bars" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                    </div>
                    <p class="f15-hint">{{ __('f15.register.password_hint') }}</p>
                    @error('password')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="f15-field">
                    <label for="f15-reset-confirm">{{ __('f15.recovery.confirm_password') }} <span aria-hidden="true">*</span></label>
                    <div class="f15-password-wrap">
                        <input id="f15-reset-confirm" name="password_confirmation" type="password" autocomplete="new-password"
                            minlength="12" maxlength="72" required>
                        <button type="button" class="f15-eye" data-password-toggle="f15-reset-confirm"
                            data-show-label="{{ __('f15.login.show_password') }}"
                            data-hide-label="{{ __('f15.login.hide_password') }}"
                            aria-label="{{ __('f15.login.show_password') }}" aria-pressed="false">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="f15-btn-primary">{{ __('f15.recovery.submit') }}</button>
                <p class="f15-hint">{{ __('f15.recovery.ttl_note') }}</p>
            </form>
        @else
            <header class="f15-header">
                <h1>{{ __('f15.recovery.invalid_title') }}</h1>
                <p class="f15-subtitle">{{ __('f15.recovery.invalid_link') }}</p>
            </header>

            <div class="f15-recovery-box">
                <a class="f15-btn-primary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer">
                    {{ __('f15.forgot.contact_sales') }}
                </a>
                <a class="f15-btn-secondary" href="{{ route('login') }}">{{ __('f15.forgot.back_to_login') }}</a>
            </div>
        @endif
    </div>
</x-f15-auth-shell>
