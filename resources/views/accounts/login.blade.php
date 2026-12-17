<x-layout :title="__('accounts.login')">
    <h1>{{ __('accounts.login') }}</h1>
    <form class="account-form" method="post" action="{{ route('login.store') }}" data-account-form>
        @csrf
        <label>{{ __('accounts.login_id') }} <input name="username" autocomplete="username" dir="ltr" value="{{ old('username') }}" required></label>
        <label>{{ __('accounts.password') }} <input name="password" type="password" autocomplete="current-password" required></label>
        <button type="submit">{{ __('accounts.login') }}</button>
    </form>
    <a href="{{ route('merchant.register') }}">{{ __('accounts.register') }}</a>
</x-layout>
