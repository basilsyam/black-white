<x-admin-layout>
    <div class="f08-admin-price" data-price-admin
        data-index-url="{{ route('admin.price-filters.index') }}"
        data-store-url="{{ route('admin.price-filters.store') }}"
        data-version="{{ $config->version }}"
        data-reorder-url="{{ route('admin.price-filters.reorder') }}"
        data-error="{{ __('ui.common.error') }}"
        data-csrf="{{ csrf_token() }}"
        data-title-add="{{ __('f08.price.add_filter') }}"
        data-title-edit="{{ __('f08.price.edit_filter') }}"
        data-tpl-under="{{ __('f08.price.under_amount', ['amount' => ':val']) }}"
        data-tpl-range="{{ __('cu04.range_amount', ['min' => ':min', 'max' => ':max']) }}"
        data-tpl-from="{{ __('cu04.from_amount', ['amount' => ':val']) }}">
        <div class="cu04-header-bar">
            <h2>{{ __('f08.price.admin_title') }}</h2>
            @if($filters->count() < \App\Services\HomePriceFilterService::MAX_FILTERS)
                <button type="button" class="promo-btn promo-btn-primary" data-price-open-add>{{ __('f08.price.add_filter') }}</button>
            @endif
        </div>

        <div data-price-status role="status" aria-live="polite" class="bw-alert" hidden style="margin-block-end:.75rem;"></div>

        <form class="cu04-card" method="post" action="{{ route('admin.price-filters.section') }}" data-price-section-form data-no-pending style="margin-block-end:1rem;">
            @csrf
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $config->version }}" data-version-input>
            <input type="hidden" name="hide_when_empty_present" value="1">
            <div style="display:flex; flex-wrap:wrap; gap:1rem; align-items:center; justify-content:space-between;">
                <div style="display:flex; flex-wrap:wrap; gap:1rem;">
                    <label class="cu04-check">
                        <input type="checkbox" name="is_enabled" value="1" @checked($config->is_enabled)>
                        <span>{{ __('f08.price.section_enabled') }}</span>
                    </label>
                    <label class="cu04-check">
                        <input type="checkbox" name="hide_when_empty" value="1" @checked($hideWhenEmpty ?? false)>
                        <span>{{ __('f08.price.hide_when_empty') }}</span>
                    </label>
                </div>
                <button type="submit" class="promo-btn">{{ __('catalog.save') }}</button>
            </div>
        </form>

        <section class="cu04-card" aria-label="{{ __('f08.price.preview_title') }}" style="margin-block-end:1rem;">
            <h3 class="cu04-card-title">{{ __('f08.price.preview_title') }}</h3>
            <div data-price-preview>
                @include('catalog.admin.price-filters._preview', ['filters' => $filters])
            </div>
        </section>

        <div style="overflow-x:auto;">
            <table aria-label="{{ __('f08.price.title') }}">
                <thead>
                    <tr>
                        <th>{{ __('f08.picks.order_col') }}</th>
                        <th>{{ __('f08.price.auto_label') }}</th>
                        <th>{{ __('f08.price.min_col') }}</th>
                        <th>{{ __('f08.price.max_col') }}</th>
                        <th>{{ __('ui.common.status') }}</th>
                        <th>{{ __('ui.common.action') }}</th>
                    </tr>
                </thead>
                <tbody data-price-tbody>
                    @include('catalog.admin.price-filters._rows', ['config' => $config, 'filters' => $filters])
                </tbody>
            </table>
        </div>

        <dialog data-price-modal style="border:1px solid var(--admin-border,#e2e8f0); border-radius:.85rem; padding:1.25rem; max-width:26rem; width:92%;">
            <form data-price-modal-form data-no-pending>
                <h3 class="cu04-card-title" data-modal-title style="margin-block-end:.75rem;"></h3>
                <div role="alert" class="bw-alert bw-alert--error" data-modal-err hidden style="margin-block-end:.75rem;"></div>
                <div style="display:grid; gap:.75rem;">
                    <label>{{ __('cu04.range_min') }}
                        <input name="minimum" type="number" step="0.01" min="0" placeholder="{{ __('f08.price.min_placeholder') }}" data-modal-min>
                    </label>
                    <label>{{ __('cu04.range_max') }}
                        <input name="threshold" type="number" step="0.01" min="0.01" placeholder="{{ __('f08.price.max_placeholder') }}" data-modal-max>
                        <small class="admin-note">{{ __('f08.price.max_hint') }}</small>
                    </label>
                    <label class="cu04-check">
                        <input type="checkbox" name="is_active" value="1" checked data-modal-active>
                        <span>{{ __('f08.price.active') }}</span>
                    </label>
                    <div>
                        <small>{{ __('f08.price.auto_label') }}: <strong data-price-live-label></strong></small>
                    </div>
                </div>
                <div style="display:flex; gap:.5rem; justify-content:flex-end; margin-block-start:1rem;">
                    <button type="button" class="promo-btn" data-modal-cancel>{{ __('cu04.close') }}</button>
                    <button type="submit" class="promo-btn promo-btn-primary" data-modal-submit>{{ __('catalog.save') }}</button>
                </div>
            </form>
        </dialog>
    </div>

    <script>
    (() => {
        const root = document.querySelector('[data-price-admin]');
        if (!root) return;
        const csrf = root.dataset.csrf;
        const statusEl = root.querySelector('[data-price-status]');
        const tbody = root.querySelector('[data-price-tbody]');
        const preview = root.querySelector('[data-price-preview]');
        const modal = root.querySelector('[data-price-modal]');
        const modalForm = root.querySelector('[data-price-modal-form]');
        const modalErr = root.querySelector('[data-modal-err]');
        const modalSubmit = root.querySelector('[data-modal-submit]');
        const minInput = modalForm.querySelector('[data-modal-min]');
        const maxInput = modalForm.querySelector('[data-modal-max]');
        const activeInput = modalForm.querySelector('[data-modal-active]');
        const liveLabel = modalForm.querySelector('[data-price-live-label]');

        let mode = 'POST';
        let targetUrl = root.dataset.storeUrl;
        let busy = false;

        const showStatus = (msg, type = 'success') => {
            if (!statusEl) return;
            statusEl.className = `bw-alert bw-alert--${type}`;
            statusEl.textContent = msg;
            statusEl.hidden = false;
        };

        const updateLiveLabel = () => {
            const min = (minInput.value || '0').trim() || '0';
            const max = (maxInput.value || '').trim();
            if (!max) {
                liveLabel.textContent = root.dataset.tplFrom.replace(':val', min);
            } else if (Number(min) > 0) {
                liveLabel.textContent = root.dataset.tplRange.replace(':min', min).replace(':max', max);
            } else {
                liveLabel.textContent = root.dataset.tplUnder.replace(':val', max);
            }
        };

        const refreshPartial = async () => {
            const res = await fetch(root.dataset.indexUrl + '?partial=1', { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data.version) {
                root.dataset.version = String(data.version);
                root.querySelectorAll('input[name="version"]').forEach(el => { el.value = String(data.version); });
            }
            if (data.tbody_html && tbody) tbody.innerHTML = data.tbody_html;
            if (data.preview_html && preview) preview.innerHTML = data.preview_html;
        };

        root.querySelector('[data-price-open-add]')?.addEventListener('click', () => {
            mode = 'POST';
            targetUrl = root.dataset.storeUrl;
            modalForm.reset();
            minInput.value = '0';
            activeInput.checked = true;
            modalForm.querySelector('[data-modal-title]').textContent = root.dataset.titleAdd;
            modalErr.hidden = true;
            updateLiveLabel();
            modal.showModal();
        });

        root.addEventListener('click', async (e) => {
            const editBtn = e.target.closest('[data-price-edit]');
            if (editBtn) {
                mode = 'PATCH';
                targetUrl = editBtn.dataset.url;
                modalForm.reset();
                minInput.value = editBtn.dataset.min || '0';
                maxInput.value = editBtn.dataset.max || '';
                activeInput.checked = editBtn.dataset.active === '1';
                modalForm.querySelector('[data-modal-title]').textContent = root.dataset.titleEdit;
                modalErr.hidden = true;
                updateLiveLabel();
                modal.showModal();
                return;
            }
            const moveBtn = e.target.closest('[data-price-move]');
            if (moveBtn && !busy) {
                const tr = moveBtn.closest('tr[data-price-row]');
                const dir = moveBtn.dataset.priceMove;
                if (!tr) return;
                if (dir === 'up' && tr.previousElementSibling) tr.parentNode.insertBefore(tr, tr.previousElementSibling);
                else if (dir === 'down' && tr.nextElementSibling) tr.parentNode.insertBefore(tr.nextElementSibling, tr);
                const order = [...tbody.querySelectorAll('tr[data-id]')].map(r => Number(r.dataset.id));
                busy = true;
                try {
                    const res = await fetch(root.dataset.reorderUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ order, version: Number(root.dataset.version) }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || root.dataset.error);
                    await refreshPartial();
                    showStatus(data.message || 'OK', 'success');
                } catch (err) { showStatus(err.message, 'error'); }
                finally { busy = false; }
            }
        });

        minInput?.addEventListener('input', updateLiveLabel);
        maxInput?.addEventListener('input', updateLiveLabel);
        modalForm.querySelector('[data-modal-cancel]')?.addEventListener('click', () => modal.close());

        modalForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (busy) return;
            busy = true;
            modalSubmit.disabled = true;
            modalErr.hidden = true;
            try {
                const payload = {
                    minimum: minInput.value === '' ? '0' : minInput.value,
                    threshold: maxInput.value === '' ? null : maxInput.value,
                    is_active: activeInput.checked ? 1 : 0,
                    version: Number(root.dataset.version),
                };
                const res = await fetch(targetUrl, {
                    method: mode,
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify(payload),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || root.dataset.error);
                }
                await refreshPartial();
                modal.close();
                showStatus(data.message || 'OK', 'success');
            } catch (err) {
                modalErr.textContent = err.message;
                modalErr.hidden = false;
            } finally {
                busy = false;
                modalSubmit.disabled = false;
            }
        });

        root.addEventListener('submit', async (e) => {
            const secForm = e.target.closest('[data-price-section-form]');
            if (secForm) {
                e.preventDefault();
                if (busy) return;
                busy = true;
                try {
                    const res = await fetch(secForm.action, {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({
                            is_enabled: secForm.querySelector('[name="is_enabled"]').checked ? 1 : 0,
                            hide_when_empty: secForm.querySelector('[name="hide_when_empty"]').checked ? 1 : 0,
                            hide_when_empty_present: 1,
                            version: Number(root.dataset.version),
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || root.dataset.error);
                    await refreshPartial();
                    showStatus(data.message || 'OK', 'success');
                } catch (err) { showStatus(err.message, 'error'); }
                finally { busy = false; }
                return;
            }

            const delForm = e.target.closest('[data-price-delete-form]');
            if (delForm) {
                e.preventDefault();
                if (busy || !confirm(delForm.dataset.confirm || '')) return;
                busy = true;
                try {
                    const res = await fetch(delForm.action, {
                        method: 'DELETE',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ version: Number(root.dataset.version) }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || root.dataset.error);
                    await refreshPartial();
                    showStatus(data.message || 'OK', 'success');
                } catch (err) { showStatus(err.message, 'error'); }
                finally { busy = false; }
            }
        });
    })();
    </script>
</x-admin-layout>
