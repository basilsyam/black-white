<x-f16-account-shell :title="__('f17.title')" active-tab="merchant">
    <header class="f16-section-header">
        <h1>{{ __('f17.title') }}</h1>
        <p class="f15-subtitle">{{ __('f17.subtitle') }}</p>
    </header>

    @if ($user->merchant_status === 'pending' && $latest)
        <section class="f16-box f16-status-card">
            <span class="f16-status-pill is-pending">{{ __('f17.statuses.pending') }}</span>
            <h2>{{ __('f17.pending_card.title') }}</h2>
            <p class="f15-subtitle">{{ __('f17.pending_card.body') }}</p>
            <dl class="f16-dl">
                <div><dt>{{ __('f17.pending_card.reference') }}</dt><dd><bdi dir="ltr">{{ $latest->reference }}</bdi></dd></div>
                <div><dt>{{ __('f17.pending_card.date') }}</dt><dd><bdi dir="ltr">{{ $latest->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi></dd></div>
                <div><dt>{{ __('f17.fields.business_name') }}</dt><dd>{{ $latest->business_name }}</dd></div>
                <div><dt>{{ __('f17.fields.responsible_name') }}</dt><dd>{{ $latest->responsible_name }}</dd></div>
                <div><dt>{{ __('f17.fields.phone') }}</dt><dd><bdi dir="ltr">{{ $latest->business_phone }}</bdi></dd></div>
                <div><dt>{{ __('f17.fields.email') }}</dt><dd><bdi dir="ltr">{{ $latest->business_email }}</bdi></dd></div>
                <div><dt>{{ __('f17.fields.country') }} / {{ __('f17.fields.city') }}</dt><dd>{{ $latest->country }} — {{ $latest->city }}</dd></div>
                <div><dt>{{ __('f17.fields.business_address') }}</dt><dd>{{ $latest->business_address }}</dd></div>
            </dl>
            <div class="f16-form-actions">
                <a class="f15-btn-primary" href="{{ route('catalog.index') }}">{{ __('f17.continue_retail') }}</a>
                <a class="f15-btn-secondary" href="{{ route('account.overview') }}">{{ __('f17.go_account') }}</a>
            </div>
        </section>

    @elseif ($user->merchant_status === 'approved')
        <section class="f16-box f16-status-card">
            <span class="f16-status-pill is-active">{{ __('f17.statuses.approved') }}</span>
            <h2>{{ __('f17.approved_card.title') }}</h2>
            <p class="f15-subtitle">{{ __('f17.approved_card.body') }}</p>
            @if ($latest)
                <dl class="f16-dl">
                    <div><dt>{{ __('f17.pending_card.reference') }}</dt><dd><bdi dir="ltr">{{ $latest->reference }}</bdi></dd></div>
                    <div><dt>{{ __('f17.fields.business_name') }}</dt><dd>{{ $latest->business_name }}</dd></div>
                    <div><dt>{{ __('f17.fields.responsible_name') }}</dt><dd>{{ $latest->responsible_name }}</dd></div>
                    <div><dt>{{ __('f17.fields.phone') }}</dt><dd><bdi dir="ltr">{{ $latest->business_phone }}</bdi></dd></div>
                    <div><dt>{{ __('f17.fields.email') }}</dt><dd><bdi dir="ltr">{{ $latest->business_email }}</bdi></dd></div>
                    <div><dt>{{ __('f17.fields.country') }} / {{ __('f17.fields.city') }}</dt><dd>{{ $latest->country }} — {{ $latest->city }}</dd></div>
                    <div><dt>{{ __('f17.fields.business_address') }}</dt><dd>{{ $latest->business_address }}</dd></div>
                </dl>
            @endif
        </section>

        <section class="f16-box">
            <header class="f16-box-header">
                <h2>{{ __('f17.approved_card.change_title') }}</h2>
            </header>
            <p class="f15-hint">{{ __('f17.approved_card.change_note') }}</p>
            @if ($pendingChange)
                <p class="f16-warning-box" role="status">{{ __('f17.approved_card.change_pending') }}</p>
            @else
                <form class="f15-form" method="post" action="{{ route('merchant.profile_change.store') }}" data-account-form>
                    @csrf
                    <div class="f15-field">
                        <label for="f17-ch-business">{{ __('f17.fields.business_name') }} <span aria-hidden="true">*</span></label>
                        <input id="f17-ch-business" name="business_name" type="text" maxlength="140" value="{{ old('business_name', $latest?->business_name ?? $user->name) }}" required>
                    </div>
                    <div class="f15-field">
                        <label for="f17-ch-resp">{{ __('f17.fields.responsible_name') }} <span aria-hidden="true">*</span></label>
                        <input id="f17-ch-resp" name="responsible_name" type="text" maxlength="120" value="{{ old('responsible_name', $latest?->responsible_name ?? $user->name) }}" required>
                    </div>
                    <div class="f15-field">
                        <x-phone-field :value="$latest?->business_phone ?? $user->phone_canonical ?? $user->phone" :label="__('f17.fields.phone')" :required="true" />
                    </div>
                    <div class="f15-field">
                        <label for="f17-ch-email">{{ __('f17.fields.email') }} <span aria-hidden="true">*</span></label>
                        <input id="f17-ch-email" name="email" type="email" maxlength="254" dir="ltr" value="{{ old('email', $latest?->business_email ?? $user->email) }}" required>
                    </div>
                    <div class="f15-field">
                        <label for="f17-ch-country">{{ __('f17.fields.country') }} <span aria-hidden="true">*</span></label>
                        <input id="f17-ch-country" name="country" type="text" maxlength="80" value="{{ old('country', $latest?->country ?? __('storefront.palestine')) }}" required>
                    </div>
                    <div class="f15-field">
                        <label for="f17-ch-city">{{ __('f17.fields.city') }} <span aria-hidden="true">*</span></label>
                        <input id="f17-ch-city" name="city" type="text" maxlength="120" value="{{ old('city', $latest?->city) }}" required>
                    </div>
                    <div class="f15-field">
                        <label for="f17-ch-addr">{{ __('f17.fields.business_address') }} <span aria-hidden="true">*</span></label>
                        <textarea id="f17-ch-addr" name="business_address" maxlength="300" required>{{ old('business_address', $latest?->business_address) }}</textarea>
                    </div>
                    <button type="submit" class="f15-btn-primary">{{ __('f17.approved_card.submit_change') }}</button>
                </form>
            @endif
        </section>

    @elseif ($user->merchant_status === 'suspended')
        <section class="f16-box f16-status-card">
            <span class="f16-status-pill is-suspended">{{ __('f17.statuses.suspended') }}</span>
            <h2>{{ __('f17.suspended_card.title') }}</h2>
            <p class="f15-subtitle">{{ __('f17.suspended_card.body') }}</p>
            <div class="f16-form-actions">
                <a class="f15-btn-primary" href="{{ route('catalog.index') }}">{{ __('f17.continue_retail') }}</a>
                <a class="f15-btn-secondary" href="{{ $salesWhatsappUrl }}" target="_blank" rel="noopener noreferrer">{{ __('f17.contact_sales') }}</a>
            </div>
        </section>

    @else
        @if ($user->merchant_status === 'rejected' && $latest)
            <section class="f16-box f16-status-card">
                <span class="f16-status-pill is-rejected">{{ __('f17.statuses.rejected') }}</span>
                <h2>{{ __('f17.rejected_card.title') }}</h2>
                <dl class="f16-dl">
                    <div><dt>{{ __('f17.pending_card.reference') }}</dt><dd><bdi dir="ltr">{{ $latest->reference }}</bdi></dd></div>
                    <div><dt>{{ __('f17.rejected_card.decision_date') }}</dt><dd><bdi dir="ltr">{{ ($latest->decision_at ?? $latest->updated_at)?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi></dd></div>
                    <div><dt>{{ __('f17.rejected_card.reason_label') }}</dt><dd>{{ $latest->rejection_reason ?: __('f17.rejected_card.generic_reason') }}</dd></div>
                </dl>
                <div class="f16-form-actions">
                    <button type="button" class="f15-btn-primary" data-f17-toggle-reapply aria-controls="f17-reapply-section" aria-expanded="{{ $errors->isNotEmpty() ? 'true' : 'false' }}">
                        {{ __('f17.rejected_card.edit_and_reapply') }}
                    </button>
                    <a class="f15-btn-secondary" href="{{ route('catalog.index') }}">{{ __('f17.continue_retail') }}</a>
                </div>
            </section>
        @endif

        <section class="f16-box" id="f17-reapply-section" @if ($user->merchant_status === 'rejected' && $errors->isEmpty()) hidden @endif>
            <form class="f15-form" method="post" action="{{ route('merchant.apply.store') }}" data-account-form autocomplete="off" novalidate>
                @csrf
                <div class="f15-field">
                    <label for="f17-business">{{ __('f17.fields.business_name') }} <span aria-hidden="true">*</span></label>
                    <input id="f17-business" name="business_name" type="text" maxlength="140" autocomplete="off" value="{{ old('business_name', $latest?->business_name) }}" required>
                    @error('business_name')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="f15-field">
                    <label for="f17-resp">{{ __('f17.fields.responsible_name') }} <span aria-hidden="true">*</span></label>
                    <input id="f17-resp" name="responsible_name" type="text" maxlength="120" autocomplete="off" value="{{ old('responsible_name', $latest?->responsible_name ?? $user->name) }}" required>
                    @error('responsible_name')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="f15-field">
                    <x-phone-field :value="$latest?->business_phone ?? $user->phone_canonical ?? $user->phone" :label="__('f17.fields.phone')" :required="true" />
                    @error('phone')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="f15-field">
                    <label for="f17-email">{{ __('f17.fields.email') }} <span aria-hidden="true">*</span></label>
                    <input id="f17-email" name="email" type="email" maxlength="254" dir="ltr" autocomplete="off" value="{{ old('email', $latest?->business_email ?? $user->email) }}" required>
                    @error('email')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="f15-field">
                    <label for="f17-country">{{ __('f17.fields.country') }} <span aria-hidden="true">*</span></label>
                    <input id="f17-country" name="country" type="text" maxlength="80" autocomplete="off" value="{{ old('country', $latest?->country ?? __('storefront.palestine')) }}" required>
                    @error('country')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="f15-field">
                    <label for="f17-city">{{ __('f17.fields.city') }} <span aria-hidden="true">*</span></label>
                    <input id="f17-city" name="city" type="text" maxlength="120" autocomplete="off" value="{{ old('city', $latest?->city) }}" required>
                    @error('city')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="f15-field">
                    <label for="f17-addr">{{ __('f17.fields.business_address') }} <span aria-hidden="true">*</span></label>
                    <textarea id="f17-addr" name="business_address" maxlength="300" autocomplete="off" required>{{ old('business_address', $latest?->business_address) }}</textarea>
                    @error('business_address')<p class="f15-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="f15-btn-primary">
                    {{ $user->merchant_status === 'rejected' ? __('f17.reapply') : __('f17.submit') }}
                </button>
            </form>
        </section>
    @endif
</x-f16-account-shell>
