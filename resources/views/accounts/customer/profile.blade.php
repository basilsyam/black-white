<x-f16-account-shell :title="__('f16.profile.title')" active-tab="profile" :partial="$partial ?? false">
    <header class="f16-section-header">
        <h1>{{ __('f16.profile.title') }}</h1>
        <p class="f15-subtitle">{{ __('f16.profile.subtitle') }}</p>
    </header>

    <section class="f16-box">
        <header class="f16-box-header">
            <h2>{{ __('f16.profile.personal_info') }}</h2>
        </header>
        <form class="f15-form" method="post" action="{{ route('account.profile.update') }}" data-f16-profile-form>
            @csrf
            @method('PATCH')

            <div class="f15-field">
                <label for="f16-name">{{ __('f15.register.full_name') }} <span aria-hidden="true">*</span></label>
                <input id="f16-name" name="name" type="text" maxlength="100" value="{{ old('name', $user->name) }}" required>
                @error('name')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="f15-field">
                <label>{{ __('f15.register.phone') }}</label>
                <div class="f16-readonly-row">
                    <bdi dir="ltr">{{ $user->phone_canonical ?? $user->phone ?? '—' }}</bdi>
                    <span class="f16-verify-pill {{ $user->phone_verified_at ? 'is-verified' : '' }}">
                        {{ $user->phone_verified_at ? __('f16.profile.verified') : __('f16.profile.unverified') }}
                    </span>
                </div>
            </div>

            <div class="f15-field">
                <label>{{ __('f15.register.email') }}</label>
                <div class="f16-readonly-row">
                    <bdi dir="ltr">{{ $user->email ?? '—' }}</bdi>
                    <span class="f16-verify-pill {{ $user->email_verified_at ? 'is-verified' : '' }}">
                        {{ $user->email_verified_at ? __('f16.profile.verified') : __('f16.profile.unverified') }}
                    </span>
                </div>
            </div>

            <p class="f15-hint">
                {{ __('f16.profile.contact_locked_note') }}
                <a class="f15-link-gold" href="{{ $salesWhatsappUrl }}" target="_blank" rel="noopener noreferrer">{{ __('f16.profile.contact_sales_link') }}</a>
            </p>

            <button type="submit" class="f15-btn-primary">{{ __('f16.profile.save') }}</button>
        </form>
    </section>

    <section class="f16-box">
        <header class="f16-box-header">
            <h2>{{ __('f16.addresses.title') }}</h2>
            <button type="button" class="f15-btn-secondary" data-f16-address-open>{{ __('f16.addresses.add_new') }}</button>
        </header>

        <div data-f16-addresses-list>
            @include('accounts.customer.partials.address-list', ['addresses' => $addresses, 'regions' => $regions])
        </div>

        <details class="f16-address-drawer" data-f16-address-drawer>
            <summary>{{ __('f16.addresses.add_new') }}</summary>
            <form class="f15-form" method="post" action="{{ route('account.addresses.store') }}" data-f16-address-form
                data-store-url="{{ route('account.addresses.store') }}">
                @csrf
                <input type="hidden" name="_method" value="POST" data-address-method>

                <div class="f15-field">
                    <label for="addr-label">{{ __('f16.addresses.label') }}</label>
                    <input id="addr-label" name="label" type="text" maxlength="80" placeholder="{{ __('f16.addresses.label_placeholder') }}">
                </div>
                <div class="f15-field">
                    <label for="addr-recipient">{{ __('f16.addresses.recipient_name') }} <span aria-hidden="true">*</span></label>
                    <input id="addr-recipient" name="recipient_name" type="text" maxlength="120" value="{{ $user->name }}" required>
                </div>
                <div class="f15-field">
                    <x-phone-field :value="$user->phone_canonical ?? $user->phone" :label="__('f16.addresses.phone')" :required="true" />
                </div>
                <div class="f15-field">
                    <label for="addr-region">{{ __('f16.addresses.region') }} <span aria-hidden="true">*</span></label>
                    <select id="addr-region" name="delivery_region_id" required>
                        @foreach ($regions as $region)
                            <option value="{{ $region->identifier }}">{{ $region->localized('name') }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="f15-field">
                    <label for="addr-gov">{{ __('f16.addresses.governorate') }} <span aria-hidden="true">*</span></label>
                    <input id="addr-gov" name="governorate" type="text" maxlength="120" required>
                </div>
                <div class="f15-field">
                    <label for="addr-street">{{ __('f16.addresses.street') }} <span aria-hidden="true">*</span></label>
                    <input id="addr-street" name="street" type="text" maxlength="255" required>
                </div>
                <div class="f15-field">
                    <label for="addr-building">{{ __('f16.addresses.building') }} <span aria-hidden="true">*</span></label>
                    <input id="addr-building" name="building_identifier" type="text" maxlength="120" required>
                </div>
                <div class="f15-field">
                    <label for="addr-additional">{{ __('f16.addresses.additional') }}</label>
                    <input id="addr-additional" name="additional_address" type="text" maxlength="255">
                </div>
                <div class="f15-field">
                    <label for="addr-instructions">{{ __('f16.addresses.instructions') }}</label>
                    <textarea id="addr-instructions" name="delivery_instructions" maxlength="500"></textarea>
                </div>
                <label class="f15-checkbox">
                    <input type="checkbox" name="is_default" value="1">
                    <span>{{ __('f16.addresses.make_default') }}</span>
                </label>

                <div class="f16-form-actions">
                    <button type="submit" class="f15-btn-primary">{{ __('f16.addresses.save') }}</button>
                    <button type="button" class="f15-btn-secondary" data-f16-address-cancel>{{ __('f16.addresses.cancel') }}</button>
                </div>
            </form>
        </details>
    </section>
</x-f16-account-shell>
