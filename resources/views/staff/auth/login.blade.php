@extends('staff.auth.layout', ['title' => __('staff_auth.login.title')])
@section('content')
    <h1 class="sa-title">{{ __('staff_auth.login.title') }}</h1>
    <p class="sa-sub">{{ __('staff_auth.login.subtitle') }}</p>
    <form method="post" action="{{ route('staff.login.store') }}" data-sa-submit>
        @csrf
        <div class="sa-field">
            <label for="sa-username">{{ __('staff_auth.login.identifier') }}</label>
            <input id="sa-username" name="username" type="text" class="sa-input" value="{{ old('username') }}" autocomplete="username" required @if(!$errors->has('password')) autofocus @endif dir="ltr" @error('username') aria-invalid="true" @enderror>
        </div>
        <div class="sa-field">
            <label for="sa-password">{{ __('staff_auth.login.password') }}</label>
            <div class="sa-pw-wrap">
                <input id="sa-password" name="password" type="password" class="sa-input" autocomplete="current-password" required dir="ltr" @error('password') aria-invalid="true" autofocus @enderror>
                <button type="button" class="sa-pw-toggle" data-pw-toggle data-show="{{ __('staff_auth.login.show_password') }}" data-hide="{{ __('staff_auth.login.hide_password') }}">{{ __('staff_auth.login.show_password') }}</button>
            </div>
        </div>
        <button type="submit" class="sa-btn" data-loading="{{ __('staff_auth.login.loading') }}">{{ __('staff_auth.login.submit') }}</button>
    </form>
    <div class="sa-footer">
        <a class="sa-link" href="{{ route('staff.password.forgot') }}">{{ __('staff_auth.login.forgot_link') }}</a>
    </div>
@endsection
