<x-f15-auth-shell :title="__('f15.register.title')" active="register">
    <div class="f15-card">
        <header class="f15-header">
            <h1>{{ __('f15.register.title') }}</h1>
            <p class="f15-subtitle">{{ __('f15.register.subtitle') }}</p>
        </header>

        <form class="f15-form" method="post" action="{{ route('register.store') }}" data-account-form novalidate>
            @csrf
            @if (request()->filled('intended'))
                <input type="hidden" name="intended" value="{{ request()->query('intended') }}">
            @endif

            <div class="f15-field">
                <label for="f15-reg-name">{{ __('f15.register.full_name') }} <span aria-hidden="true">*</span></label>
                <input id="f15-reg-name" name="name" type="text" maxlength="100" autocomplete="name"
                    placeholder="{{ __('f15.register.full_name_placeholder') }}"
                    value="{{ old('name') }}" required>
                @error('name')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="f15-field">
                <x-phone-field :label="__('f15.register.phone')" :required="true" />
                @error('phone')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="f15-field">
                <label for="f15-reg-email">{{ __('f15.register.email') }} <span aria-hidden="true">*</span></label>
                <input id="f15-reg-email" name="email" type="email" maxlength="254" autocomplete="email" dir="ltr"
                    placeholder="{{ __('f15.register.email_placeholder') }}"
                    value="{{ old('email') }}" required>
                @error('email')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="f15-field">
                <label for="f15-reg-password">{{ __('f15.register.password') }} <span aria-hidden="true">*</span></label>
                <div class="f15-password-wrap">
                    <input id="f15-reg-password" name="password" type="password" autocomplete="new-password"
                        minlength="12" maxlength="72" data-password-strength-input required>
                    <button type="button" class="f15-eye" data-password-toggle="f15-reg-password"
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
                <label for="f15-reg-password-confirm">{{ __('f15.register.password_confirmation') }} <span aria-hidden="true">*</span></label>
                <div class="f15-password-wrap">
                    <input id="f15-reg-password-confirm" name="password_confirmation" type="password" autocomplete="new-password"
                        minlength="12" maxlength="72" required>
                    <button type="button" class="f15-eye" data-password-toggle="f15-reg-password-confirm"
                        data-show-label="{{ __('f15.login.show_password') }}"
                        data-hide-label="{{ __('f15.login.hide_password') }}"
                        aria-label="{{ __('f15.login.show_password') }}" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="f15-field">
                <label class="f15-checkbox f15-terms-check">
                    <input type="checkbox" name="terms_accepted" value="1" required>
                    <span>
                        {{ __('f15.register.terms_prefix') }}
                        <a href="{{ route('info.terms') }}" target="_blank" rel="noopener noreferrer">{{ __('info.terms.title') }}</a>
                        {{ __('f15.register.terms_and') }}
                        <a href="{{ route('info.privacy') }}" target="_blank" rel="noopener noreferrer">{{ __('info.privacy.title') }}</a>.
                    </span>
                </label>
                @error('terms_accepted')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="f15-btn-primary">{{ __('f15.register.submit') }}</button>
        </form>

        <div class="f15-footer-actions">
            <p class="f15-muted">{{ __('f15.register.have_account') }}</p>
            <a class="f15-btn-secondary" href="{{ route('login') }}">{{ __('f15.login.title') }}</a>
        </div>
    </div>
</x-f15-auth-shell>
