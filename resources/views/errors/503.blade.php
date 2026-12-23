@php
    $locale = app()->getLocale();
    $dir = in_array($locale, ['ar', 'he'], true) ? 'rtl' : 'ltr';
    $rawWhatsapp = (string) config('social.whatsapp', '');
    $whatsappDigits = preg_replace('/\D+/', '', $rawWhatsapp);
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('f19.errors.maintenance_title') }} | {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; font-family: system-ui, -apple-system, sans-serif; background: #faf9f6; color: #151515; }
        @media (prefers-color-scheme: dark) { body { background: #111; color: #f5f5f5; } .card { background: #191919; border-color: #2e2e2e; } p { color: #aaa; } }
        .card { width: min(100%, 34rem); padding: 2.5rem 2rem; border: 1px solid #e4e1d8; border-radius: 16px; background: #fff; text-align: center; }
        .brand { font-size: 2rem; font-weight: 800; letter-spacing: .12em; margin-bottom: 1rem; color: #b89552; }
        h1 { font-size: 1.5rem; margin: 0 0 .75rem; }
        p { color: #666; line-height: 1.6; margin: 0 0 1.5rem; }
        a { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: .6rem 1.25rem; border-radius: 8px; text-decoration: none; font-weight: 700; background: #151515; color: #fff; border: 1px solid #151515; }
        @media (prefers-color-scheme: dark) { a { background: #fff; color: #111; border-color: #fff; } }
    </style>
</head>
<body>
    <main class="card" role="main">
        <div class="brand" aria-label="Black &amp; White">{{ 'BW' }}</div>
        <h1>{{ __('f19.errors.maintenance_title') }}</h1>
        <p>{{ __('f19.errors.maintenance_body') }}</p>
        @if ($whatsappDigits !== '')
            <a href="https://wa.me/{{ $whatsappDigits }}" rel="noopener noreferrer" target="_blank">{{ __('f19.actions.contact_sales') }}</a>
        @endif
    </main>
</body>
</html>
