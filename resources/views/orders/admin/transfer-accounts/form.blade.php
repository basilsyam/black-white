<x-admin-layout :title="($account ? __('catalog.edit') : __('catalog.create')).' — '.__('financial.transfer_accounts')">
    <h2>{{ $account ? __('catalog.edit') : __('catalog.create') }} — {{ __('financial.transfer_accounts') }}</h2>

    <form method="post" action="{{ $account ? route('admin.transfer-accounts.update', $account) : route('admin.transfer-accounts.store') }}" class="admin-catalog-form">
        @csrf
        @if ($account) @method('PATCH') @endif
        <input type="hidden" name="sort_order" value="{{ old('sort_order', $account?->sort_order ?? 0) }}">

        <fieldset>
            <div class="cu03-form-grid">
                <label>
                    <span>{{ __('ui.common.internal_name') }} *</span>
                    <input name="internal_name" value="{{ old('internal_name', $account?->internal_name) }}" required>
                </label>
                <label>
                    <span>{{ __('ui.common.bank_name') }} *</span>
                    <input name="bank_name" value="{{ old('bank_name', $account?->bank_name) }}" required>
                </label>
                <label>
                    <span>{{ __('ui.common.account_holder') }} *</span>
                    <input name="account_holder" value="{{ old('account_holder', $account?->account_holder) }}" required>
                </label>
                <label>
                    <span>{{ __('ui.common.account_number') }} *</span>
                    <input name="account_number" dir="ltr" value="{{ old('account_number', $account?->account_number) }}" required>
                </label>
                <label>
                    <span>{{ __('ui.common.iban') }}</span>
                    <input name="iban" dir="ltr" value="{{ old('iban', $account?->iban) }}">
                </label>
                <label style="align-self:end;">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account?->is_active ?? true))>
                    <span>{{ __('catalog.is_active') }}</span>
                </label>
            </div>
            <label style="margin-top:.85rem;">
                <span>{{ __('ui.common.notes') }}</span>
                <textarea name="notes" rows="3">{{ old('notes', $account?->notes) }}</textarea>
            </label>
        </fieldset>

        <div class="admin-catalog-footer">
            <button type="submit">{{ __('catalog.save') }}</button>
            <a href="{{ route('admin.transfer-accounts.index') }}">{{ __('catalog.back') }}</a>
        </div>
    </form>
</x-admin-layout>
