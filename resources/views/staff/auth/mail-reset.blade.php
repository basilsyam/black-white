<!doctype html>
<html lang="{{ $localeCode }}" dir="{{ in_array($localeCode, ['ar', 'he'], true) ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><title>{{ __('staff_auth.mail.subject', [], $localeCode) }}</title></head>
<body style="font-family: Arial, sans-serif; background:#faf9f6; color:#111; padding:24px;">
    <div style="max-width:520px; margin:0 auto; background:#fff; border:1px solid #dfd9cc; border-radius:12px; padding:24px;">
        <h2 style="margin-top:0;">{{ 'BLACK' }} <span style="color:#9a773c;">{{ '&' }}</span> {{ 'WHITE' }}</h2>
        <h3>{{ __('staff_auth.mail.heading', [], $localeCode) }}</h3>
        <p>{{ __('staff_auth.mail.body', ['minutes' => $ttlMinutes], $localeCode) }}</p>
        <p style="margin:24px 0;">
            <a href="{{ $resetUrl }}" style="display:inline-block; background:#111; color:#fff; padding:12px 20px; border-radius:8px; text-decoration:none; font-weight:bold;">
                {{ __('staff_auth.mail.action', [], $localeCode) }}
            </a>
        </p>
        <p style="font-size:13px; color:#666;">{{ __('staff_auth.mail.ignore', [], $localeCode) }}</p>
    </div>
</body>
</html>
