<x-admin-layout>
    <h1>{{ __('info.contact.title') }}</h1>
    <form method="post" action="{{ route('admin.storefront-links.update') }}">
        @csrf @method('PATCH')
        @foreach (['whatsapp' => 'WhatsApp', 'instagram' => 'Instagram', 'facebook' => 'Facebook'] as $key => $label)
            <label>{{ $label }} <input name="{{ $key }}" value="{{ old($key, $links[$key]) }}" maxlength="300" dir="ltr"></label>
            @error($key)<p role="alert">{{ $message }}</p>@enderror
        @endforeach
        <button type="submit">{{ __('accounts.save') }}</button>
    </form>
</x-admin-layout>
