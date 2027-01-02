<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), ['ar', 'he'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title ?? __('staff_auth.login.title') }} — BLACK &amp; WHITE</title>
    <script>
        (function () {
            try {
                var t = localStorage.getItem('bw_theme');
                if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
            } catch (e) {}
        })();
    </script>
    <style>
        :root { --bg:#faf9f6; --surface:#ffffff; --text:#111111; --muted:#5a5a5a; --border:#dfd9cc; --gold:#9a773c; --danger:#b42318; --danger-bg:#fef3f2; --ok:#166534; --ok-bg:#f0fdf4; }
        html[data-theme="dark"] { --bg:#080808; --surface:#121212; --text:#f5f5f5; --muted:#b5b5b5; --border:#2b2b2b; --gold:#c49a5b; --danger:#fda29b; --danger-bg:#3a1f1d; --ok:#75d5a5; --ok-bg:#18392b; color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:grid; place-items:center; padding:1.25rem; background:var(--bg); color:var(--text); font-family: system-ui, -apple-system, 'Cairo', Arial, sans-serif; line-height:1.6; }
        .sa-card { width:min(100%, 26rem); background:var(--surface); border:1px solid var(--border); border-radius:16px; padding:1.75rem 1.5rem; box-shadow:0 12px 32px rgba(0,0,0,.08); }
        .sa-brand { display:flex; align-items:center; justify-content:space-between; margin-bottom:1rem; padding-bottom:.85rem; border-bottom:1px solid var(--border); }
        .sa-logo { font-weight:800; letter-spacing:.12em; font-size:.95rem; color:var(--text); }
        .sa-logo span { color:var(--gold); }
        .sa-title { margin:0 0 .35rem; font-size:1.35rem; font-weight:700; }
        .sa-sub { margin:0 0 1.25rem; color:var(--muted); font-size:.9rem; }
        .sa-field { display:grid; gap:.35rem; margin-bottom:.95rem; }
        .sa-field label { font-size:.88rem; font-weight:600; }
        .sa-input { width:100%; min-height:44px; padding:.6rem .85rem; border:1px solid var(--border); border-radius:10px; background:var(--bg); color:var(--text); font-size:.96rem; }
        .sa-input:focus { outline:2px solid var(--gold); outline-offset:1px; border-color:var(--gold); }
        .sa-pw-wrap { position:relative; display:flex; align-items:center; direction:ltr; }
        .sa-pw-wrap .sa-input { padding-inline-end:4.4rem; }
        .sa-pw-toggle { position:absolute; right:.45rem; background:transparent; border:0; color:var(--gold); font-weight:700; font-size:.82rem; cursor:pointer; padding:.35rem .5rem; }
        .sa-btn { width:100%; min-height:46px; border:0; border-radius:10px; background:var(--text); color:var(--surface); font-size:.98rem; font-weight:700; cursor:pointer; margin-top:.35rem; }
        .sa-btn:hover { opacity:.92; }
        .sa-btn:disabled { opacity:.6; cursor:not-allowed; }
        .sa-link { color:var(--gold); text-decoration:none; font-size:.88rem; font-weight:600; }
        .sa-link:hover { text-decoration:underline; }
        .sa-alert { padding:.75rem .9rem; border-radius:10px; font-size:.88rem; margin-bottom:1rem; border:1px solid transparent; }
        .sa-alert--err { background:var(--danger-bg); color:var(--danger); border-color:var(--danger); }
        .sa-alert--ok { background:var(--ok-bg); color:var(--ok); border-color:var(--ok); }
        .sa-footer { display:flex; justify-content:space-between; align-items:center; margin-top:1.15rem; gap:.5rem; flex-wrap:wrap; }
        .sa-code-box { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size:.92rem; background:var(--bg); border:1px dashed var(--gold); border-radius:8px; padding:.65rem; word-break:break-all; direction:ltr; text-align:left; }
        .sa-codes { display:grid; grid-template-columns:repeat(2, 1fr); gap:.45rem; margin:.75rem 0; }
        .sa-langs { display:flex; gap:.45rem; font-size:.78rem; }
        .sa-langs form { display:inline; }
        .sa-langs button { background:transparent; border:1px solid var(--border); color:var(--muted); border-radius:6px; padding:.15rem .4rem; cursor:pointer; font-size:.76rem; }
        .sa-langs button.active { border-color:var(--gold); color:var(--gold); font-weight:700; }
    </style>
</head>
<body>
    <main class="sa-card">
        <div class="sa-brand">
            <div class="sa-logo">{{ 'BLACK' }} <span>{{ '&' }}</span> {{ 'WHITE' }}</div>
            <div class="sa-langs">
                @foreach (['ar' => 'ع', 'en' => 'EN', 'he' => 'ע'] as $code => $label)
                    <form method="post" action="{{ route('locale.update') }}">
                        @csrf
                        <input type="hidden" name="locale" value="{{ $code }}">
                        <button type="submit" class="{{ app()->getLocale() === $code ? 'active' : '' }}">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </div>

        @if (session('notice'))
            <div class="sa-alert sa-alert--ok" role="status">{{ session('notice') }}</div>
        @endif
        @if ($errors->any())
            <div class="sa-alert sa-alert--err" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>
    <script>
        document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = btn.parentElement.querySelector('input');
                if (!input) return;
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.textContent = show ? btn.dataset.hide : btn.dataset.show;
            });
        });
        document.querySelectorAll('form[data-sa-submit]').forEach(function (form) {
            form.addEventListener('submit', function () {
                var btn = form.querySelector('button[type="submit"]');
                if (btn && !btn.disabled) {
                    btn.disabled = true;
                    if (btn.dataset.loading) btn.textContent = btn.dataset.loading;
                }
            });
        });
    </script>
</body>
</html>
