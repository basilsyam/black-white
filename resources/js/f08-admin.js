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
        const submitter = event.submitter || asyncProductForm.querySelector('[type="submit"]');
        asyncProductStatus.hidden = true;
        try {
            const res = await fetch(asyncProductForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: new FormData(asyncProductForm),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = data.message || Object.values(data.errors || {}).flat()[0] || 'Error';
                asyncProductStatus.textContent = msg;
                asyncProductStatus.hidden = false;
                return;
            }
            if (data.version) {
                const verInput = asyncProductForm.querySelector('input[name="version"]');
                if (verInput) verInput.value = String(data.version);
            }
            asyncProductStatus.textContent = data.show_url ? `Saved (${data.show_url})` : 'Saved';
            asyncProductStatus.hidden = false;
            const upload = document.querySelector('[data-inline-image-upload]');
            const uploadForm = upload?.querySelector('[data-inline-image-form]');
            if (upload && uploadForm && data.product?.id) {
                uploadForm.action = asyncProductForm.dataset.imageUrlTemplate.replace('__PRODUCT__', data.product.id);
                upload.hidden = false;
                upload.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            asyncProductForm.dataset.submitting = 'false';
        } catch {
            asyncProductStatus.textContent = 'Network error';
            asyncProductStatus.hidden = false;
        } finally {
            delete asyncProductForm.dataset.submitting;
            if (submitter) {
                submitter.disabled = false;
                submitter.removeAttribute('aria-busy');
            }
        }
    });
}

document.querySelectorAll('[data-inline-image-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const status = form.parentElement?.querySelector('[data-inline-image-status]');
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: new FormData(form) });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'Upload failed');
            status.textContent = form.parentElement?.dataset.successText || 'Uploaded';
            status.hidden = false;
            form.reset();
        } catch (error) {
            status.textContent = error.message;
            status.hidden = false;
        } finally { button.disabled = false; }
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

    const showStatus = (msg) => {
        if (!statusBox) return;
        statusBox.textContent = msg;
        statusBox.hidden = !msg;
    };

    const reloadList = async (url = picksRoot.dataset.indexUrl) => {
        const sep = url.includes('?') ? '&' : '?';
        const res = await fetch(`${url}${sep}partial=1`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        listContainer.innerHTML = data.html;
        picksRoot.dataset.version = String(data.version);
    };

    const loadPicker = async (url = picksRoot.dataset.pickerUrl) => {
        const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        pickerResults.innerHTML = data.html;
    };

    picksRoot.querySelector('[data-open-picker]')?.addEventListener('click', async () => {
        dialog?.showModal();
        await loadPicker();
    });
    picksRoot.querySelector('[data-close-picker]')?.addEventListener('click', () => dialog?.close());

    picksRoot.querySelector('[data-picks-filter-form]')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const params = new URLSearchParams(new FormData(e.target));
        await reloadList(`${picksRoot.dataset.indexUrl}?${params.toString()}`);
    });
    picksRoot.querySelector('[data-picks-clear]')?.addEventListener('click', async (e) => {
        e.preventDefault();
        picksRoot.querySelector('[data-picks-filter-form]')?.reset();
        await reloadList(picksRoot.dataset.indexUrl);
    });

    picksRoot.querySelector('[data-picker-search-form]')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const params = new URLSearchParams(new FormData(e.target));
        await loadPicker(`${picksRoot.dataset.pickerUrl}?${params.toString()}`);
    });

    picksRoot.addEventListener('submit', async (e) => {
        const addForm = e.target.closest('[data-picker-add-form]');
        if (addForm) {
            e.preventDefault();
            const res = await fetch(addForm.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: new FormData(addForm) });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) { showStatus(data.message || picksRoot.dataset.error); return; }
            showStatus(data.message || '');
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
        const res = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: new FormData(form) });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            showPriceStatus(data.message || Object.values(data.errors || {}).flat()[0] || priceAdmin.dataset.error);
            delete form.dataset.submitting;
            return;
        }
        if (data.version) syncVersions(data.version);
        showPriceStatus(data.message || '');
        if (form.matches('[data-price-add-form], [data-price-delete-form]')) {
            location.reload();
        }
        delete form.dataset.submitting;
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
