@extends('staff.auth.layout', ['title' => __('staff_auth.totp.settings_title')])
@section('content')
    <h1 class="sa-title">{{ __('staff_auth.totp.settings_title') }}</h1>
    @if ($user->hasTotpEnabled())
        <div class="sa-alert sa-alert--ok">{{ __('staff_auth.totp.enabled_status') }}</div>
        @if (is_array($recoveryCodes) && $recoveryCodes !== [])
            <p class="sa-sub"><strong>{{ __('staff_auth.totp.codes_title') }}</strong></p>
            <p class="sa-sub">{{ __('staff_auth.totp.codes_warning') }}</p>
            <div class="sa-codes">
                @foreach ($recoveryCodes as $code)
                    <div class="sa-code-box">{{ $code }}</div>
                @endforeach
            </div>
        @endif
        <form method="post" action="{{ route('staff.totp.regenerate') }}" data-sa-submit>
            @csrf
            <div class="sa-field">
                <label for="sa-regen-pw">{{ __('staff_auth.totp.staff_password') }}</label>
                <input id="sa-regen-pw" name="staff_password" type="password" class="sa-input" required dir="ltr">
            </div>
            <button type="submit" class="sa-btn">{{ __('staff_auth.totp.regenerate_button') }}</button>
        </form>
    @else
        <p class="sa-sub">{{ __('staff_auth.totp.disabled_status') }}</p>
        <p class="sa-sub">{{ __('staff_auth.totp.setup_hint') }}</p>
        <div class="sa-field">
            <label>{{ __('staff_auth.totp.secret_label') }}</label>
            <div class="sa-code-box">{{ $setupSecret }}</div>
        </div>
        <div class="sa-field">
            <label>{{ __('staff_auth.totp.uri_label') }}</label>
            <div class="sa-code-box">{{ $otpauthUri }}</div>
        </div>
        <form method="post" action="{{ route('staff.totp.enable') }}" data-sa-submit>
            @csrf
            <div class="sa-field">
                <label for="sa-totp-code">{{ __('staff_auth.totp.code_label') }}</label>
                <input id="sa-totp-code" name="code" type="text" class="sa-input" inputmode="numeric" maxlength="6" required dir="ltr">
            </div>
            <div class="sa-field">
                <label for="sa-totp-pw">{{ __('staff_auth.totp.staff_password') }}</label>
                <input id="sa-totp-pw" name="staff_password" type="password" class="sa-input" required dir="ltr">
            </div>
            <button type="submit" class="sa-btn">{{ __('staff_auth.totp.enable_button') }}</button>
        </form>
    @endif
    <div class="sa-footer">
        <a class="sa-link" href="{{ route('admin.dashboard') }}">{{ __('ui.admin') }}</a>
    </div>
@endsection
