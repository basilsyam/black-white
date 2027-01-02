const root = document.querySelector('[data-cu04]');
if (root) {
    const form = root.querySelector('[data-editor]');
    const list = root.querySelector('[data-list]');
    const status = root.querySelector('[data-status]');
    const token = form.querySelector('[name="_token"]').value;
    const selected = new Map();
    const results = root.querySelector('[data-results]');
    const selectedBox = root.querySelector('[data-selected]');
    const more = root.querySelector('[data-more]');
    let id = null, dirty = false, busy = false, searchController, timer, page = 1, searchVersion = 0;
    const message = text => { status.textContent = text; };
    const request = async (url, options = {}) => {
        const response = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, ...options.headers } });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(body.errors || {}).flat().join(' ') || body.message || root.dataset.error);
        return body;
    };
    const button = (text, attr, fn) => {
        const b = document.createElement('button');
        b.type = 'button'; b.textContent = text; b.setAttribute(attr, ''); b.onclick = fn;
        return b;
    };
    const updatePickerCounts = () => {
        form.querySelectorAll('[data-check-picker]').forEach(picker => {
            const checked = picker.querySelectorAll('input[type="checkbox"]:checked').length;
            const badge = picker.querySelector('[data-picker-count]');
            if (badge) badge.textContent = `(${checked})`;
        });
        const catPicker = form.querySelector('[data-check-picker="category_ids"]');
        if (catPicker) {
            const checkedParents = new Set(
                [...catPicker.querySelectorAll('input[data-parent-id]:checked')].map(cb => cb.dataset.parentId)
            );
            catPicker.querySelectorAll('input[data-child-of]').forEach(cb => {
                const inherited = checkedParents.has(cb.dataset.childOf);
                cb.closest('.cu04-check-item')?.classList.toggle('cu04-check-item--inherited', inherited);
            });
        }
    };
    form.querySelectorAll('[data-check-picker]').forEach(picker => {
        const searchInput = picker.querySelector('[data-picker-search]');
        const items = picker.querySelectorAll('.cu04-check-item');
        searchInput?.addEventListener('input', () => {
            const q = searchInput.value.trim().toLowerCase();
            items.forEach(item => {
                item.hidden = q !== '' && !(item.dataset.label || '').includes(q);
            });
        });
        picker.addEventListener('change', updatePickerCounts);
    });
    let dragKey = null;
    const drawSelected = () => {
        selectedBox.replaceChildren();
        root.querySelector('[data-count]').textContent = '(' + selected.size + ')';
        results.querySelectorAll('[data-pick-id]').forEach(btn => {
            const isSel = selected.has(btn.dataset.pickId);
            btn.classList.toggle('cu04-pick-btn--selected', isSel);
            const mark = btn.querySelector('[data-pick-check]');
            if (mark) mark.hidden = !isSel;
        });
        selected.forEach((p, key) => {
            const row = document.createElement('div');
            row.className = 'cu04-selected-item';
            row.draggable = true;
            row.dataset.key = key;
            row.addEventListener('dragstart', () => { dragKey = key; row.classList.add('cu04-dragging'); });
            row.addEventListener('dragend', () => { dragKey = null; row.classList.remove('cu04-dragging'); });
            row.addEventListener('dragover', e => { e.preventDefault(); });
            row.addEventListener('drop', e => {
                e.preventDefault();
                if (!dragKey || dragKey === key) return;
                const entries = [...selected.entries()];
                const from = entries.findIndex(([k]) => k === dragKey);
                const to = entries.findIndex(([k]) => k === key);
                if (from < 0 || to < 0) return;
                const [moved] = entries.splice(from, 1);
                entries.splice(to, 0, moved);
                selected.clear();
                entries.forEach(([k, v]) => selected.set(k, v));
                dirty = true;
                drawSelected();
            });
            if (p.image) {
                const img = document.createElement('img');
                img.src = p.image; img.alt = ''; img.width = 32; img.height = 32;
                row.append(img);
            }
            const info = document.createElement('span');
            info.className = 'cu04-selected-info';
            info.textContent = [p.name, p.brand, p.sku, p.status_label || p.status].filter(Boolean).join(' · ');
            row.append(info, button('↑', 'data-move-up', () => {
                const entries = [...selected.entries()];
                const index = entries.findIndex(([id]) => id === key);
                if (index < 1) return;
                [entries[index - 1], entries[index]] = [entries[index], entries[index - 1]];
                selected.clear(); entries.forEach(([id, product]) => selected.set(id, product));
                dirty = true; drawSelected();
            }), button('×', 'data-remove', () => { selected.delete(key); dirty = true; drawSelected(); }));
            selectedBox.append(row);
        });
    };
    const search = async (next = 1) => {
        searchController?.abort();
        searchController = new AbortController();
        const version = ++searchVersion;
        try {
            const url = new URL(root.dataset.search);
            url.searchParams.set('q', form.querySelector('[data-query]').value);
            url.searchParams.set('page', next);
            const data = await request(url, { signal: searchController.signal });
            if (version !== searchVersion) return;
            if (next === 1) results.replaceChildren();
            for (const p of data.items) {
                const pid = String(p.id);
                const isSel = selected.has(pid);
                const b = button('', 'data-pick', () => {
                    if (selected.has(pid)) selected.delete(pid);
                    else selected.set(pid, p);
                    dirty = true; drawSelected();
                });
                b.dataset.pickId = pid;
                b.className = 'cu04-pick-btn' + (isSel ? ' cu04-pick-btn--selected' : '');
                if (p.image) {
                    const img = document.createElement('img'); img.src = p.image; img.alt = ''; img.width = 36; img.height = 36; b.append(img);
                }
                const txt = document.createElement('span');
                txt.className = 'cu04-pick-text';
                txt.textContent = [p.name, p.brand, p.sku, p.status_label || p.status].filter(Boolean).join(' · ');
                const check = document.createElement('span');
                check.className = 'cu04-pick-check';
                check.textContent = '✓';
                check.setAttribute('data-pick-check', '');
                check.hidden = !isSel;
                b.append(txt, check);
                results.append(b);
            }
            if (!results.children.length) results.textContent = root.dataset.empty;
            page = data.next_page; more.hidden = !page;
        } catch (e) { if (e.name !== 'AbortError') message(e.message); }
    };
    const syncFields = () => {
        const source = form.elements.source.value;
        root.querySelector('[data-manual]').hidden = !['manual', 'mixed'].includes(source);
        root.querySelector('[data-filters]').hidden = !['automatic', 'mixed'].includes(source);
        const typeWrap = root.querySelector('[data-type-wrap]');
        if (typeWrap) typeWrap.hidden = ['manual', 'system'].includes(source);
        root.querySelector('[data-images]').hidden = form.elements.banner_mode.value === 'title';
    };
    const setPreview = (device, url) => {
        const box = form.querySelector(`[data-preview="${device}"]`);
        const flag = form.querySelector(`[data-remove-flag="${device}"]`);
        if (!box) return;
        const img = box.querySelector('img');
        if (url) {
            img.src = url;
            box.hidden = false;
            if (flag) flag.value = '0';
        } else {
            img.src = '';
            box.hidden = true;
        }
    };
    const close = () => {
        if (dirty && !confirm(root.dataset.unsaved)) return false;
        dirty = false; form.hidden = true; return true;
    };
    const open = async (key = null) => {
        if (busy || (!form.hidden && !close())) return;
        form.reset(); selected.clear(); id = key;
        ['desktop', 'tablet', 'mobile'].forEach(d => setPreview(d, null));
        form.elements.source.disabled = false; form.elements.product_type.disabled = false;
        [...form.elements.source.options].forEach(o => {
            const hideSystem = o.value === 'system';
            o.disabled = hideSystem;
            o.hidden = hideSystem;
        });
        if (key) {
            try {
                const { section: s, products, image_urls: imageUrls } = await request(root.dataset.base + '/' + key);
                for (const [name, value] of Object.entries(s)) {
                    const el = form.elements.namedItem(name);
                    if (el && !['source', 'product_type'].includes(name) && el.type !== 'file') {
                        if (el.type === 'checkbox') el.checked = !!value;
                        else if (el.type === 'datetime-local') el.value = value ? value.slice(0, 16) : '';
                        else if (typeof value !== 'object') el.value = value ?? '';
                    }
                }
                form.elements.source.value = s.source; form.elements.product_type.value = s.product_type || '';
                [...form.elements.source.options].forEach(o => {
                    if (o.value === 'system') {
                        o.disabled = !s.system_key;
                        o.hidden = !s.system_key;
                    }
                });
                form.elements.source.disabled = !!s.system_key;
                form.elements.product_type.disabled = !!s.system_key;
                for (const [k, v] of Object.entries(s.filters || {})) {
                    if (Array.isArray(v)) {
                        const set = new Set(v.map(String));
                        form.querySelectorAll(`input[name="filters[${k}][]"]`).forEach(cb => {
                            cb.checked = set.has(cb.value);
                        });
                        continue;
                    }
                    const el = form.elements.namedItem('filters[' + k + ']');
                    if (el) el.value = v ?? '';
                }
                for (const p of products) selected.set(String(p.id), {
                    id: p.id,
                    name: p.name || p['name_' + document.documentElement.lang] || p.name_en,
                    brand: p.brand,
                    sku: p.sku,
                    status: p.status,
                    status_label: p.status_label,
                    image: p.image,
                });
                if (imageUrls) {
                    ['desktop', 'tablet', 'mobile'].forEach(d => setPreview(d, imageUrls[d] || null));
                }
            } catch (e) { message(e.message); return; }
        }
        dirty = false; updatePickerCounts(); drawSelected(); syncFields(); form.hidden = false; form.scrollIntoView({ block: 'nearest' });
        if (!root.querySelector('[data-manual]').hidden) search();
    };
    root.querySelector('[data-new]').onclick = () => open();
    root.querySelector('[data-close]').onclick = close;
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', syncFields);
    form.querySelectorAll('[data-file-input]').forEach(input => {
        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (file) {
                setPreview(input.dataset.fileInput, URL.createObjectURL(file));
                dirty = true;
            }
        });
    });
    form.querySelectorAll('[data-remove-image]').forEach(btn => {
        btn.addEventListener('click', () => {
            const device = btn.dataset.removeImage;
            const input = form.querySelector(`[data-file-input="${device}"]`);
            if (input) input.value = '';
            const flag = form.querySelector(`[data-remove-flag="${device}"]`);
            if (flag) flag.value = '1';
            setPreview(device, null);
            dirty = true;
        });
    });
    form.querySelector('[data-query]').oninput = () => { clearTimeout(timer); timer = setTimeout(() => search(), 300); };
    more.onclick = () => page && search(page);
    form.onsubmit = async e => {
        e.preventDefault(); if (busy) return;
        busy = true; const submit = form.querySelector('[type=submit]'); submit.disabled = true;
        const data = new FormData(form);
        data.set('filters_present', '1');
        data.set('source', form.elements.source.value); data.set('product_type', form.elements.product_type.value);
        for (const key of ['is_active', 'show_title']) data.set(key, form.elements[key].checked ? '1' : '0');
        for (const key of [...data.keys()]) if (key.startsWith('filters[') && data.get(key) === '') data.delete(key);
        if (['manual', 'mixed'].includes(form.elements.source.value) && !form.elements.source.disabled) {
            if (!selected.size) data.set('clear_products', '1');
            selected.forEach(p => data.append('product_ids[]', p.id));
        }
        if (id) data.set('_method', 'PATCH');
        try {
            const body = await request(root.dataset.base + (id ? '/' + id : ''), { method: 'POST', body: data });
            const s = body.section;
            let row = list.querySelector('[data-id="' + s.id + '"]');
            if (!row) {
                row = document.createElement('div'); row.className = 'cu04-row'; row.dataset.id = s.id;
                const name = document.createElement('strong'); row.append(name);
                for (const [label, attr] of [['✎','data-edit'],['↑','data-up'],['↓','data-down'],['×','data-delete']]) row.append(button(label, attr, null));
                list.append(row);
            }
            row.querySelector('strong').textContent = s['name_' + document.documentElement.lang] || s.name_en;
            dirty = false; form.hidden = true; message(body.message);
        } catch (e) { message(e.message); }
        finally { busy = false; submit.disabled = false; }
    };
    list.onclick = async e => {
        const row = e.target.closest('[data-id]'); if (!row || busy) return;
        if (e.target.closest('[data-edit]')) return open(row.dataset.id);
        if (e.target.closest('[data-delete]')) {
            if (!confirm(root.dataset.confirm)) return;
            try { const b = await request(root.dataset.base + '/' + row.dataset.id, { method: 'DELETE' }); row.remove(); message(b.message); }
            catch (err) { message(err.message); }
        }
        const up = e.target.closest('[data-up]'), down = e.target.closest('[data-down]');
        if (up || down) {
            const other = up ? row.previousElementSibling : row.nextElementSibling;
            if (!other) return;
            if (up) list.insertBefore(row, other); else list.insertBefore(other, row);
            try {
                const b = await request(root.dataset.base + '/reorder', { method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ order: [...list.children].map(r => Number(r.dataset.id)), offset: Number(root.dataset.offset || 0) }) });
                message(b.message);
            } catch (err) { if (up) list.insertBefore(other, row); else list.insertBefore(row, other); message(err.message); }
        }
    };
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
}
