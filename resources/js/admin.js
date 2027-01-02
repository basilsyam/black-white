import './ui-alerts';
import { request, extractErrorMessage } from './bw-async';
import './offer-admin';
import './promotional-offer-admin';
import './phone-field';
import './f08-admin';
import './f16-staff';
import './f19-resilience';
import './order-editor';
import './admin-search-suggestions';
import './password-toggle';
import './homepage-sections';
const root = document.documentElement;

const setTheme = (theme) => {
    root.dataset.theme = theme;
    try { localStorage.setItem('bw.theme.v1', theme); } catch {}
    document.querySelectorAll('[data-admin-theme]').forEach((button) => {
        button.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
    });
};

document.querySelectorAll('[data-admin-theme]').forEach((button) => {
    button.addEventListener('click', () => setTheme(root.dataset.theme === 'dark' ? 'light' : 'dark'));
});
setTheme(root.dataset.theme === 'dark' ? 'dark' : 'light');

const dashboardFilter = document.querySelector('[data-dashboard-filter]');
if (dashboardFilter) {
    const period = dashboardFilter.querySelector('select[name="period"]');
    const dates = [...dashboardFilter.querySelectorAll('[data-dashboard-date]')];
    const syncDates = () => {
        const custom = period?.value === 'custom';
        dates.forEach((label) => {
            label.hidden = !custom;
            const input = label.querySelector('input');
            if (input) input.disabled = !custom;
        });
    };
    period?.addEventListener('change', syncDates);
    syncDates();
}

const sidebarState = () => {
    try { return localStorage.getItem('bw.admin.sidebar.v1') === 'collapsed'; } catch { return false; }
};
const setSidebar = (collapsed) => {
    root.dataset.adminSidebar = collapsed ? 'collapsed' : 'expanded';
    try { localStorage.setItem('bw.admin.sidebar.v1', collapsed ? 'collapsed' : 'expanded'); } catch {}
    document.querySelectorAll('[data-admin-sidebar-toggle]').forEach((button) => {
        button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    });
};
setSidebar(sidebarState());
document.querySelectorAll('[data-admin-sidebar-toggle]').forEach((button) => {
    button.addEventListener('click', () => setSidebar(root.dataset.adminSidebar !== 'collapsed'));
});

const drawer = document.querySelector('#admin-mobile-drawer');
const drawerOpen = document.querySelector('[data-admin-drawer-open]');
const drawerClose = document.querySelector('[data-admin-drawer-close]');
if (drawer && drawerOpen && drawerClose) {
    drawerOpen.addEventListener('click', () => {
        drawer.showModal();
        drawerOpen.setAttribute('aria-expanded', 'true');
        drawerClose.focus();
    });
    drawerClose.addEventListener('click', () => drawer.close());
    drawer.addEventListener('close', () => drawerOpen.setAttribute('aria-expanded', 'false'));
    drawer.addEventListener('click', (event) => {
        if (event.target === drawer) drawer.close();
    });
}

document.querySelectorAll('.admin-content table').forEach((table) => {
    if (!table.parentElement?.classList.contains('admin-table-scroll')) {
        const wrapper = document.createElement('div');
        wrapper.className = 'admin-table-scroll';
        wrapper.tabIndex = 0;
        wrapper.setAttribute('role', 'region');
        wrapper.setAttribute('aria-label', table.getAttribute('aria-label') || 'Data table');
        table.before(wrapper);
        wrapper.append(table);
    }
});

document.querySelectorAll('form').forEach((form) => {
    if (form.matches('[data-no-pending], [data-wholesale-settings-form], [data-offer-command], [data-offer-form], [data-offer-filter], [data-loyalty-filter-form], [data-loyalty-adjust-form], [data-loyalty-settings-form], [data-f16-staff-search-form], [data-f16-staff-recovery], [data-f16-staff-mutation], [data-picks-toggle-form], [data-brand-ajax], [data-category-ajax], [data-async-product-form], [data-inline-image-form], [data-coupon-status-form]')) {
        return;
    }
    const isPost = (form.method || 'get').toLowerCase() === 'post';
    form.addEventListener('submit', (event) => {
        if (!isPost || form.hasAttribute('data-no-pending') || form.matches('[data-coupon-status-form], :has([data-catalog-locales])')) return;
        if (event.defaultPrevented) return;
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';
        const submitter = event.submitter;
        if (submitter) {
            submitter.disabled = true;
            submitter.classList.add('is-pending');
            submitter.setAttribute('aria-busy', 'true');
        }
    });
    form.addEventListener('invalid', () => {
        delete form.dataset.submitting;
        form.querySelectorAll('button.is-pending').forEach((btn) => {
            btn.disabled = false;
            btn.classList.remove('is-pending');
            btn.removeAttribute('aria-busy');
        });
    }, true);
});
document.querySelectorAll('[data-wholesale-settings-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const submitBtn = form.querySelector('[type="submit"]');
        const feedback = form.parentElement?.querySelector('[data-ws-feedback]');
        form.querySelectorAll('[data-ws-error]').forEach((el) => {
            el.textContent = '';
            el.hidden = true;
        });
        if (feedback) {
            feedback.hidden = true;
            feedback.textContent = '';
        }

        try {
            const { skipped, data } = await request(form.action, {
                method: 'POST',
                body: new FormData(form),
                lockTarget: form,
                loadingButton: submitBtn,
            });
            if (skipped) return;

            const versionInput = form.querySelector('[name="version"]');
            if (versionInput && data?.version !== undefined) versionInput.value = String(data.version);

            const enabledInput = form.querySelector('[name="is_enabled"]');
            if (enabledInput && data?.is_enabled !== undefined) enabledInput.checked = Boolean(data.is_enabled);

            const minInput = form.querySelector('[name="min_order_ils"]');
            if (minInput && data?.min_order_agorot !== undefined) minInput.value = (Number(data.min_order_agorot) / 100).toFixed(2);

            const limitInput = form.querySelector('[name="retail_perfume_limit"]');
            if (limitInput && data?.retail_perfume_limit !== undefined) limitInput.value = String(data.retail_perfume_limit);

            const pwInput = form.querySelector('[name="staff_password"]');
            if (pwInput) pwInput.value = '';

            if (feedback) {
                feedback.className = 'bw-alert bw-alert--success';
                feedback.textContent = data?.message || '';
                feedback.hidden = false;
            }
        } catch (error) {
            if (error?.errors) {
                const firstKey = Object.keys(error.errors)[0];
                Object.entries(error.errors).forEach(([field, msgs]) => {
                    const errEl = form.querySelector(`[data-ws-error="${field}"]`);
                    if (errEl) {
                        errEl.textContent = Array.isArray(msgs) ? msgs[0] : String(msgs);
                        errEl.hidden = false;
                    }
                });
                form.querySelector(`[name="${firstKey}"]`)?.focus();
            }
            if (feedback) {
                feedback.className = 'bw-alert bw-alert--error';
                feedback.textContent = extractErrorMessage(error, form.dataset.error);
                feedback.hidden = false;
            }
        }
    });
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
        delete form.dataset.submitting;
        form.querySelectorAll('button.is-pending').forEach((btn) => {
            btn.disabled = false;
            btn.classList.remove('is-pending');
            btn.removeAttribute('aria-busy');
        });
    });
});

document.querySelectorAll('input[type="file"][accept*="image"]').forEach((input) => {
    input.addEventListener('change', () => {
        let preview = input.parentElement?.querySelector('.admin-image-preview');
        if (!preview) {
            preview = document.createElement('div');
            preview.className = 'admin-image-preview';
            preview.setAttribute('aria-live', 'polite');
            input.insertAdjacentElement('afterend', preview);
        }
        preview.replaceChildren();
        [...(input.files || [])].forEach((file) => {
            const image = document.createElement('img');
            image.alt = file.name;
            image.src = URL.createObjectURL(file);
            image.addEventListener('load', () => URL.revokeObjectURL(image.src), { once: true });
            preview.append(image);
        });
    });
});

document.querySelectorAll('[data-admin-media-order]').forEach((list) => {
    let dragged;
    const syncOrder = () => {
        const inputs = list.parentElement?.querySelector('[data-admin-media-order-inputs]');
        if (!inputs) return;
        inputs.replaceChildren();
        [...list.querySelectorAll('[data-image-id]')].forEach((node) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'order[]';
            input.value = node.dataset.imageId;
            inputs.append(input);
        });
    };
    syncOrder();
    list.querySelectorAll('[draggable="true"]').forEach((item) => {
        item.addEventListener('dragstart', () => {
            dragged = item;
            item.classList.add('is-dragging');
        });
        item.addEventListener('dragend', () => {
            item.classList.remove('is-dragging');
            dragged = null;
            syncOrder();
        });
        item.addEventListener('dragover', (event) => event.preventDefault());
        item.addEventListener('drop', (event) => {
            event.preventDefault();
            if (!dragged || dragged === item) return;
            const rect = item.getBoundingClientRect();
            const before = event.clientY < rect.top + rect.height / 2;
            item.parentElement?.insertBefore(dragged, before ? item : item.nextSibling);
        });
    });
});

document.querySelectorAll('input[type="search"][name="q"]:not([data-f16-staff-q]), [data-admin-debounce]').forEach((input) => {
    let timer;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => input.form?.requestSubmit(), Number(input.dataset.adminDebounce || 400));
    });
});

/* Live English slug placeholder hints for catalog forms */
document.querySelectorAll('form:has([data-catalog-locales])').forEach((form) => {
    const slugEnInput = form.querySelector('[data-catalog-slug="en"]');
    const nameEnInput = form.querySelector('[data-catalog-name="en"]');
    const nameInputs = [...form.querySelectorAll('[data-catalog-name]')];
    const defaultSlugPlaceholder = slugEnInput?.getAttribute('placeholder') || '';

    const toEnglishSlug = (str) => str
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/&/g, ' and ')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    const syncPreviews = () => {
        const primarySource = nameEnInput?.value.trim()
            || nameInputs.map((el) => el.value.trim()).find(Boolean)
            || '';

        if (slugEnInput && !slugEnInput.value) {
            const s = toEnglishSlug(primarySource);
            slugEnInput.placeholder = s || defaultSlugPlaceholder;
        }
    };

    nameInputs.forEach((input) => input.addEventListener('input', syncPreviews));
    syncPreviews();
});

/* Unified AJAX save for brand and category forms (DRY) */
document.querySelectorAll('[data-brand-ajax], [data-category-ajax]').forEach((form) => {
    const isBrand = form.hasAttribute('data-brand-ajax');
    const isCreate = (isBrand ? form.dataset.brandCreate : form.dataset.categoryCreate) === '1';
    const status = document.querySelector(isBrand ? '[data-brand-save-status]' : '[data-category-save-status]');
    const button = form.querySelector('button[type="submit"]');
    let saving = false;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || !form.reportValidity()) return;
        saving = true;
        if (button) { button.disabled = true; button.classList.add('is-pending'); button.setAttribute('aria-busy', 'true'); }
        if (status) { status.hidden = true; status.className = ''; }
        form.querySelectorAll('[aria-invalid="true"]').forEach((input) => input.removeAttribute('aria-invalid'));

        try {
            const csrfToken = form.querySelector('[name="_token"]')?.value || '';
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const payload = response.status === 204 ? null : await response.json().catch(() => null);
            if (!response.ok) {
                const [name, messages] = Object.entries(payload?.errors || {})[0] || [];
                const input = name ? form.elements.namedItem(name) : null;
                if (input instanceof HTMLElement) { input.setAttribute('aria-invalid', 'true'); input.focus(); }
                if (status) {
                    status.textContent = messages?.[0] || payload?.message || form.dataset.errorText;
                    status.className = 'admin-alert admin-alert-error';
                    status.hidden = false;
                    if (!input) status.focus();
                }
                return;
            }
            if (isCreate) {
                form.reset();
                form.querySelector('[name="name_en"]')?.focus();
            }
            if (status) {
                status.textContent = form.dataset.successText;
                status.className = 'admin-alert admin-alert-success';
                status.hidden = false;
            }
        } catch {
            if (status) {
                status.textContent = form.dataset.networkText;
                status.className = 'admin-alert admin-alert-error';
                status.hidden = false;
                status.focus();
            }
        } finally {
            saving = false;
            delete form.dataset.submitting;
            [button, event.submitter].forEach((b) => {
                if (b) {
                    b.disabled = false;
                    b.classList.remove('is-pending');
                    b.removeAttribute('aria-busy');
                }
            });
        }
    });
});

/* In-place AJAX status toggle & archive for Coupon show page */
document.querySelectorAll('[data-coupon-status-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (form.dataset.submitting === 'true') return;
        form.dataset.submitting = 'true';
        const btn = form.querySelector('button[type="submit"]');
        const statusBox = document.querySelector('[data-coupon-action-status]');
        const badge = document.querySelector('[data-coupon-status-badge]');
        if (btn) {
            btn.disabled = true;
            btn.classList.add('is-pending');
            btn.setAttribute('aria-busy', 'true');
        }
        if (statusBox) {
            statusBox.hidden = true;
            statusBox.className = '';
        }
        try {
            const csrfToken = form.querySelector('input[name="_token"]')?.value || document.querySelector('meta[name="csrf-token"]')?.content || '';
            const res = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: new FormData(form),
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data.message || Object.values(data.errors || {}).flat()[0] || 'Error');
            }
            if (badge && data.status_label) {
                badge.textContent = data.status_label;
                badge.classList.remove('promo-badge-status-active', 'promo-badge-status-paused');
                badge.classList.add(data.status === 'active' ? 'promo-badge-status-active' : 'promo-badge-status-paused');
            }
            if (form.dataset.toggleStatus === '1' && data.next_action && btn) {
                form.action = data.next_action;
                btn.textContent = data.next_label;
            }
            if (form.dataset.archive === '1') {
                form.hidden = true;
                document.querySelector('[data-coupon-status-form][data-toggle-status="1"]')?.setAttribute('hidden', '');
            }
            if (statusBox) {
                statusBox.textContent = data.message || '';
                statusBox.className = 'admin-alert admin-alert-success';
                statusBox.hidden = false;
            }
        } catch (err) {
            if (statusBox) {
                statusBox.textContent = err.message || 'Error';
                statusBox.className = 'admin-alert admin-alert-error';
                statusBox.hidden = false;
            }
        } finally {
            delete form.dataset.submitting;
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-pending');
                btn.removeAttribute('aria-busy');
            }
        }
    });
});

// Unified AJAX search, filter, and pagination for admin lists without full document reload (FIX-001 / FIX-003).
(() => {
    const container = document.querySelector('[data-admin-async-list]');
    if (!container) return;

    let activeController = null;
    let debounceTimer = null;
    let requestSeq = 0;

    const wrapTables = (scope) => {
        scope.querySelectorAll('table').forEach((table) => {
            if (!table.parentElement?.classList.contains('admin-table-scroll')) {
                const wrapper = document.createElement('div');
                wrapper.className = 'admin-table-scroll';
                wrapper.tabIndex = 0;
                wrapper.setAttribute('role', 'region');
                wrapper.setAttribute('aria-label', table.getAttribute('aria-label') || 'Data table');
                table.before(wrapper);
                wrapper.append(table);
            }
        });
    };

    const loadUrl = async (url, pushHistory = true) => {
        if (activeController) activeController.abort();
        activeController = new AbortController();
        const mySeq = ++requestSeq;
        container.setAttribute('aria-busy', 'true');
        container.style.opacity = '0.7';

        try {
            const res = await fetch(url, {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: activeController.signal,
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const html = await res.text();
            if (mySeq !== requestSeq) return;

            const doc = new DOMParser().parseFromString(html, 'text/html');
            const fresh = doc.querySelector('[data-admin-async-list]');
            if (!fresh) {
                window.location.assign(url);
                return;
            }
            const activeEl = document.activeElement;
            const activeName = activeEl?.getAttribute?.('name');
            const selStart = typeof activeEl?.selectionStart === 'number' ? activeEl.selectionStart : null;

            container.replaceChildren(...fresh.childNodes);
            wrapTables(container);

            if (pushHistory && window.location.href !== url) {
                window.history.pushState({ adminAsyncUrl: url }, '', url);
            }

            if (activeName) {
                const restored = container.querySelector(`[name="${CSS.escape(activeName)}"]`);
                if (restored) {
                    restored.focus({ preventScroll: true });
                    if (selStart !== null && typeof restored.setSelectionRange === 'function') {
                        try { restored.setSelectionRange(selStart, selStart); } catch {}
                    }
                }
            }
        } catch (err) {
            if (err?.name === 'AbortError') return;
            let errBox = container.querySelector('[data-admin-async-error]');
            if (!errBox) {
                errBox = document.createElement('div');
                errBox.dataset.adminAsyncError = '1';
                errBox.className = 'bw-alert bw-alert--error';
                errBox.setAttribute('role', 'alert');
                container.prepend(errBox);
            }
            errBox.textContent = (container.dataset.errorText || 'Network error') + ' ';
            const retryBtn = document.createElement('button');
            retryBtn.type = 'button';
            retryBtn.textContent = container.dataset.retryText || 'Retry';
            retryBtn.addEventListener('click', () => loadUrl(url, false));
            errBox.append(retryBtn);
        } finally {
            if (mySeq === requestSeq) {
                container.removeAttribute('aria-busy');
                container.style.opacity = '';
            }
        }
    };

    const formUrl = (form) => {
        const u = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
        const params = new URLSearchParams(new FormData(form));
        for (const [k, v] of [...params.entries()]) {
            if (v === '') params.delete(k);
        }
        u.search = params.toString();
        return u.toString();
    };

    container.addEventListener('submit', (e) => {
        const form = e.target.closest('form[data-admin-async-form]');
        if (!form) return;
        e.preventDefault();
        clearTimeout(debounceTimer);
        loadUrl(formUrl(form));
    });

    container.addEventListener('change', (e) => {
        const form = e.target.closest('form[data-admin-async-form]');
        if (!form || e.target.matches('input[type="search"]')) return;
        clearTimeout(debounceTimer);
        loadUrl(formUrl(form));
    });

    container.addEventListener('input', (e) => {
        if (!e.target.matches('form[data-admin-async-form] input[type="search"]')) return;
        const form = e.target.closest('form[data-admin-async-form]');
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => loadUrl(formUrl(form)), 350);
    });

    container.addEventListener('click', (e) => {
        const link = e.target.closest('nav a[href]');
        if (!link) return;
        e.preventDefault();
        loadUrl(link.href);
    });

    window.addEventListener('popstate', () => {
        loadUrl(window.location.href, false);
    });
})();
