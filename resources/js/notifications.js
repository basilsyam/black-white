document.querySelectorAll('[data-notification-bell]').forEach((bell) => {
    const pollUrl = bell.dataset.pollUrl;
    const badge = bell.querySelector('[data-notification-count]');
    const intervalMs = Math.max(5000, Number(bell.dataset.interval || 15000));

    if (!pollUrl || !badge) return;

    let timer = null;
    let controller = null;
    let seq = 0;

    const refresh = async () => {
        if (document.hidden) return;
        const currentSeq = ++seq;
        controller?.abort();
        controller = new AbortController();

        try {
            const res = await fetch(pollUrl, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (!res.ok || currentSeq !== seq) return;
            const data = await res.json();
            if (currentSeq !== seq) return;
            badge.textContent = String(data.unread_count ?? 0);
        } catch {
            // Silent retry on next interval
        }
    };

    const start = () => {
        if (timer !== null || document.hidden) return;
        timer = setInterval(refresh, intervalMs);
    };

    const stop = () => {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    };

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stop();
            controller?.abort();
        } else {
            refresh();
            start();
        }
    });

    start();
});
