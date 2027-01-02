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
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-block:.5rem;">
                <input type="search" placeholder="{{ __('catalog.search') }}" data-permission-search aria-label="{{ __('catalog.search') }}">
                <button type="button" data-select="all">{{ __('accounts.select_all') }}</button>
                <button type="button" data-select="clear">{{ __('accounts.clear_all') }}</button>
            </div>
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
        <script>
            (function () {
                const search = document.querySelector('[data-permission-search]');
                const form = document.querySelector('[data-permissions]');
                if (!search || !form) return;
                search.addEventListener('input', () => {
                    const q = search.value.trim().toLowerCase();
                    form.querySelectorAll('fieldset[data-group]').forEach((fs) => {
                        let anyVisible = false;
                        fs.querySelectorAll('label').forEach((lbl) => {
                            const match = q === '' || lbl.textContent.toLowerCase().includes(q);
                            lbl.hidden = !match;
                            if (match) anyVisible = true;
                        });
                        fs.hidden = q !== '' && !anyVisible;
                    });
                });
            })();
        </script>
    @else
        <ul>
            @forelse ($employee->permissions ?? [] as $key)
                <li>{{ __("permissions.keys.$key") }}</li>
            @empty
                <li>{{ __('accounts.empty') }}</li>
            @endforelse
        </ul>
    @endcan
    @if ($owner)
        <section class="admin-panel" style="margin-block-start:1.5rem;">
            <h3>{{ __('staff_auth.login.title') }} — {{ __('accounts.permissions') }}</h3>
            <p>
                {{ __('staff_auth.totp.settings_title') }}:
                <strong>{{ $employee->hasTotpEnabled() ? __('staff_auth.totp.enabled_status') : __('staff_auth.totp.disabled_status') }}</strong>
            </p>
            @if (session('staff_one_time_link'))
                <div role="status" class="bw-alert bw-alert--warning">
                    <p>{{ __('staff_auth.admin.reset_link_issued', ['time' => session('staff_one_time_expires')]) }}</p>
                    <code dir="ltr" style="word-break:break-all;">{{ session('staff_one_time_link') }}</code>
                </div>
            @endif
            @if (session('staff_one_time_temp_password'))
                <div role="status" class="bw-alert bw-alert--warning">
                    <p>{{ __('staff_auth.admin.temp_password_set') }}</p>
                    <code dir="ltr">{{ session('staff_one_time_temp_password') }}</code>
                </div>
            @endif
            <form method="post" action="{{ route('admin.employees.recovery_link', $employee) }}" style="margin-block-end:1rem;">
                @csrf
                <label>{{ __('staff_auth.totp.staff_password') }}
                    <input type="password" name="staff_password" required autocomplete="current-password">
                </label>
                <button type="submit">{{ __('staff_auth.forgot.submit') }}</button>
            </form>
            <form method="post" action="{{ route('admin.employees.temp_password', $employee) }}" style="margin-block-end:1rem;">
                @csrf
                <label>{{ __('staff_auth.totp.staff_password') }}
                    <input type="password" name="staff_password" required autocomplete="current-password">
                </label>
                <button type="submit">{{ __('staff_auth.change_password.title') }}</button>
            </form>
            <form method="post" action="{{ route('admin.employees.revoke_sessions', $employee) }}">
                @csrf
                <button type="submit">{{ __('ui.common.confirm') }} — {{ __('f16.nav.logout') }}</button>
            </form>
        </section>
    @endif
</x-admin-layout>
