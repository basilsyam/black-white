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
    const rejectModal = root.querySelector('[data-f16-reject-modal]');
    const rejectForm = rejectModal?.querySelector('[data-f16-reject-form]');
    const rejectBusiness = rejectModal?.querySelector('[data-f16-reject-business]');
    const rejectRef = rejectModal?.querySelector('[data-f16-reject-ref]');
    const rejectVersion = rejectModal?.querySelector('[data-f16-reject-version]');
    const rejectReason = rejectModal?.querySelector('[data-f16-reject-reason]');
    const rejectPassword = rejectModal?.querySelector('[data-f16-reject-password]');
    const rejectError = rejectModal?.querySelector('[data-f16-reject-error]');
    const rejectSubmit = rejectModal?.querySelector('[data-f16-reject-submit]');

    const closeRejectModal = () => {
        if (!rejectModal) return;
        if (rejectReason) rejectReason.value = '';
        if (rejectPassword) {
            rejectPassword.value = '';
            rejectPassword.type = 'password';
        }
        if (rejectError) {
            rejectError.textContent = '';
            rejectError.hidden = true;
        }
        if (rejectModal.open) rejectModal.close();
    };

    rejectModal?.addEventListener('cancel', (e) => {
        e.preventDefault();
        closeRejectModal();
    });

    rejectModal?.querySelectorAll('[data-f16-reject-close]').forEach((btn) => {
        btn.addEventListener('click', closeRejectModal);
    });

    rejectForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!rejectForm.action || !rejectSubmit) return;
        const reasonVal = (rejectReason?.value || '').trim();
        if (!reasonVal) {
            if (rejectError) {
                rejectError.textContent = rejectForm.dataset.reasonRequired || 'Reason is required';
                rejectError.hidden = false;
            }
            rejectReason?.focus();
            return;
        }
        if (rejectError) {
            rejectError.textContent = '';
            rejectError.hidden = true;
        }
        rejectSubmit.disabled = true;
        try {
            const body = new FormData(rejectForm);
            body.set('reason', reasonVal);
            body.set('decision', 'rejected');
            const res = await fetch(rejectForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body,
            });
            const payload = await res.json();
            if (res.ok) {
                if (payload.counts) syncCounts(payload.counts);
                if (payload.html && detailPane) detailPane.innerHTML = payload.html;
                closeRejectModal();
                notify(payload.message || '', false);
                if (root.dataset.listUrl) await loadList(currentFilterUrl());
            } else {
                const firstErr = Object.values(payload.errors || {})[0]?.[0] || payload.message || '';
                if (rejectError) {
                    rejectError.textContent = firstErr;
                    rejectError.hidden = false;
                }
            }
        } catch {
            if (rejectError) {
                rejectError.textContent = root.dataset.errorText || 'Error';
                rejectError.hidden = false;
            }
        } finally {
            rejectSubmit.disabled = false;
        }
    });

    let listAbort = null;
    let detailAbort = null;
    let debounceTimer = null;
    let toastTimer = null;

    const notify = (msg, isError = false) => {
        if (!toast) return;
        clearTimeout(toastTimer);
        toast.textContent = msg;
        toast.classList.toggle('is-error', isError);
        toast.hidden = false;
        if (!isError) {
            toastTimer = setTimeout(() => {
                toast.hidden = true;
            }, 4500);
        }
    };

    const syncCounts = (counts) => {
        if (!counts || typeof counts !== 'object') return;
        root.querySelectorAll('[data-f16-status-pill]').forEach((pill) => {
            const key = pill.dataset.f16StatusPill;
            const countEl = pill.querySelector('[data-f16-pill-count]');
            if (key && countEl && Object.prototype.hasOwnProperty.call(counts, key)) {
                countEl.textContent = String(counts[key]);
            }
        });
    };

    const syncActivePill = (status) => {
        const value = status || 'all';
        root.querySelectorAll('[data-f16-status-pill]').forEach((pill) => {
            pill.classList.toggle('is-active', pill.dataset.f16StatusPill === value);
        });
    };

    const loadList = async (url) => {
        if (!listPane) return;
        listAbort?.abort();
        listAbort = new AbortController();
        try {
            const res = await fetch(url, {
                headers: { 'X-BW-Partial': '1', Accept: 'application/json' },
                signal: listAbort.signal,
            });
            if (!res.ok) return;
            const contentType = res.headers.get('content-type') || '';
            if (contentType.includes('application/json')) {
                const payload = await res.json();
                if (typeof payload.html === 'string') {
                    listPane.innerHTML = payload.html;
                }
                if (payload.counts) {
                    syncCounts(payload.counts);
                }
            } else {
                listPane.innerHTML = await res.text();
            }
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
        syncActivePill(statusSelect.value);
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
        const rejectBtn = event.target.closest('[data-f16-open-reject-modal]');
        if (rejectBtn && rejectModal && rejectForm) {
            event.preventDefault();
            rejectForm.action = rejectBtn.dataset.rejectUrl || '';
            if (rejectVersion) rejectVersion.value = rejectBtn.dataset.rejectVersion || '';
            if (rejectBusiness) rejectBusiness.textContent = rejectBtn.dataset.rejectBusiness || '';
            if (rejectRef) rejectRef.textContent = rejectBtn.dataset.rejectReference || '';
            if (rejectReason) rejectReason.value = '';
            if (rejectPassword) {
                rejectPassword.value = '';
                rejectPassword.type = 'password';
            }
            if (rejectError) {
                rejectError.textContent = '';
                rejectError.hidden = true;
            }
            rejectModal.showModal();
            rejectReason?.focus();
            return;
        }

        const pill = event.target.closest('[data-f16-status-pill]');
        if (pill && pill.href) {
            event.preventDefault();
            clearTimeout(debounceTimer);
            const nextStatus = pill.dataset.f16StatusPill || 'all';
            if (statusSelect) statusSelect.value = nextStatus;
            syncActivePill(nextStatus);
            const url = new URL(pill.href, window.location.origin);
            if (qInput?.value.trim()) url.searchParams.set('q', qInput.value.trim());
            loadList(url.toString());
            return;
        }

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

        const copyText = async (text) => {
            if (navigator.clipboard && window.isSecureContext) {
                try {
                    await navigator.clipboard.writeText(text);
                    return true;
                } catch {}
            }
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, text.length);
            let ok = false;
            try { ok = document.execCommand('copy'); } catch {}
            ta.remove();
            return ok;
        };

        const flashCopied = (btn) => {
            if (!btn.dataset.origLabel) btn.dataset.origLabel = btn.textContent;
            btn.textContent = `✓ ${copiedText}`;
            setTimeout(() => { btn.textContent = btn.dataset.origLabel; }, 1800);
        };

        const copyBtn = event.target.closest('[data-copy-text]');
        if (copyBtn) {
            const text = copyBtn.dataset.copyText || '';
            const ok = await copyText(text);
            if (ok) flashCopied(copyBtn);
            notify(ok ? copiedText : text, false);
            return;
        }

        const copyOnce = event.target.closest('[data-copy-once]');
        if (copyOnce) {
            const input = copyOnce.closest('[data-f16-once-dynamic]')?.querySelector('[data-once-url]');
            if (input?.value) {
                const ok = await copyText(input.value);
                if (ok) flashCopied(copyOnce);
                else input.select();
                notify(ok ? copiedText : input.value, false);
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
            const submitter = event.submitter instanceof HTMLElement ? event.submitter : null;
            const btns = Array.from(mutForm.querySelectorAll('button[type="submit"]'));
            btns.forEach((b) => { b.disabled = true; });
            try {
                const body = new FormData(mutForm, submitter || undefined);
                if (submitter && submitter.name && !body.has(submitter.name)) {
                    body.append(submitter.name, submitter.value);
                }
                const res = await fetch(mutForm.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body,
                });
                const payload = await res.json();
                if (res.ok) {
                    if (payload.counts) syncCounts(payload.counts);
                    if (payload.html && detailPane) detailPane.innerHTML = payload.html;
                    mutForm.querySelectorAll('input[type="password"], input[name="reason"]').forEach((el) => {
                        el.value = '';
                    });
                    notify(payload.message || '', false);
                    if (root.dataset.listUrl) await loadList(currentFilterUrl());
                } else {
                    const firstErr = Object.values(payload.errors || {})[0]?.[0] || payload.message || '';
                    notify(firstErr, true);
                }
            } catch {
                notify(root.dataset.errorText || 'Error', true);
            } finally {
                btns.forEach((b) => { b.disabled = false; });
            }
        }
    });
}

initStaffCustomers();
