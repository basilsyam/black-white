<x-layout :title="__('accounts.profile')">
    <h1>{{ __('accounts.profile') }}</h1>
    <form class="account-form" method="post" action="{{ route('profile.update') }}" data-account-form>
        @csrf
        @method('PATCH')
        <label>{{ __('accounts.name') }} <input name="name" maxlength="100" value="{{ old('name', auth()->user()->name) }}" required></label>
        <x-phone-field :value="auth()->user()->phone" :required="false" :label="__('accounts.phone')" />
        <button type="submit">{{ __('accounts.save') }}</button>
    </form>
</x-layout>
