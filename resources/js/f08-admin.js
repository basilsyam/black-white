const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value || '';

// 1. Toggle perfume_gender field visibility based on product_type
const typeSelect = document.querySelector('#product_type');
const genderWrap = document.querySelector('[data-perfume-gender-wrap]');
if (typeSelect && genderWrap) {
    const syncGender = () => {
        const isPerfume = typeSelect.value === 'perfume';
        genderWrap.hidden = !isPerfume;
        const select = genderWrap.querySelector('select');
        if (select) select.disabled = !isPerfume;
    };
    syncGender();
    typeSelect.addEventListener('change', syncGender);
}

// 2. Async product create/edit without full page reload
const asyncProductForm = document.querySelector('[data-async-product-form]');
const asyncProductStatus = document.querySelector('[data-async-product-status]');
if (asyncProductForm && asyncProductStatus) {
    asyncProductForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (asyncProductForm.dataset.submitting === 'true' || asyncProductForm.dataset.created) return;
        asyncProductForm.dataset.submitting = 'true';
        const submitter = event.submitter || asyncProductForm.querySelector('[type="submit"]');
        if (submitter) {
            submitter.disabled = true;
            submitter.classList.add('is-pending');
            submitter.setAttribute('aria-busy', 'true');
        }
        asyncProductStatus.textContent = asyncProductStatus.dataset.pending;
        asyncProductStatus.hidden = false;
        asyncProductStatus.className = '';
        try {
            const res = await fetch(asyncProductForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: new FormData(asyncProductForm),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.product?.id) {
                const msg = data.message || Object.values(data.errors || {}).flat()[0] || 'Error';
                asyncProductStatus.textContent = msg;
                asyncProductStatus.className = 'admin-alert admin-alert-error';
                asyncProductStatus.hidden = false;
                asyncProductStatus.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            if (asyncProductForm.hasAttribute('data-creating')) {
                asyncProductForm.dataset.created = String(data.product.id);
                asyncProductForm.querySelectorAll('input, select, textarea, button').forEach(control => {
                    control.disabled = true;
                });
            }
            if (data.version) {
                const verInput = asyncProductForm.querySelector('input[name="version"]');
                if (verInput) verInput.value = String(data.version);
            }
            const upload = document.querySelector('[data-inline-image-upload]');
            const uploadForm = upload?.querySelector('[data-inline-image-form]');
            const previewLink = upload?.querySelector('[data-product-preview-link]');
            if (previewLink && data.show_url) {
                previewLink.href = data.show_url;
            }
            asyncProductStatus.textContent = upload?.dataset.savedPrompt || 'Saved';
            asyncProductStatus.className = 'admin-alert admin-alert-success';
            asyncProductStatus.hidden = false;

            if (upload && uploadForm && data.product?.id && asyncProductForm.dataset.imageUrlTemplate) {
                uploadForm.action = asyncProductForm.dataset.imageUrlTemplate.replace('__PRODUCT__', data.product.id);
                upload.hidden = false;
                upload.scrollIntoView({ behavior: 'smooth', block: 'start' });
                uploadForm.querySelector('input[type="file"]')?.focus();
            }
        } catch {
            asyncProductStatus.textContent = 'Network error';
            asyncProductStatus.className = 'admin-alert admin-alert-error';
            asyncProductStatus.hidden = false;
        } finally {
            delete asyncProductForm.dataset.submitting;
            if (submitter) {
                submitter.disabled = Boolean(asyncProductForm.dataset.created);
                submitter.classList.remove('is-pending');
                submitter.removeAttribute('aria-busy');
            }
        }
    });
}

document.querySelectorAll('[data-inline-image-form]').forEach((form) => {
    const fileInput = form.querySelector('input[type="file"][data-max-files]');
    const maxFiles = Number(fileInput?.dataset.maxFiles || 3);
    const wrap = form.closest('[data-inline-image-upload]');
    const status = wrap?.querySelector('[data-inline-image-status]');
    const postActions = wrap?.querySelector('[data-inline-post-actions]');
    const commandInput = form.querySelector('[data-upload-command]');
    const newUuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    }));

    fileInput?.addEventListener('change', () => {
        if ((fileInput.files?.length || 0) > maxFiles && status) {
            status.textContent = wrap?.dataset.maxError || `Maximum ${maxFiles} images allowed.`;
            status.className = 'admin-alert admin-alert-error';
            status.hidden = false;
            fileInput.value = '';
        } else if (status) {
            status.hidden = true;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (fileInput && (fileInput.files?.length || 0) > maxFiles) {
            if (status) {
                status.textContent = wrap?.dataset.maxError || `Maximum ${maxFiles} images allowed.`;
                status.className = 'admin-alert admin-alert-error';
                status.hidden = false;
            }
            return;
        }
        if (form.dataset.submitting === 'true') return;
        form.dataset.submitting = 'true';
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        button.classList.add('is-pending');
        button.setAttribute('aria-busy', 'true');
        if (status) {
            status.textContent = status.dataset.pending;
            status.className = '';
            status.hidden = false;
        }
        try {
            const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: new FormData(form) });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || !data.images?.length) {
                throw new Error(data.message || Object.values(data.errors || {}).flat()[0] || '');
            }
            if (status) {
                status.textContent = wrap?.dataset.successText || 'Uploaded';
                status.className = 'admin-alert admin-alert-success';
                status.hidden = false;
            }
            form.reset();
            if (commandInput) commandInput.value = newUuid();
            if (postActions) {
                postActions.hidden = false;
            }
        } catch (error) {
            if (status) {
                status.textContent = [wrap.dataset.uploadError, error.message].filter(Boolean).join(' ');
                status.className = 'admin-alert admin-alert-error';
                status.hidden = false;
            }
        } finally {
            delete form.dataset.submitting;
            button.disabled = false;
            button.classList.remove('is-pending');
            button.removeAttribute('aria-busy');
        }
    });
});

// 3. Compact Picks toggle in admin products index
document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-picks-toggle-form]');
    if (!form) return;
    event.preventDefault();
    const btn = form.querySelector('[data-picks-toggle]');
    const hidden = form.querySelector('input[name="selected"]');
    if (!btn || !hidden) return;
    btn.disabled = true;
    try {
        const res = await fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: new FormData(form),
        });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        btn.textContent = data.label;
        btn.dataset.selected = data.selected ? '1' : '0';
        hidden.value = data.selected ? '0' : '1';
    } finally {
        btn.disabled = false;
        delete form.dataset.submitting;
    }
});

// 4. Dedicated Picks Management Page
const picksRoot = document.querySelector('[data-picks-admin]');
if (picksRoot) {
    const listContainer = picksRoot.querySelector('[data-picks-list-container]');
    const statusBox = picksRoot.querySelector('[data-picks-status]');
    const dialog = picksRoot.querySelector('[data-picks-picker-dialog]');
    const pickerResults = picksRoot.querySelector('[data-picker-results]');
    let draggedRow = null;
    const selectedPickerIds = new Set();
    let pickerAbort = null;
    let pickerTimer = null;
    let filterTimer = null;

    const showStatus = (msg, type = 'success') => {
        if (!statusBox) return;
        statusBox.className = `bw-alert bw-alert--${type}`;
        statusBox.textContent = msg;
        statusBox.hidden = !msg;
    };

    const syncPickerState = () => {
        pickerResults?.querySelectorAll('[data-picker-checkbox]').forEach((cb) => {
            cb.checked = selectedPickerIds.has(cb.value);
        });
        const countEl = pickerResults?.querySelector('[data-picker-selected-count]');
        if (countEl) countEl.textContent = String(selectedPickerIds.size);
        const submitBtn = pickerResults?.querySelector('[data-picker-submit]');
        if (submitBtn) submitBtn.disabled = selectedPickerIds.size === 0;
    };

    const reloadList = async (url = picksRoot.dataset.indexUrl) => {
        const sep = url.includes('?') ? '&' : '?';
        const res = await fetch(`${url}${sep}partial=1`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        listContainer.innerHTML = data.html;
        picksRoot.dataset.version = String(data.version);
        if (data.summary) {
            Object.entries(data.summary).forEach(([k, v]) => {
                const el = picksRoot.querySelector(`[data-picks-stat="${k}"]`);
                if (el) el.textContent = String(v);
            });
        }
    };

    const loadPicker = async (url = picksRoot.dataset.pickerUrl) => {
        pickerAbort?.abort();
        pickerAbort = new AbortController();
        const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: pickerAbort.signal });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        pickerResults.innerHTML = data.html;
        syncPickerState();
    };

    picksRoot.querySelector('[data-open-picker]')?.addEventListener('click', async () => {
        selectedPickerIds.clear();
        dialog?.showModal();
        await loadPicker();
    });
    picksRoot.querySelector('[data-close-picker]')?.addEventListener('click', () => dialog?.close());

    const filterForm = picksRoot.querySelector('[data-picks-filter-form]');
    const runMainFilters = () => {
        if (!filterForm) return;
        const params = new URLSearchParams(new FormData(filterForm));
        reloadList(`${picksRoot.dataset.indexUrl}?${params.toString()}`);
    };
    filterForm?.addEventListener('submit', (e) => { e.preventDefault(); runMainFilters(); });
    filterForm?.querySelector('input[name="q"]')?.addEventListener('input', () => { clearTimeout(filterTimer); filterTimer = setTimeout(runMainFilters, 300); });
    filterForm?.querySelectorAll('select').forEach((s) => s.addEventListener('change', runMainFilters));

    picksRoot.querySelector('[data-picks-clear]')?.addEventListener('click', async (e) => {
        e.preventDefault();
        filterForm?.reset();
        await reloadList(picksRoot.dataset.indexUrl);
    });

    const pickerSearchForm = picksRoot.querySelector('[data-picker-search-form]');
    const runPickerSearch = () => {
        if (!pickerSearchForm) return;
        const params = new URLSearchParams(new FormData(pickerSearchForm));
        loadPicker(`${picksRoot.dataset.pickerUrl}?${params.toString()}`).catch((err) => {
            if (err.name !== 'AbortError') showStatus(picksRoot.dataset.error, 'error');
        });
    };
    pickerSearchForm?.addEventListener('submit', (e) => { e.preventDefault(); runPickerSearch(); });
    pickerSearchForm?.querySelector('input[name="q"]')?.addEventListener('input', () => { clearTimeout(pickerTimer); pickerTimer = setTimeout(runPickerSearch, 300); });
    pickerSearchForm?.querySelectorAll('select').forEach((s) => s.addEventListener('change', runPickerSearch));

    pickerResults?.addEventListener('change', (e) => {
        const cb = e.target.closest('[data-picker-checkbox]');
        if (cb) {
            if (cb.checked) selectedPickerIds.add(cb.value);
            else selectedPickerIds.delete(cb.value);
            syncPickerState();
            return;
        }
        const pageAll = e.target.closest('[data-picker-select-page]');
        if (pageAll) {
            pickerResults.querySelectorAll('[data-picker-checkbox]').forEach((box) => {
                box.checked = pageAll.checked;
                if (pageAll.checked) selectedPickerIds.add(box.value);
                else selectedPickerIds.delete(box.value);
            });
            syncPickerState();
        }
    });

    picksRoot.addEventListener('submit', async (e) => {
        const addForm = e.target.closest('[data-picker-add-form]');
        if (addForm) {
            e.preventDefault();
            if (selectedPickerIds.size === 0) return;
            const fd = new FormData();
            selectedPickerIds.forEach((id) => fd.append('product_ids[]', id));
            const res = await fetch(addForm.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: fd });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) { showStatus(data.message || picksRoot.dataset.error, 'error'); return; }
            showStatus(data.message || '', 'success');
            dialog?.close();
            await reloadList();
            return;
        }
        const removeForm = e.target.closest('[data-remove-pick-form]');
        if (removeForm) {
            e.preventDefault();
            const ok = window.bwAlerts
                ? await window.bwAlerts.confirm(removeForm.dataset.confirm || 'Remove?', removeForm)
                : window.confirm(removeForm.dataset.confirm || 'Remove?');
            if (!ok) return;
            const res = await fetch(removeForm.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: new FormData(removeForm) });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) { showStatus(data.message || picksRoot.dataset.error); return; }
            showStatus(data.message || '');
            await reloadList();
        }
    });

    picksRoot.addEventListener('click', async (e) => {
        const moveBtn = e.target.closest('[data-move-pick]');
        if (moveBtn) {
            const row = moveBtn.closest('[data-pick-row]');
            const res = await fetch(moveBtn.dataset.moveUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ direction: moveBtn.dataset.movePick, version: Number(picksRoot.dataset.version) }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) { showStatus(data.message || picksRoot.dataset.error); await reloadList(); return; }
            showStatus(data.message || '');
            await reloadList();
            return;
        }

        const saveBtn = e.target.closest('[data-save-order]');
        if (saveBtn) {
            const order = [...picksRoot.querySelectorAll('[data-pick-row]')].map((r) => Number(r.dataset.productId));
            const res = await fetch(picksRoot.dataset.reorderUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ order, version: Number(picksRoot.dataset.version) }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) { showStatus(data.message || picksRoot.dataset.error); await reloadList(); return; }
            showStatus(data.message || '');
            await reloadList();
            return;
        }

        const bulkBtn = e.target.closest('[data-bulk-remove]');
        if (bulkBtn) {
            const ids = [...picksRoot.querySelectorAll('[data-pick-checkbox]:checked')].map((c) => Number(c.value));
            if (!ids.length) return;
            const ok = window.bwAlerts
                ? await window.bwAlerts.confirm(bulkBtn.dataset.confirm || 'Remove?', bulkBtn)
                : window.confirm(bulkBtn.dataset.confirm || 'Remove?');
            if (!ok) return;
            const res = await fetch(picksRoot.dataset.bulkUrl, {
                method: 'DELETE',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ product_ids: ids }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) { showStatus(data.message || picksRoot.dataset.error); return; }
            showStatus(data.message || '');
            await reloadList();
        }
    });

    picksRoot.addEventListener('change', (e) => {
        if (e.target.matches('[data-select-all-picks]')) {
            picksRoot.querySelectorAll('[data-pick-checkbox]').forEach((cb) => { cb.checked = e.target.checked; });
        }
        const anyChecked = picksRoot.querySelectorAll('[data-pick-checkbox]:checked').length > 0;
        const bulkBtn = picksRoot.querySelector('[data-bulk-remove]');
        if (bulkBtn) bulkBtn.disabled = !anyChecked;
    });

    picksRoot.addEventListener('dragstart', (e) => {
        const row = e.target.closest('[data-pick-row][draggable="true"]');
        if (row) draggedRow = row;
    });
    picksRoot.addEventListener('dragover', (e) => {
        if (draggedRow && e.target.closest('[data-pick-row]')) e.preventDefault();
    });
    picksRoot.addEventListener('drop', (e) => {
        const target = e.target.closest('[data-pick-row]');
        if (!draggedRow || !target || draggedRow === target) return;
        e.preventDefault();
        const tbody = target.parentElement;
        const rows = [...tbody.children];
        if (rows.indexOf(draggedRow) < rows.indexOf(target)) target.after(draggedRow);
        else target.before(draggedRow);
        const saveBtn = picksRoot.querySelector('[data-save-order]');
        if (saveBtn) saveBtn.hidden = false;
        draggedRow = null;
    });
}

// 5. F10 Price Filters Admin Page
const priceAdmin = document.querySelector('[data-price-admin]');
if (priceAdmin) {
    const statusBox = priceAdmin.querySelector('[data-price-status]');
    const showPriceStatus = (msg) => {
        if (!statusBox) return;
        statusBox.textContent = msg;
        statusBox.hidden = !msg;
    };
    const syncVersions = (v) => {
        priceAdmin.dataset.version = String(v);
        priceAdmin.querySelectorAll('input[name="version"]').forEach((i) => { i.value = String(v); });
    };
    const reloadPriceRows = async () => {
        const indexUrl = priceAdmin.dataset.indexUrl;
        if (!indexUrl) return;
        const sep = indexUrl.includes('?') ? '&' : '?';
        const res = await fetch(`${indexUrl}${sep}partial=1`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        const tbody = priceAdmin.querySelector('[data-price-tbody]');
        const preview = priceAdmin.querySelector('[data-price-preview]');
        const addForm = priceAdmin.querySelector('[data-price-add-form]');
        if (tbody && typeof data.tbody_html === 'string') tbody.innerHTML = data.tbody_html;
        if (preview && typeof data.preview_html === 'string') preview.innerHTML = data.preview_html;
        if (addForm && typeof data.can_add === 'boolean') addForm.hidden = !data.can_add;
        if (data.version) syncVersions(data.version);
    };
    priceAdmin.addEventListener('submit', async (e) => {
        const form = e.target.closest('[data-price-section-form], [data-price-add-form], [data-price-update-form], [data-price-delete-form]');
        if (!form) return;
        e.preventDefault();
        if (form.dataset.confirm) {
            const ok = window.bwAlerts
                ? await window.bwAlerts.confirm(form.dataset.confirm, form)
                : window.confirm(form.dataset.confirm);
            if (!ok) return;
        }
        const btn = form.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; btn.classList.add('is-pending'); btn.setAttribute('aria-busy', 'true'); }
        try {
            const res = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: new FormData(form) });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                showPriceStatus(data.message || Object.values(data.errors || {}).flat()[0] || priceAdmin.dataset.error);
                return;
            }
            if (data.version) syncVersions(data.version);
            showPriceStatus(data.message || '');
            if (form.matches('[data-price-add-form]')) form.reset();
            if (form.matches('[data-price-add-form], [data-price-update-form], [data-price-delete-form]')) {
                await reloadPriceRows();
            }
        } finally {
            delete form.dataset.submitting;
            if (btn) { btn.disabled = false; btn.classList.remove('is-pending'); btn.removeAttribute('aria-busy'); }
        }
    });
    priceAdmin.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-price-move]');
        if (!btn) return;
        const row = btn.closest('[data-price-row]');
        const tbody = row.parentElement;
        if (btn.dataset.priceMove === 'up' && row.previousElementSibling) row.previousElementSibling.before(row);
        else if (btn.dataset.priceMove === 'down' && row.nextElementSibling) row.nextElementSibling.after(row);
        else return;
        const order = [...tbody.querySelectorAll('[data-price-row]')].map((r) => Number(r.dataset.id));
        const res = await fetch(priceAdmin.dataset.reorderUrl, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify({ order, version: Number(priceAdmin.dataset.version) }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) { showPriceStatus(data.message || priceAdmin.dataset.error); return; }
        if (data.version) syncVersions(data.version);
        showPriceStatus(data.message || '');
    });
}
