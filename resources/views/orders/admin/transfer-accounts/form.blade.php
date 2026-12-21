<x-admin-layout>
    <h2>{{ $account ? __('catalog.edit') : __('catalog.create') }} — {{ __('financial.transfer_accounts') }}</h2>
    <form method="post" action="{{ $account ? route('admin.transfer-accounts.update', $account) : route('admin.transfer-accounts.store') }}">
        @csrf
        @if ($account) @method('PATCH') @endif

        <input name="internal_name" value="{{ old('internal_name', $account?->internal_name) }}" placeholder="{{ __('ui.common.internal_name') }}" required>
        <input name="bank_name" value="{{ old('bank_name', $account?->bank_name) }}" placeholder="{{ __('ui.common.bank_name') }}" required>
        <input name="account_holder" value="{{ old('account_holder', $account?->account_holder) }}" placeholder="{{ __('ui.common.account_holder') }}" required>
        <input name="account_number" value="{{ old('account_number', $account?->account_number) }}" placeholder="{{ __('ui.common.account_number') }}" required>
        <input name="iban" value="{{ old('iban', $account?->iban) }}" placeholder="{{ __('ui.common.iban') }}">
        <textarea name="notes" placeholder="{{ __('ui.common.notes') }}">{{ old('notes', $account?->notes) }}</textarea>
        <input type="number" name="sort_order" value="{{ old('sort_order', $account?->sort_order ?? 0) }}">
        <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account?->is_active ?? true))> {{ __('catalog.is_active') }}</label>
        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
