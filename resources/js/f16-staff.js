function initStaffCustomers() {
    const root = document.querySelector('[data-f16-staff]');
    if (!root) return;

    const csrf = root.dataset.csrf;
    const copiedText = root.dataset.copiedText || 'Copied';
    const toast = root.querySelector('[data-f16-staff-toast]');
    const listPane = root.querySelector('[data-f16-staff-list]');
    const detailPane = root.querySelector('[data-f16-staff-detail]');
    const searchForm = root.querySelector('[data-f16-staff-search-form]');
    const qInput = root.querySelector('[data-f16-staff-q]');
    const statusSelect = root.querySelector('[data-f16-staff-status]');

    let listAbort = null;
    let detailAbort = null;
    let debounceTimer = null;

    const notify = (msg, isError = false) => {
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.toggle('is-error', isError);
        toast.hidden = false;
    };

    const loadList = async (url) => {
        if (!listPane) return;
        listAbort?.abort();
        listAbort = new AbortController();
        try {
            const res = await fetch(url, {
                headers: { 'X-BW-Partial': '1', Accept: 'text/html' },
                signal: listAbort.signal,
            });
            if (!res.ok) return;
            listPane.innerHTML = await res.text();
            history.replaceState(null, '', url);
        } catch (err) {
            if (err.name !== 'AbortError') {
                window.location.assign(url);
            }
        }
    };

    const currentFilterUrl = () => {
        const url = new URL(root.dataset.listUrl, window.location.origin);
        if (qInput?.value.trim()) url.searchParams.set('q', qInput.value.trim());
        if (statusSelect?.value && statusSelect.value !== 'all') url.searchParams.set('status', statusSelect.value);
        return url.toString();
    };

    qInput?.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => loadList(currentFilterUrl()), 300);
    });

    statusSelect?.addEventListener('change', () => {
        clearTimeout(debounceTimer);
        loadList(currentFilterUrl());
    });

    searchForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        clearTimeout(debounceTimer);
        loadList(currentFilterUrl());
    });

    const loadDetail = async (url) => {
        if (!detailPane) return;
        detailAbort?.abort();
        detailAbort = new AbortController();
        try {
            const res = await fetch(url, {
                headers: { 'X-BW-Partial': '1', Accept: 'application/json' },
                signal: detailAbort.signal,
            });
            if (!res.ok) return;
            const payload = await res.json();
            if (payload.html) {
                detailPane.innerHTML = payload.html;
            }
        } catch (err) {
            if (err.name !== 'AbortError') window.location.assign(url);
        }
    };

    root.addEventListener('click', async (event) => {
        const openBtn = event.target.closest('[data-f16-staff-open]');
        if (openBtn) {
            event.preventDefault();
            loadDetail(openBtn.dataset.f16StaffOpen);
            return;
        }

        const pageLink = event.target.closest('[data-f16-staff-pagination] a');
        if (pageLink) {
            event.preventDefault();
            loadList(pageLink.href);
            return;
        }

        const copyBtn = event.target.closest('[data-copy-text]');
        if (copyBtn) {
            try {
                await navigator.clipboard.writeText(copyBtn.dataset.copyText || '');
                notify(copiedText, false);
            } catch {
                notify(copyBtn.dataset.copyText || '', false);
            }
            return;
        }

        const copyOnce = event.target.closest('[data-copy-once]');
        if (copyOnce) {
            const input = copyOnce.closest('[data-f16-once-dynamic]')?.querySelector('[data-once-url]');
            if (input?.value) {
                try {
                    await navigator.clipboard.writeText(input.value);
                    notify(copiedText, false);
                } catch {
                    input.select();
                }
            }
        }
    });

    root.addEventListener('submit', async (event) => {
        const recForm = event.target.closest('[data-f16-staff-recovery]');
        if (recForm) {
            event.preventDefault();
            const btn = recForm.querySelector('button[type="submit"]');
            btn.disabled = true;
            try {
                const res = await fetch(recForm.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: new FormData(recForm),
                });
                const payload = await res.json();
                if (res.ok && payload.url) {
                    const box = detailPane.querySelector('[data-f16-once-dynamic]');
                    if (box) {
                        box.querySelector('[data-once-url]').value = payload.url;
                        box.querySelector('[data-once-expires]').textContent = payload.expires_at || '';
                        box.hidden = false;
                    }
                    recForm.reset();
                    notify(payload.message || '', false);
                } else {
                    const firstErr = Object.values(payload.errors || {})[0]?.[0] || payload.message || '';
                    notify(firstErr, true);
                }
            } finally {
                btn.disabled = false;
            }
            return;
        }

        const mutForm = event.target.closest('[data-f16-staff-mutation]');
        if (mutForm) {
            event.preventDefault();
            const btn = mutForm.querySelector('button[type="submit"]');
            btn.disabled = true;
            try {
                const res = await fetch(mutForm.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: new FormData(mutForm),
                });
                const payload = await res.json();
                if (res.ok) {
                    if (payload.html && detailPane) detailPane.innerHTML = payload.html;
                    notify(payload.message || '', false);
                    if (root.dataset.listUrl) loadList(currentFilterUrl());
                } else {
                    const firstErr = Object.values(payload.errors || {})[0]?.[0] || payload.message || '';
                    notify(firstErr, true);
                }
            } finally {
                btn.disabled = false;
            }
        }
    });
}

initStaffCustomers();
