@php
    $locale = app()->getLocale();
    $dir = in_array($locale, ['ar', 'he'], true) ? 'rtl' : 'ltr';
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('f19.errors.server_title') }} | {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; font-family: system-ui, -apple-system, sans-serif; background: #faf9f6; color: #151515; }
        @media (prefers-color-scheme: dark) { body { background: #111; color: #f5f5f5; } .card { background: #191919; border-color: #2e2e2e; } }
        .card { width: min(100%, 34rem); padding: 2.5rem 2rem; border: 1px solid #e4e1d8; border-radius: 16px; background: #fff; text-align: center; }
        .brand { font-size: 2rem; font-weight: 800; letter-spacing: .12em; margin-bottom: 1rem; }
        .code { color: #b89552; font-size: 3.5rem; font-weight: 800; line-height: 1; margin: 0 0 .75rem; }
        h1 { font-size: 1.5rem; margin: 0 0 .75rem; }
        p { color: #666; line-height: 1.6; margin: 0 0 1.5rem; }
        .actions { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; }
        a { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: .6rem 1.25rem; border-radius: 8px; text-decoration: none; font-weight: 700; }
        .primary { background: #151515; color: #fff; border: 1px solid #151515; }
        .secondary { color: inherit; border: 1px solid #b89552; }
        @media (prefers-color-scheme: dark) { .primary { background: #fff; color: #111; border-color: #fff; } p { color: #aaa; } }
    </style>
</head>
<body>
    <main class="card" role="main">
        <div class="brand" aria-label="Black &amp; White">{{ 'BW' }}</div>
        <div class="code" aria-hidden="true">500</div>
        <h1>{{ __('f19.errors.server_title') }}</h1>
        <p>{{ __('f19.errors.server_body') }}</p>
        <div class="actions">
            <a class="primary" href="/">{{ __('f19.actions.home') }}</a>
            <a class="secondary" href="javascript:location.reload()">{{ __('f19.actions.retry') }}</a>
        </div>
    </main>
</body>
</html>
