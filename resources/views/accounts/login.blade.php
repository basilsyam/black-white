<x-f15-auth-shell :title="__('f15.login.title')" active="login">
    <div class="f15-card">
        <header class="f15-header">
            <h1>{{ __('f15.login.title') }}</h1>
            <p class="f15-subtitle">{{ __('f15.login.subtitle') }}</p>
        </header>

        <form class="f15-form" method="post" action="{{ route('login.store') }}" data-account-form novalidate>
            @csrf
            @if (request()->filled('intended'))
                <input type="hidden" name="intended" value="{{ request()->query('intended') }}">
            @endif

            <div class="f15-field">
                <label for="f15-login-id">{{ __('f15.login.identifier_label') }}</label>
                <input id="f15-login-id" name="username" type="text" autocomplete="username" dir="ltr"
                    placeholder="{{ __('f15.login.identifier_placeholder') }}"
                    value="{{ old('username') }}" @error('username') aria-invalid="true" autofocus @enderror required>
                @error('username')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="f15-field">
                <label for="f15-login-password">{{ __('f15.login.password_label') }}</label>
                <div class="f15-password-wrap">
                    <input id="f15-login-password" name="password" type="password" autocomplete="current-password" @error('password') aria-invalid="true" autofocus @enderror required>
                    <button type="button" class="f15-eye" data-password-toggle="f15-login-password"
                        data-show-label="{{ __('f15.login.show_password') }}"
                        data-hide-label="{{ __('f15.login.hide_password') }}"
                        aria-label="{{ __('f15.login.show_password') }}" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
                @error('password')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="f15-row-between">
                <label class="f15-checkbox">
                    <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                    <span>{{ __('f15.login.remember') }}</span>
                </label>
                <a class="f15-link-gold" href="{{ route('password.forgot') }}">{{ __('f15.login.forgot_link') }}</a>
            </div>

            <button type="submit" class="f15-btn-primary">{{ __('f15.login.submit') }}</button>
        </form>

        <div class="f15-footer-actions">
            <p class="f15-muted">{{ __('f15.login.no_account') }}</p>
            <a class="f15-btn-secondary" href="{{ route('register') }}">{{ __('f15.login.create_account') }}</a>
            <a class="f15-link-subtle" href="{{ route('merchant.register') }}">{{ __('accounts.register') }}</a>
        </div>
    </div>
</x-f15-auth-shell>
