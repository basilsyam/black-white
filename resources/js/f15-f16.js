const CART_KEY = 'bw.cart.v1';
const WISH_KEY = 'bw.wishlist.v1';

function readStorage(key, fallback) {
    try {
        return JSON.parse(localStorage.getItem(key) || 'null') || fallback;
    } catch {
        return fallback;
    }
}

function writeStorage(key, value) {
    localStorage.setItem(key, JSON.stringify(value));
}

function bindPasswordControls(root = document) {
    root.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        if (btn.dataset.bound === '1') return;
        btn.dataset.bound = '1';
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.passwordToggle);
            if (!input) return;
            const visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            btn.setAttribute('aria-pressed', String(!visible));
            btn.setAttribute('aria-label', visible ? btn.dataset.showLabel : btn.dataset.hideLabel);
        });
    });

    root.querySelectorAll('[data-password-strength-input]').forEach((input) => {
        if (input.dataset.boundStrength === '1') return;
        input.dataset.boundStrength = '1';
        const meter = input.closest('.f15-field')?.querySelector('[data-password-strength]');
        const textEl = meter?.querySelector('[data-strength-text]');
        if (!meter || !textEl) return;

        const evaluate = () => {
            const val = input.value || '';
            if (val.length === 0) {
                meter.removeAttribute('data-level');
                textEl.textContent = '—';
                return;
            }
            let score = 1;
            if (val.length >= 12) score++;
            if (/[a-z]/.test(val) && /[A-Z]/.test(val) && /\d/.test(val)) score++;
            if (val.length >= 16 || /[^A-Za-z0-9]/.test(val)) score++;
            score = Math.min(4, Math.max(1, score));
            meter.dataset.level = String(score);
            const map = { 1: meter.dataset.weak, 2: meter.dataset.fair, 3: meter.dataset.good, 4: meter.dataset.strong };
            textEl.textContent = map[score] || '';
        };
        input.addEventListener('input', evaluate);
        evaluate();
    });
}

function showToast(el, message, isError = false) {
    if (!el) return;
    el.textContent = message;
    el.classList.toggle('is-error', isError);
    el.hidden = false;
}

function askConfirm(shell, message) {
    const dialog = shell?.querySelector('[data-f16-confirm-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return Promise.resolve(true);
    }
    return new Promise((resolve) => {
        const msg = dialog.querySelector('[data-f16-confirm-message]');
        const yes = dialog.querySelector('[data-f16-confirm-yes]');
        const no = dialog.querySelector('[data-f16-confirm-no]');
        msg.textContent = message;
        const cleanup = (result) => {
            yes.removeEventListener('click', onYes);
            no.removeEventListener('click', onNo);
            dialog.removeEventListener('cancel', onNo);
            dialog.close();
            resolve(result);
        };
        const onYes = () => cleanup(true);
        const onNo = () => cleanup(false);
        yes.addEventListener('click', onYes);
        no.addEventListener('click', onNo);
        dialog.addEventListener('cancel', onNo);
        dialog.showModal();
    });
}

function initCustomerAccountShell() {
    const shell = document.querySelector('[data-f16-shell]');
    if (!shell) return;

    const csrf = shell.dataset.csrf;
    const content = shell.querySelector('[data-f16-content]');
    const toast = shell.querySelector('[data-f16-toast]');
    const nav = shell.querySelector('[data-f16-nav]');
    const mobileNav = shell.querySelector('.f16-mobile-nav');
    let navAbort = null;

    const mobileAccountMq = window.matchMedia('(max-width: 820px)');
    const syncAccountNavCollapse = () => {
        if (mobileNav) mobileNav.open = !mobileAccountMq.matches;
    };
    syncAccountNavCollapse();
    mobileAccountMq.addEventListener('change', syncAccountNavCollapse);

    const syncActiveTab = (tab) => {
        nav?.querySelectorAll('a').forEach((a) => {
            const active = a.dataset.f16Tab === tab;
            a.classList.toggle('is-active', active);
            if (active) a.setAttribute('aria-current', 'page');
            else a.removeAttribute('aria-current');
        });
    };

    const loadPartial = async (url, push = true) => {
        navAbort?.abort();
        navAbort = new AbortController();
        try {
            const res = await fetch(url, {
                headers: { 'X-BW-Partial': '1', Accept: 'text/html' },
                signal: navAbort.signal,
            });
            if (res.status === 401 || res.status === 403) {
                window.location.assign(url);
                return;
            }
            if (!res.ok) return;
            const html = await res.text();
            content.innerHTML = html;
            const panel = content.querySelector('[data-f16-panel]');
            if (panel?.dataset.activeTab) {
                syncActiveTab(panel.dataset.activeTab);
            }
            if (push) history.pushState({ f16Url: url }, '', url);
            bindPasswordControls(content);
            bindDynamicPanelHandlers();
            if (mobileNav && window.matchMedia('(max-width: 820px)').matches) {
                mobileNav.open = false;
            }
        } catch (err) {
            if (err.name !== 'AbortError') {
                window.location.assign(url);
            }
        }
    };

    // One-time guest cart/wishlist merge right after login/register.
    if (shell.dataset.shouldSync === '1' && shell.dataset.syncUrl) {
        const cart = readStorage(CART_KEY, { version: 1, lines: [], codes: [], region: null });
        const wish = readStorage(WISH_KEY, { version: 1, products: [] });
        fetch(shell.dataset.syncUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                cart_lines: (cart.lines || []).map(({ variant_id, quantity }) => ({ variant_id, quantity })),
                wishlist_ids: Array.isArray(wish.products) ? wish.products : [],
            }),
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (!data) return;
                cart.lines = data.cart_lines || [];
                writeStorage(CART_KEY, cart);
                writeStorage(WISH_KEY, { version: 1, products: data.wishlist_ids || [] });
                window.dispatchEvent(new CustomEvent('bw-cart-changed'));
                window.dispatchEvent(new CustomEvent('bw-wishlist-changed'));
            })
            .catch(() => {});
    }

    shell.addEventListener('click', (event) => {
        const reapplyBtn = event.target.closest('[data-f17-toggle-reapply]');
        if (reapplyBtn) {
            const targetId = reapplyBtn.getAttribute('aria-controls');
            const target = targetId ? document.getElementById(targetId) : null;
            if (target) {
                target.hidden = false;
                reapplyBtn.setAttribute('aria-expanded', 'true');
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                target.querySelector('input:not([type="hidden"]), textarea')?.focus({ preventScroll: true });
            }
            return;
        }

        const link = event.target.closest('[data-f16-tab], [data-f16-filter], [data-f16-pagination] a');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        loadPartial(link.href, true);
    });

    window.addEventListener('popstate', (event) => {
        if (event.state?.f16Url) {
            loadPartial(event.state.f16Url, false);
        }
    });

    function bindDynamicPanelHandlers() {
        // Profile name save
        const profileForm = content.querySelector('[data-f16-profile-form]');
        if (profileForm && profileForm.dataset.bound !== '1') {
            profileForm.dataset.bound = '1';
            profileForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = profileForm.querySelector('button[type="submit"]');
                btn.disabled = true;
                try {
                    const res = await fetch(profileForm.action, {
                        method: 'PATCH',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ name: profileForm.querySelector('[name="name"]').value }),
                    });
                    const payload = await res.json();
                    showToast(toast, payload.message || '', !res.ok);
                } catch {
                    showToast(toast, document.body.dataset.accountLoading || 'Error', true);
                } finally {
                    btn.disabled = false;
                }
            });
        }

        // Password change
        const pwForm = content.querySelector('[data-f16-password-form]');
        if (pwForm && pwForm.dataset.bound !== '1') {
            pwForm.dataset.bound = '1';
            pwForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = pwForm.querySelector('button[type="submit"]');
                btn.disabled = true;
                try {
                    const fd = new FormData(pwForm);
                    const res = await fetch(pwForm.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: fd,
                    });
                    const payload = await res.json();
                    if (res.ok) {
                        pwForm.reset();
                        showToast(toast, payload.message || '', false);
                    } else {
                        const firstErr = Object.values(payload.errors || {})[0]?.[0] || payload.message || '';
                        showToast(toast, firstErr, true);
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        }

        // Address form create / edit
        const addrDrawer = content.querySelector('[data-f16-address-drawer]');
        const addrForm = content.querySelector('[data-f16-address-form]');
        const addrList = content.querySelector('[data-f16-addresses-list]');
        const addrOpenBtn = content.querySelector('[data-f16-address-open]');
        const addrCancelBtn = content.querySelector('[data-f16-address-cancel]');

        addrOpenBtn?.addEventListener('click', () => {
            if (!addrForm || !addrDrawer) return;
            addrForm.reset();
            addrForm.action = addrForm.dataset.storeUrl;
            addrForm.querySelector('[data-address-method]').value = 'POST';
            addrDrawer.open = true;
            addrDrawer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });

        addrCancelBtn?.addEventListener('click', () => {
            if (addrDrawer) addrDrawer.open = false;
        });

        if (addrForm && addrForm.dataset.bound !== '1') {
            addrForm.dataset.bound = '1';
            addrForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = addrForm.querySelector('button[type="submit"]');
                btn.disabled = true;
                try {
                    const res = await fetch(addrForm.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: new FormData(addrForm),
                    });
                    const payload = await res.json();
                    if (res.ok) {
                        if (addrList && payload.html) addrList.innerHTML = payload.html;
                        addrForm.reset();
                        if (addrDrawer) addrDrawer.open = false;
                        showToast(toast, payload.message || '', false);
                        bindAddressListActions();
                    } else {
                        const firstErr = Object.values(payload.errors || {})[0]?.[0] || payload.message || '';
                        showToast(toast, firstErr, true);
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        }

        function bindAddressListActions() {
            addrList?.querySelectorAll('[data-f16-address-edit]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (!addrForm || !addrDrawer) return;
                    const data = JSON.parse(btn.dataset.address || '{}');
                    addrForm.action = btn.dataset.updateUrl;
                    addrForm.querySelector('[data-address-method]').value = 'PATCH';
                    for (const [k, v] of Object.entries(data)) {
                        const el = addrForm.querySelector(`[name="${k}"]`);
                        if (!el) continue;
                        if (el.type === 'checkbox') el.checked = Boolean(v);
                        else el.value = v ?? '';
                    }
                    addrDrawer.open = true;
                    addrDrawer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            });

            addrList?.querySelectorAll('[data-f16-address-action]').forEach((form) => {
                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    if (form.dataset.confirmMessage) {
                        const ok = await askConfirm(shell, form.dataset.confirmMessage);
                        if (!ok) return;
                    }
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: new FormData(form),
                    });
                    const payload = await res.json();
                    if (res.ok && payload.html) {
                        addrList.innerHTML = payload.html;
                        bindAddressListActions();
                    }
                    showToast(toast, payload.message || '', !res.ok);
                });
            });
        }
        bindAddressListActions();

        // Reorder without reload
        content.querySelectorAll('[data-f16-reorder]').forEach((form) => {
            if (form.dataset.bound === '1') return;
            form.dataset.bound = '1';
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = form.querySelector('button[type="submit"]');
                btn.disabled = true;
                try {
                    const cart = readStorage(CART_KEY, { version: 1, lines: [], codes: [], region: null });
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ cart_lines: cart.lines || [] }),
                    });
                    const payload = await res.json();
                    if (res.ok) {
                        cart.lines = payload.cart_lines || cart.lines;
                        writeStorage(CART_KEY, cart);
                        window.dispatchEvent(new CustomEvent('bw-cart-changed'));
                        const warnCodes = [...new Set((payload.warnings || []).map((w) => w.code))];
                        const warnText = warnCodes.map((c) => form.dataset[`w${c.charAt(0).toUpperCase()}${c.slice(1)}`] || form.getAttribute(`data-w-${c}`)).filter(Boolean).join(' ');
                        showToast(toast, [payload.message, warnText].filter(Boolean).join(' — '), false);
                    } else {
                        showToast(toast, payload.message || '', true);
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        });

        // Favorites remove without reload
        content.querySelectorAll('[data-f16-fav-remove]').forEach((form) => {
            if (form.dataset.bound === '1') return;
            form.dataset.bound = '1';
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = form.querySelector('button[type="submit"]');
                btn.disabled = true;
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: new FormData(form),
                    });
                    const payload = await res.json();
                    if (res.ok) {
                        form.closest('[data-f16-fav-card]')?.remove();
                        const countEl = content.querySelector('[data-f16-fav-count]');
                        if (countEl) countEl.textContent = String(payload.count ?? 0);
                        const wish = readStorage(WISH_KEY, { version: 1, products: [] });
                        wish.products = (wish.products || []).filter((id) => id !== payload.product_id);
                        writeStorage(WISH_KEY, wish);
                        window.dispatchEvent(new CustomEvent('bw-wishlist-changed'));
                        showToast(toast, payload.message || '', false);
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        });
    }

    bindDynamicPanelHandlers();
}

function initCheckoutSavedAddressSelector() {
    const select = document.querySelector('[data-checkout-saved-address]');
    if (!select) return;
    const form = select.closest('form');
    if (!form) return;

    select.addEventListener('change', () => {
        const opt = select.selectedOptions[0];
        if (!opt) return;
        const setVal = (name, val) => {
            const el = form.querySelector(`[name="${name}"]`);
            if (el) el.value = val ?? '';
        };
        setVal('full_name', opt.dataset.name);
        setVal('phone', opt.dataset.phone);
        setVal('delivery_region_id', opt.dataset.region);
        setVal('governorate', opt.dataset.governorate);
        setVal('street', opt.dataset.street);
        setVal('building_identifier', opt.dataset.building);
        setVal('additional_address', opt.dataset.additional);
        setVal('delivery_instructions', opt.dataset.instructions);
        form.querySelector('[data-checkout-region]')?.dispatchEvent(new Event('change', { bubbles: true }));
    });
}

bindPasswordControls();
initCustomerAccountShell();
initCheckoutSavedAddressSelector();
