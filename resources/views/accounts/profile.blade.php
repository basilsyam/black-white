@php
    $isAdminStaff = auth()->check() && in_array(auth()->user()->account_type, ['owner', 'employee'], true);
@endphp

@if ($isAdminStaff)
    <x-admin-layout :title="__('accounts.profile')">
        <section class="admin-profile-card">
            <h2>{{ __('accounts.profile') }}</h2>
            @if (auth()->user()->phone)
                <p class="phone-field__current">{{ __('phone.mobile_label') }}: <bdi dir="ltr">{{ auth()->user()->phone }}</bdi></p>
            @endif
            <form class="account-form" method="post" action="{{ route('profile.update') }}" data-account-form>
                @csrf
                @method('PATCH')
                <label>{{ __('accounts.name') }}
                    <input name="name" maxlength="100" value="{{ old('name', auth()->user()->name) }}" required>
                </label>
                <x-phone-field
                    :value="auth()->user()->phone"
                    :required="false"
                    :label="__('phone.mobile_label')"
                    :show-example="true"
                    :strip-code="true"
                />
                <div class="admin-profile-actions">
                    <button type="submit">{{ __('accounts.save') }}</button>
                </div>
            </form>
        </section>
    </x-admin-layout>
@else
    <x-layout :title="__('accounts.profile')">
        <h1>{{ __('accounts.profile') }}</h1>
        @if (auth()->user()->phone)
            <p class="phone-field__current">{{ __('phone.mobile_label') }}: <bdi dir="ltr">{{ auth()->user()->phone }}</bdi></p>
        @endif
        <form class="account-form" method="post" action="{{ route('profile.update') }}" data-account-form>
            @csrf
            @method('PATCH')
            <label>{{ __('accounts.name') }} <input name="name" maxlength="100" value="{{ old('name', auth()->user()->name) }}" required></label>
            <x-phone-field
                :value="auth()->user()->phone"
                :required="false"
                :label="__('phone.mobile_label')"
                :show-example="true"
                :strip-code="true"
            />
            <button type="submit">{{ __('accounts.save') }}</button>
        </form>
    </x-layout>
@endif
