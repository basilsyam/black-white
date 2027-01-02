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
    const actionModal = root.querySelector('[data-f16-action-modal]');
    const actionForm = actionModal?.querySelector('[data-f16-action-form]');
    const actionTitle = actionModal?.querySelector('[data-f16-action-title]');
    const actionBusiness = actionModal?.querySelector('[data-f16-action-business]');
    const actionRef = actionModal?.querySelector('[data-f16-action-ref]');
    const actionDecision = actionModal?.querySelector('[data-f16-action-decision]');
    const actionVersion = actionModal?.querySelector('[data-f16-action-version]');
    const actionReasonWrap = actionModal?.querySelector('[data-f16-action-reason-wrap]');
    const actionReasonLabel = actionModal?.querySelector('[data-f16-action-reason-label]');
    const actionReasonNote = actionModal?.querySelector('[data-f16-action-reason-note]');
    const actionReason = actionModal?.querySelector('[data-f16-action-reason]');
    const actionPassword = actionModal?.querySelector('[data-f16-action-password]');
    const actionError = actionModal?.querySelector('[data-f16-action-error]');
    const actionSubmit = actionModal?.querySelector('[data-f16-action-submit]');
    let requireActionReason = false;

    const closeActionModal = () => {
        if (!actionModal) return;
        if (actionReason) actionReason.value = '';
        if (actionPassword) {
            actionPassword.value = '';
            actionPassword.type = 'password';
        }
        if (actionError) {
            actionError.textContent = '';
            actionError.hidden = true;
        }
        if (actionModal.open) actionModal.close();
    };

    actionModal?.addEventListener('cancel', (e) => {
        e.preventDefault();
        closeActionModal();
    });

    actionModal?.querySelectorAll('[data-f16-action-close]').forEach((btn) => {
        btn.addEventListener('click', closeActionModal);
    });

    actionForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!actionForm.action || !actionSubmit) return;
        const reasonVal = (actionReason?.value || '').trim();
        if (requireActionReason && !reasonVal) {
            if (actionError) {
                actionError.textContent = actionForm.dataset.reasonRequired || 'Reason is required';
                actionError.hidden = false;
            }
            actionReason?.focus();
            return;
        }
        if (actionError) {
            actionError.textContent = '';
            actionError.hidden = true;
        }
        actionSubmit.disabled = true;
        try {
            const body = new FormData(actionForm);
            if (requireActionReason) {
                body.set('reason', reasonVal);
            } else {
                body.delete('reason');
            }
            if (!actionDecision?.value) body.delete('decision');
            if (!actionVersion?.value) body.delete('version');
            const res = await fetch(actionForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body,
            });
            const payload = await res.json();
            if (res.ok) {
                if (payload.counts) syncCounts(payload.counts);
                if (payload.html && detailPane) detailPane.innerHTML = payload.html;
                closeActionModal();
                notify(payload.message || '', false);
                if (root.dataset.listUrl) await loadList(currentFilterUrl());
            } else {
                const firstErr = Object.values(payload.errors || {})[0]?.[0] || payload.message || '';
                if (actionError) {
                    actionError.textContent = firstErr;
                    actionError.hidden = false;
                }
            }
        } catch {
            if (actionError) {
                actionError.textContent = root.dataset.errorText || 'Error';
                actionError.hidden = false;
            }
        } finally {
            actionSubmit.disabled = false;
        }
    });

    let listAbort = null;
    let detailAbort = null;
    let debounceTimer = null;
    let toastTimer = null;

    const notify = (msg, isError = false) => {
        if (!msg) return;
        if (window.bwAlerts && typeof window.bwAlerts.toast === 'function') {
            window.bwAlerts.toast(isError ? 'error' : 'success', msg);
            return;
        }
        if (!toast) return;
        clearTimeout(toastTimer);
        toast.textContent = msg;
        toast.classList.toggle('is-error', isError);
        toast.hidden = false;
        toastTimer = setTimeout(() => {
            toast.hidden = true;
        }, isError ? 8000 : 4500);
    };

    const scrollToDetailIfNeeded = (el) => {
        if (!el) return;
        const rect = el.getBoundingClientRect();
        const headerOffset = 80;
        const comfortablyVisible = rect.top >= headerOffset && rect.top < window.innerHeight * 0.6;
        if (comfortablyVisible) return;
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        el.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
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

    const loadDetail = async (url, triggerEl = null) => {
        if (!detailPane) return;
        detailAbort?.abort();
        detailAbort = new AbortController();
        detailPane.setAttribute('aria-busy', 'true');
        if (listPane) {
            listPane.querySelectorAll('.is-selected').forEach((row) => {
                row.classList.remove('is-selected');
                row.removeAttribute('aria-selected');
            });
            const row = triggerEl?.closest('tr, .f16-staff-card, li');
            if (row) {
                row.classList.add('is-selected');
                row.setAttribute('aria-selected', 'true');
            }
        }
        try {
            const res = await fetch(url, {
                headers: { 'X-BW-Partial': '1', Accept: 'application/json' },
                signal: detailAbort.signal,
            });
            if (!res.ok) return;
            const payload = await res.json();
            if (payload.html) {
                detailPane.innerHTML = payload.html;
                scrollToDetailIfNeeded(detailPane);
            }
        } catch (err) {
            if (err.name !== 'AbortError') window.location.assign(url);
        } finally {
            detailPane.removeAttribute('aria-busy');
        }
    };

    root.addEventListener('click', async (event) => {
        const actionBtn = event.target.closest('[data-f16-open-action-modal]');
        if (actionBtn && actionModal && actionForm) {
            event.preventDefault();
            actionForm.action = actionBtn.dataset.actionUrl || '';
            if (actionTitle) actionTitle.textContent = actionBtn.dataset.actionTitle || '';
            if (actionBusiness) actionBusiness.textContent = actionBtn.dataset.actionBusiness || '';
            if (actionRef) actionRef.textContent = actionBtn.dataset.actionReference || '';
            if (actionDecision) actionDecision.value = actionBtn.dataset.actionDecision || '';
            if (actionVersion) actionVersion.value = actionBtn.dataset.actionVersion || '';
            const showReason = actionBtn.dataset.actionShowReason === '1';
            requireActionReason = actionBtn.dataset.actionRequireReason === '1';
            if (actionReasonWrap) actionReasonWrap.hidden = !showReason;
            if (actionReasonLabel && actionBtn.dataset.actionReasonLabel) {
                actionReasonLabel.textContent = actionBtn.dataset.actionReasonLabel;
            }
            if (actionReasonNote) {
                const note = actionBtn.dataset.actionReasonNote || '';
                actionReasonNote.textContent = note;
                actionReasonNote.hidden = !note;
            }
            if (actionReason) {
                actionReason.value = '';
                actionReason.required = requireActionReason;
            }
            if (actionPassword) {
                actionPassword.value = '';
                actionPassword.type = 'password';
            }
            if (actionError) {
                actionError.textContent = '';
                actionError.hidden = true;
            }
            if (actionSubmit) {
                actionSubmit.textContent = actionBtn.dataset.actionConfirmLabel || '';
                actionSubmit.className = actionBtn.dataset.actionBtnClass || 'f16-staff-btn-primary';
            }
            actionModal.showModal();
            if (showReason) actionReason?.focus();
            else actionPassword?.focus();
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
            loadDetail(openBtn.dataset.f16StaffOpen, openBtn);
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
