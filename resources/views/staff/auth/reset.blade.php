@extends('staff.auth.layout', ['title' => __('staff_auth.reset.title')])
@section('content')
    <h1 class="sa-title">{{ __('staff_auth.reset.title') }}</h1>
    @if (! $valid)
        <div class="sa-alert sa-alert--err" role="alert">{{ __('staff_auth.reset.invalid') }}</div>
        <div class="sa-footer">
            <a class="sa-link" href="{{ route('staff.login') }}">{{ __('staff_auth.forgot.back') }}</a>
        </div>
    @else
        <p class="sa-sub">{{ __('staff_auth.reset.subtitle', ['time' => $expiresAt]) }}</p>
        <p class="sa-sub">{{ __('staff_auth.reset.strength_hint') }}</p>
        <form method="post" action="{{ route('staff.password.reset.store') }}" data-sa-submit>
            @csrf
            <div class="sa-field">
                <label for="sa-new-pw">{{ __('staff_auth.reset.new_password') }}</label>
                <div class="sa-pw-wrap">
                    <input id="sa-new-pw" name="password" type="password" class="sa-input" autocomplete="new-password" minlength="12" required dir="ltr">
                    <button type="button" class="sa-pw-toggle" data-pw-toggle data-show="{{ __('staff_auth.login.show_password') }}" data-hide="{{ __('staff_auth.login.hide_password') }}">{{ __('staff_auth.login.show_password') }}</button>
                </div>
            </div>
            <div class="sa-field">
                <label for="sa-confirm-pw">{{ __('staff_auth.reset.confirm_password') }}</label>
                <input id="sa-confirm-pw" name="password_confirmation" type="password" class="sa-input" autocomplete="new-password" minlength="12" required dir="ltr">
            </div>
            <button type="submit" class="sa-btn" data-loading="{{ __('staff_auth.login.loading') }}">{{ __('staff_auth.reset.submit') }}</button>
        </form>
    @endif
@endsection
