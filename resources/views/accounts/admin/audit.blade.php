<x-admin-layout>
    <h2>{{ __('accounts.audit') }}</h2>
    <ol>
        @forelse ($entries as $entry)
            <li>
                <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->timezone(config('app.business_timezone'))->format('Y-m-d H:i') }}</time>
                · {{ __('accounts.audit_actor') }} {{ $entry->actor_id ?? __('accounts.system') }}
                · {{ __('accounts.audit_target') }} {{ $entry->target_id }}
                · {{ __('accounts.actions.'.$entry->action) }}
                <details><summary>{{ __('accounts.audit_details') }}</summary><pre>{{ json_encode($entry->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details>
            </li>
        @empty
            <li>{{ __('accounts.empty') }}</li>
        @endforelse
    </ol>
    {{ $entries->links() }}
</x-admin-layout>
