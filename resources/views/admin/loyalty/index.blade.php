<x-admin-layout :title="__('loyalty.nav_title')">
    <section class="cu04-page" data-loyalty-page data-csrf="{{ csrf_token() }}" data-confirm-deduct="{{ __('loyalty.messages.confirm_deduct') }}">
        <header style="display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem;">
            <div>
                <h1 style="margin:0;">{{ __('loyalty.nav_title') }}</h1>
                <p class="f15-muted" style="margin:.25rem 0 0;">{{ __('loyalty.admin_subtitle') }}</p>
            </div>
        </header>

        <div class="bw-alert" data-loyalty-flash hidden></div>

        <div data-loyalty-container>
            @include('admin.loyalty.partials.content')
        </div>

        <dialog class="f16-confirm-dialog" data-loyalty-adjust-modal style="max-width:460px; width:92%; border-radius:12px; padding:1.25rem;">
            <form method="post" data-loyalty-adjust-form data-no-pending>
                <header style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                    <h3 style="margin:0;" data-loyalty-modal-title>{{ __('loyalty.actions.adjust') }}</h3>
                    <button type="button" class="cu04-btn-ghost" data-loyalty-modal-close aria-label="{{ __('loyalty.common.close') }}">×</button>
                </header>
                <p class="f15-muted" style="margin-top:0;">
                    <span data-loyalty-modal-user></span> · {{ __('loyalty.fields.current_balance') }}: <strong data-loyalty-modal-balance>0</strong>
                </p>
                <div class="bw-alert bw-alert-error" data-loyalty-modal-error hidden></div>
                <div style="display:grid; gap:.75rem;">
                    <label>
                        <span>{{ __('loyalty.fields.operation_type') }}</span>
                        <select name="type" required>
                            @can('loyalty.add_points')
                                <option value="add">{{ __('loyalty.actions.add_points') }}</option>
                            @endcan
                            @can('loyalty.deduct_points')
                                <option value="deduct">{{ __('loyalty.actions.deduct_points') }}</option>
                            @endcan
                        </select>
                    </label>
                    <label>
                        <span>{{ __('loyalty.fields.points') }}</span>
                        <input type="number" name="points" min="1" step="1" required placeholder="{{ __('loyalty.placeholders.points') }}">
                    </label>
                    <label>
                        <span>{{ __('loyalty.fields.reason') }}</span>
                        <textarea name="reason" rows="2" required placeholder="{{ __('loyalty.placeholders.reason') }}"></textarea>
                    </label>
                    <div style="display:flex; gap:.5rem; justify-content:flex-end; margin-top:.5rem;">
                        <button type="button" class="cu04-btn-ghost" data-loyalty-modal-close>{{ __('loyalty.common.cancel') }}</button>
                        <button type="submit" class="cu04-btn-primary">{{ __('loyalty.common.save') }}</button>
                    </div>
                </div>
            </form>
        </dialog>
    </section>

    <script>
        (() => {
            const page = document.querySelector('[data-loyalty-page]');
            if (!page) return;
            const container = page.querySelector('[data-loyalty-container]');
            const flash = page.querySelector('[data-loyalty-flash]');
            const modal = page.querySelector('[data-loyalty-adjust-modal]');
            const adjustForm = page.querySelector('[data-loyalty-adjust-form]');
            const modalError = page.querySelector('[data-loyalty-modal-error]');
            const csrf = page.dataset.csrf;
            let activeAdjustUrl = '';
            let activeUserId = '';
            let inflight = false;
            let debounceTimer = null;

            const showFlash = (msg, isError = false) => {
                flash.textContent = msg;
                flash.className = 'bw-alert ' + (isError ? 'bw-alert-error' : 'bw-alert-success');
                flash.hidden = false;
            };

            const loadPartial = async (url) => {
                const res = await fetch(url, { headers: { 'X-BW-Partial': '1', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok) return;
                container.innerHTML = await res.text();
                window.history.replaceState({}, '', url);
            };

            page.addEventListener('click', (e) => {
                const tabLink = e.target.closest('[data-loyalty-tab], [data-loyalty-reset], [data-loyalty-pagination] a');
                if (tabLink && tabLink.href) {
                    e.preventDefault();
                    loadPartial(tabLink.href);
                    return;
                }
                const openBtn = e.target.closest('[data-loyalty-adjust-open]');
                if (openBtn) {
                    activeAdjustUrl = openBtn.dataset.adjustUrl;
                    activeUserId = openBtn.dataset.userId;
                    page.querySelector('[data-loyalty-modal-user]').textContent = openBtn.dataset.userName || '';
                    page.querySelector('[data-loyalty-modal-balance]').textContent = openBtn.dataset.balance || '0';
                    modalError.hidden = true;
                    adjustForm.reset();
                    modal.showModal();
                    return;
                }
                if (e.target.closest('[data-loyalty-modal-close]')) {
                    modal.close();
                }
            });

            page.addEventListener('input', (e) => {
                if (e.target.matches('[data-loyalty-search]')) {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        const form = e.target.closest('form');
                        if (!form) return;
                        const params = new URLSearchParams(new FormData(form));
                        loadPartial(form.action + '?' + params.toString());
                    }, 300);
                }
            });

            page.addEventListener('submit', async (e) => {
                if (e.target.matches('[data-loyalty-filter-form]')) {
                    e.preventDefault();
                    const params = new URLSearchParams(new FormData(e.target));
                    loadPartial(e.target.action + '?' + params.toString());
                    return;
                }
                if (e.target.matches('[data-loyalty-settings-form]')) {
                    e.preventDefault();
                    if (inflight) return;
                    inflight = true;
                    const form = e.target;
                    const payload = {
                        enabled: form.querySelector('[name="enabled"]') ? form.querySelector('[name="enabled"]').checked : undefined,
                        show_retail: form.querySelector('[name="show_retail"]') ? form.querySelector('[name="show_retail"]').checked : undefined,
                        show_wholesale: form.querySelector('[name="show_wholesale"]') ? form.querySelector('[name="show_wholesale"]').checked : undefined,
                    };
                    try {
                        const res = await fetch(form.action, {
                            method: 'PATCH',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json();
                        showFlash(data.message || 'OK', !res.ok);
                        if (res.ok) loadPartial(window.location.href);
                    } finally {
                        inflight = false;
                    }
                    return;
                }
                if (e.target.matches('[data-loyalty-adjust-form]')) {
                    e.preventDefault();
                    if (inflight) return;
                    const fd = new FormData(adjustForm);
                    if (fd.get('type') === 'deduct' && !window.confirm(page.dataset.confirmDeduct)) {
                        return;
                    }
                    inflight = true;
                    modalError.hidden = true;
                    const submitBtn = adjustForm.querySelector('[type="submit"]');
                    if (submitBtn) submitBtn.disabled = true;
                    try {
                        const res = await fetch(activeAdjustUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({
                                type: fd.get('type'),
                                points: Number(fd.get('points')),
                                reason: fd.get('reason'),
                            }),
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            const firstErr = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Error');
                            modalError.textContent = firstErr;
                            modalError.hidden = false;
                            return;
                        }
                        modal.close();
                        showFlash(data.message);
                        loadPartial(window.location.href);
                    } finally {
                        inflight = false;
                        if (submitBtn) submitBtn.disabled = false;
                    }
                }
            });
        })();
    </script>
</x-admin-layout>
