@extends('staff.auth.layout', ['title' => __('staff_auth.forgot.title')])
@section('content')
    <h1 class="sa-title">{{ __('staff_auth.forgot.title') }}</h1>
    <p class="sa-sub">{{ __('staff_auth.forgot.subtitle') }}</p>
    @unless ($emailRecoveryEnabled)
        <div class="sa-alert sa-alert--err" role="status">{{ __('staff_auth.forgot.smtp_disabled') }}</div>
    @endunless
    <form method="post" action="{{ route('staff.password.forgot.send') }}" data-sa-submit>
        @csrf
        <div class="sa-field">
            <label for="sa-email">{{ __('staff_auth.forgot.email') }}</label>
            <input id="sa-email" name="email" type="email" class="sa-input" value="{{ old('email') }}" autocomplete="email" required dir="ltr">
        </div>
        <button type="submit" class="sa-btn" data-loading="{{ __('staff_auth.login.loading') }}">{{ __('staff_auth.forgot.submit') }}</button>
    </form>
    <div class="sa-footer">
        <a class="sa-link" href="{{ route('staff.login') }}">{{ __('staff_auth.forgot.back') }}</a>
    </div>
@endsection
