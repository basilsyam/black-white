@props(['account', 'group'])
<form method="post" action="{{ route("admin.$group.activation", $account) }}" data-account-form>
    @csrf
    @method('PATCH')
    <input type="hidden" name="active" value="{{ $account->active ? 0 : 1 }}">
    <button type="submit">{{ __('accounts.'.($account->active ? 'disable' : 'reactivate')) }}</button>
</form>
