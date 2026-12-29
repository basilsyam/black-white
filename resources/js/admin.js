import './ui-alerts';
import './offer-admin';
import './promotional-offer-admin';
import './phone-field';
import './f08-admin';
import './f16-staff';
import './f19-resilience';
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
    if (form.matches('[data-f16-staff-search-form], [data-f16-staff-recovery], [data-f16-staff-mutation], [data-offer-form], [data-picks-toggle-form], [data-brand-ajax], [data-category-ajax], [data-async-product-form], [data-inline-image-form], [data-coupon-status-form]')) {
        return;
    }
    const isPost = (form.method || 'get').toLowerCase() === 'post';
    form.addEventListener('submit', (event) => {
        if (!isPost) return;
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
            if (button) { button.disabled = false; button.classList.remove('is-pending'); button.removeAttribute('aria-busy'); }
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
