<x-admin-layout>
    <h2>{{ __('notifications.preferences') }}</h2>
    <form method="post" action="{{ route('admin.notifications.preferences.update') }}">
        @csrf
        @method('PATCH')
        <label>Pending New Order Minutes <input type="number" name="pending_new_minutes" value="{{ $prefs['pending_new_minutes'] }}" min="5" required></label>
        <label>Awaiting Customer Response Minutes <input type="number" name="pending_awaiting_minutes" value="{{ $prefs['pending_awaiting_minutes'] }}" min="5" required></label>
        <label>Reminder Repeat Minutes <input type="number" name="reminder_repeat_minutes" value="{{ $prefs['reminder_repeat_minutes'] }}" min="5" required></label>
        <label>Polling Interval (ms) <input type="number" name="polling_interval_ms" value="{{ $prefs['polling_interval_ms'] }}" min="5000" required></label>
        <label><input type="checkbox" name="enable_non_critical" value="1" @checked($prefs['enable_non_critical'])> Enable non-critical notifications</label>
        <button type="submit">{{ __('catalog.save') }}</button>
    </form>
</x-admin-layout>
