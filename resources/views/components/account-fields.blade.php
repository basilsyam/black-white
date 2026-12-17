@props(['account' => null, 'phone' => false])
<label>{{ __('accounts.name') }} <input name="name" autocomplete="name" maxlength="100" value="{{ old('name', $account?->name) }}" required></label>
<label>{{ __('accounts.username') }} <input name="username" autocomplete="username" dir="ltr" maxlength="40" value="{{ old('username', $account?->username) }}" required></label>
@if ($phone)
    <label>{{ __('accounts.phone') }} <input name="phone" type="tel" autocomplete="tel" dir="ltr" value="{{ old('phone') }}" required></label>
    <small>{{ __('accounts.phone_format') }}</small>
@endif
<label>{{ __('accounts.password') }} <input name="password" type="password" autocomplete="new-password" minlength="12" @required(! $account)></label>
<label>{{ __('accounts.password_confirmation') }} <input name="password_confirmation" type="password" autocomplete="new-password" minlength="12" @required(! $account)></label>
@if ($account)<small>{{ __('accounts.keep_password') }}</small>@endif
