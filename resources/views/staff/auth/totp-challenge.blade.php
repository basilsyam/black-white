@extends('staff.auth.layout', ['title' => __('staff_auth.totp.challenge_title')])
@section('content')
    <h1 class="sa-title">{{ __('staff_auth.totp.challenge_title') }}</h1>
    <p class="sa-sub">{{ __('staff_auth.totp.challenge_subtitle') }}</p>
    <form method="post" action="{{ route('staff.totp.verify') }}" data-sa-submit>
        @csrf
        <div class="sa-field">
            <label for="sa-code">{{ __('staff_auth.totp.code_label') }}</label>
            <input id="sa-code" name="code" type="text" class="sa-input" autocomplete="one-time-code" required autofocus dir="ltr">
        </div>
        <button type="submit" class="sa-btn" data-loading="{{ __('staff_auth.login.loading') }}">{{ __('staff_auth.totp.verify_button') }}</button>
    </form>
    <div class="sa-footer">
        <a class="sa-link" href="{{ route('staff.login') }}">{{ __('staff_auth.forgot.back') }}</a>
    </div>
@endsection
