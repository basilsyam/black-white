<x-admin-layout>
    <h2>{{ $employee->name }}</h2>
    <p><bdi>{{ $employee->username }}</bdi> · {{ __('accounts.'.($employee->active ? 'active' : 'inactive')) }}</p>
    @can('manageEmployee', [$employee, 'employees.edit'])
        <form class="account-form" method="post" action="{{ route('admin.employees.update', $employee) }}" data-account-form>
            @csrf
            @method('PATCH')
            <x-account-fields :account="$employee" />
            <button type="submit">{{ __('accounts.save') }}</button>
        </form>
    @endcan
    @can('manageEmployee', [$employee, 'employees.set_activation'])
        <x-account-activation :account="$employee" group="employees" />
    @endcan
    <h3>{{ __('accounts.permissions') }}</h3>
    <p>{{ __('permissions.keys.orders.view') }} ({{ __('accounts.included') }})</p>
    @can('manageEmployee', [$employee, 'employees.manage_permissions'])
        @php($stale = old('permission_version') !== null && (int) old('permission_version') !== $employee->permission_version)
        @php($selected = !$stale && old('permission_version') !== null ? old('permissions', []) : ($employee->permissions ?? []))
        <form class="permission-form" method="post" action="{{ route('admin.employees.permissions', $employee) }}" data-account-form data-permissions>
            @csrf
            @method('PATCH')
            <input type="hidden" name="permission_version" value="{{ $employee->permission_version }}">
            <button type="button" data-select="all">{{ __('accounts.select_all') }}</button>
            <button type="button" data-select="clear">{{ __('accounts.clear_all') }}</button>
            <div class="permission-groups">
                @foreach ($groups as $group => $actions)
                    @if ($group !== 'backups' || $owner)
                        <fieldset data-group="{{ $group }}" @if ($group === 'backups') data-protected @endif>
                            <legend>{{ __("permissions.groups.$group") }}</legend>
                            @if ($group === 'backups')<p>{{ __('accounts.owner_only') }}</p>@endif
                            <button type="button" data-select="group">{{ __('accounts.select_group') }}</button>
                            @foreach ($actions as $action)
                                @php($key = "$group.$action")
                                @if ($key !== \App\Support\Permissions::INCLUDED && ($owner || auth()->user()->can($key)))
                                    @php($dependency = \App\Support\Permissions::dependency($key))
                                    <label>
                                        <input type="checkbox" name="permissions[]" value="{{ $key }}" data-dependency="{{ $dependency }}" @checked(in_array($key, is_array($selected) ? $selected : [], true))>
                                        <span>{{ __("permissions.keys.$key") }}</span>
                                    </label>
                                    @if ($dependency)<small>{{ __('accounts.requires', ['permission' => __("permissions.keys.$dependency")]) }}</small>@endif
                                @endif
                            @endforeach
                        </fieldset>
                    @endif
                @endforeach
            </div>
            <details open><summary>{{ __('accounts.selection_summary') }}</summary><ul data-grant-summary aria-live="polite"></ul></details>
            <button type="submit">{{ __('accounts.save') }}</button>
        </form>
    @else
        <ul>
            @forelse ($employee->permissions ?? [] as $key)
                <li>{{ __("permissions.keys.$key") }}</li>
            @empty
                <li>{{ __('accounts.empty') }}</li>
            @endforelse
        </ul>
    @endcan
</x-admin-layout>
