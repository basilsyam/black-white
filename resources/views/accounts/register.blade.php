<x-layout :title="__('accounts.register')">
    <h1>{{ __('accounts.register') }}</h1>
    <form class="account-form" method="post" action="{{ route('merchant.register.store') }}" data-account-form>
        @csrf
        <x-account-fields phone />
        <button type="submit">{{ __('accounts.register') }}</button>
    </form>
</x-layout>
