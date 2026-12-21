<x-admin-layout>
    <h2>{{ __('notifications.preferences') }}</h2>
    <form method="post" action="{{ route('admin.notifications.preferences.update') }}">
        @csrf
        @method('PATCH')
        <label>{{ __('ui.common.pending_new_order_minutes') }} <input type="number" name="pending_new_minutes" value="{{ $prefs['pending_new_minutes'] }}" min="5" required></label>
        <label>{{ __('ui.common.pending_awaiting_minutes') }} <input type="number" name="pending_awaiting_minutes" value="{{ $prefs['pending_awaiting_minutes'] }}" min="5" required></label>
        <label>{{ __('ui.common.reminder_repeat_minutes') }} <input type="number" name="reminder_repeat_minutes" value="{{ $prefs['reminder_repeat_minutes'] }}" min="5" required></label>
        <label>{{ __('ui.common.polling_interval_ms') }} <input type="number" name="polling_interval_ms" value="{{ $prefs['polling_interval_ms'] }}" min="5000" required></label>
        <label><input type="checkbox" name="enable_non_critical" value="1" @checked($prefs['enable_non_critical'])> {{ __('ui.common.enable_non_critical') }}</label>
        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
