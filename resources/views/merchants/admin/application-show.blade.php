<x-admin-layout :title="$application->business_name.' — '.__('f17.admin.title')">
    <section class="f16-staff-page" data-f16-staff data-csrf="{{ csrf_token() }}" data-copied-text="{{ __('f16.staff.copied') }}">
        <p><a href="{{ route('admin.merchant-applications.index') }}">{{ __('f17.admin.title') }}</a></p>
        <div class="f16-toast" data-f16-staff-toast role="status" aria-live="polite" hidden></div>
        <div data-f16-staff-detail>
            @include('merchants.admin.application-detail')
        </div>
    </section>
</x-admin-layout>
