<x-f16-account-shell :title="__('f16.password.title')" active-tab="password" :partial="$partial ?? false">
    <header class="f16-section-header">
        <h1>{{ __('f16.password.title') }}</h1>
        <p class="f15-subtitle">{{ __('f16.password.subtitle') }}</p>
    </header>

    <section class="f16-box">
        <form class="f15-form" method="post" action="{{ route('account.password.update') }}" data-f16-password-form novalidate>
            @csrf
            @method('PATCH')

            <div class="f15-field">
                <label for="f16-pw-current">{{ __('f16.password.current') }} <span aria-hidden="true">*</span></label>
                <div class="f15-password-wrap">
                    <input id="f16-pw-current" name="current_password" type="password" autocomplete="current-password" required>
                    <button type="button" class="f15-eye" data-password-toggle="f16-pw-current"
                        data-show-label="{{ __('f15.login.show_password') }}"
                        data-hide-label="{{ __('f15.login.hide_password') }}"
                        aria-label="{{ __('f15.login.show_password') }}" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
                @error('current_password')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="f15-field">
                <label for="f16-pw-new">{{ __('f16.password.new') }} <span aria-hidden="true">*</span></label>
                <div class="f15-password-wrap">
                    <input id="f16-pw-new" name="password" type="password" autocomplete="new-password"
                        minlength="12" maxlength="72" data-password-strength-input required>
                    <button type="button" class="f15-eye" data-password-toggle="f16-pw-new"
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
                <label for="f16-pw-confirm">{{ __('f16.password.confirm') }} <span aria-hidden="true">*</span></label>
                <div class="f15-password-wrap">
                    <input id="f16-pw-confirm" name="password_confirmation" type="password" autocomplete="new-password"
                        minlength="12" maxlength="72" required>
                    <button type="button" class="f15-eye" data-password-toggle="f16-pw-confirm"
                        data-show-label="{{ __('f15.login.show_password') }}"
                        data-hide-label="{{ __('f15.login.hide_password') }}"
                        aria-label="{{ __('f15.login.show_password') }}" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <p class="f15-hint">{{ __('f16.password.note') }}</p>
            <button type="submit" class="f15-btn-primary">{{ __('f16.password.submit') }}</button>
        </form>
    </section>
</x-f16-account-shell>
