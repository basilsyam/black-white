<x-admin-layout>
    <h2>{{ __('accounts.audit') }}</h2>
    <style>
        .audit-list { list-style: none; padding: 0; display: grid; gap: 16px; }
        .audit-list > li { padding: clamp(16px, 3vw, 28px); border: 1px solid #b99a6455; border-radius: 14px; line-height: 2; overflow-wrap: anywhere; }
        .audit-list time { display: block; opacity: .7; font-size: .9em; }
        .audit-list summary { cursor: pointer; padding-block: 12px; font-weight: 600; }
        .audit-list details p { margin: 0; padding: 6px 12px; border-inline-start: 2px solid #b99a64; }
    </style>
    <ol class="audit-list">
        @forelse ($entries as $entry)
            <li>
                <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->timezone(config('app.business_timezone'))->format('Y-m-d H:i') }}</time>
                · {{ __('accounts.audit_actor') }} {{ $entry->actor?->name ?? __('accounts.system') }}
                · {{ __('accounts.audit_target') }} {{ $entry->target?->name ?? '—' }}
                · {{ __('accounts.actions')[$entry->action] ?? __('accounts.saved') }}
                <details><summary>{{ __('accounts.audit_details') }}</summary>
                    @foreach (($entry->changes ?? []) as $field => $change)
                        <p><strong>{{ __('audit.fields')[$field] ?? (\Illuminate\Support\Facades\Lang::has('accounts.'.$field) ? __('accounts.'.$field) : __('accounts.audit_details')) }}</strong></p>
                        @foreach (['before', 'after'] as $side)
                            @php($value = is_array($change) ? ($change[$side] ?? null) : null)
                            <div class="audit-value"><strong>{{ __('audit.'.$side) }}:</strong>
                                @if ($field === 'permissions' && is_array($value))
                                    <ul>
                                    @forelse ($value as $permission)
                                        <li>{{ \Illuminate\Support\Facades\Lang::has('permissions.keys.'.$permission) ? __('permissions.keys.'.$permission) : __('accounts.permissions') }}</li>
                                    @empty
                                        <li>{{ __('accounts.empty') }}</li>
                                    @endforelse
                                    </ul>
                                @elseif (is_bool($value))
                                    <span>{{ $value ? __('accounts.active') : __('accounts.inactive') }}</span>
                                @elseif (is_scalar($value))
                                    <bdi>{{ __('audit.values')[(string) $value] ?? $value }}</bdi>
                                @else
                                    <span>—</span>
                                @endif
                            </div>
                        @endforeach
                    @endforeach
                </details>
            </li>
        @empty
            <li>{{ __('accounts.empty') }}</li>
        @endforelse
    </ol>
    {{ $entries->links() }}
</x-admin-layout>
