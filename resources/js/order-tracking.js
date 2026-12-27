import { isBrowserOffline, isLoopbackOrigin } from './network-state';

document.querySelectorAll('[data-track-poll]').forEach((section) => {
    const stale = section.querySelector('[data-track-stale]');
    let timer = null;
    let inFlight = false;
    let etag = null;
    let terminal = section.dataset.trackTerminal === '1';
    let delay = 45000;
    const schedule = () => {
        clearTimeout(timer);
        if (!terminal && !document.hidden && !isBrowserOffline()) timer = setTimeout(refresh, delay);
    };
    const refresh = async () => {
        if (inFlight || document.hidden || isBrowserOffline()) return;
        inFlight = true;
        try {
            const headers = { Accept: 'application/json' };
            if (etag) headers['If-None-Match'] = etag;
            const response = await fetch(section.dataset.trackPoll, { headers, cache: 'no-store' });
            if (response.status === 304) { stale.hidden = true; delay = 45000; return; }
            if (!response.ok) throw new Error('tracking refresh failed');
            etag = response.headers.get('ETag');
            const data = await response.json();
            section.querySelector('[data-track-status]').textContent = data.status;
            section.querySelector('[data-track-payment]').textContent = data.payment_status;
            const history = section.querySelector('[data-track-history]');
            history.replaceChildren(...data.history.map((entry) => {
                const item = document.createElement('li');
                item.textContent = `${entry.at} — ${entry.label}`;
                return item;
            }));
            stale.hidden = true;
            terminal = data.terminal;
            delay = 45000;
        } catch { stale.hidden = false; delay = Math.min(delay * 2, 180000); }
        finally { inFlight = false; schedule(); }
    };
    section.querySelector('[data-track-retry]').addEventListener('click', refresh);
    document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else { refresh(); schedule(); } });
    window.addEventListener('online', refresh);
    window.addEventListener('offline', () => {
        if (isLoopbackOrigin()) return;
        clearTimeout(timer);
        stale.hidden = false;
    });
    schedule();
});
