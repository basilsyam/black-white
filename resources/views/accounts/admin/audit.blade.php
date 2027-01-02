<x-admin-layout :title="__('accounts.audit')">
    <h2>{{ __('accounts.audit') }}</h2>

    <div data-admin-async-list>
        <form method="get" action="{{ route('admin.audit.index') }}" class="admin-filter-row" style="display:flex;flex-wrap:wrap;gap:.6rem;margin-block:.75rem;">
            <input type="search" name="q" value="{{ $q ?? '' }}" placeholder="{{ __('catalog.search') }}" aria-label="{{ __('catalog.search') }}">
            <button type="submit">{{ __('catalog.filter') }}</button>
        </form>

        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.common.created') }}</th>
                        <th>{{ __('accounts.audit_actor') }}</th>
                        <th>{{ __('ui.common.type') }}</th>
                        <th>{{ __('accounts.audit_target') }}</th>
                        <th>{{ __('accounts.audit_details') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        @php
                            $changes = is_array($entry->changes) ? array_filter($entry->changes, function ($c, $k) {
                                if (in_array($k, ['password', 'remember_token', 'totp_secret', 'totp_recovery_codes'], true)) {
                                    return false;
                                }
                                return is_array($c) && (($c['before'] ?? null) !== null || ($c['after'] ?? null) !== null);
                            }, ARRAY_FILTER_USE_BOTH) : [];
                        @endphp
                        <tr>
                            <td>
                                <time datetime="{{ $entry->created_at->toIso8601String() }}">
                                    <bdi dir="ltr">{{ $entry->created_at->timezone(config('app.business_timezone'))->format('Y-m-d H:i') }}</bdi>
                                </time>
                            </td>
                            <td>{{ $entry->actor?->name ?? __('accounts.system') }}</td>
                            <td>{{ __('accounts.actions')[$entry->action] ?? $entry->action }}</td>
                            <td>{{ $entry->target?->name ?? '—' }}</td>
                            <td>
                                @if ($changes !== [])
                                    <details>
                                        <summary>{{ __('catalog.view') }} ({{ count($changes) }})</summary>
                                        <div style="display:grid;gap:.35rem;padding-top:.35rem;">
                                            @foreach ($changes as $field => $change)
                                                @php
                                                    $fieldLabel = __('audit.fields')[$field] ?? (\Illuminate\Support\Facades\Lang::has('accounts.'.$field) ? __('accounts.'.$field) : $field);
                                                @endphp
                                                <div>
                                                    <strong>{{ $fieldLabel }}:</strong>
                                                    @foreach (['before', 'after'] as $side)
                                                        @php $value = $change[$side] ?? null; @endphp
                                                        <span>{{ __('audit.'.$side) }}:</span>
                                                        @if ($field === 'permissions' && is_array($value))
                                                            <span>{{ count($value) }}</span>
                                                        @elseif (is_bool($value))
                                                            <span>{{ $value ? __('accounts.active') : __('accounts.inactive') }}</span>
                                                        @elseif (is_scalar($value))
                                                            <bdi>{{ __('audit.values')[(string) $value] ?? $value }}</bdi>
                                                        @else
                                                            <span>—</span>
                                                        @endif
                                                        @if ($side === 'before') → @endif
                                                    @endforeach
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @else
                                    <span>—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">{{ __('accounts.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    </div>
</x-admin-layout>
