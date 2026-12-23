<x-admin-layout :title="$customer->name.' — '.__('f16.staff.title')">
    <section class="f16-staff-page" data-f16-staff data-csrf="{{ csrf_token() }}" data-copied-text="{{ __('f16.staff.copied') }}">
        <p><a href="{{ route('admin.customers.index') }}">{{ __('f16.staff.title') }}</a></p>
        <div class="f16-toast" data-f16-staff-toast role="status" aria-live="polite" hidden></div>
        <div data-f16-staff-detail>
            @include('accounts.admin.customer-detail')
        </div>
    </section>
</x-admin-layout>
