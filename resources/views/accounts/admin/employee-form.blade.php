<x-admin-layout>
    <h2>{{ __('accounts.create_employee') }}</h2>
    <form class="account-form" method="post" action="{{ route('admin.employees.store') }}" data-account-form>
        @csrf
        <x-account-fields />
        <button type="submit">{{ __('accounts.save') }}</button>
    </form>
</x-admin-layout>
