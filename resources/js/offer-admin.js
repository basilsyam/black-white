import { request, extractErrorMessage, setButtonLoading } from './bw-async';

const initialized = new WeakSet();

function bindStatistics() {
    document.querySelectorAll('[data-offer-statistics]').forEach(panel => {
        if (initialized.has(panel)) return;
        initialized.add(panel);
        const form = panel.querySelector('form'), output = panel.querySelector('[data-offer-statistics-result]');
        let loaded = false, controller, sequence = 0;
        const load = async () => {
            controller?.abort(); controller = new AbortController(); const token = ++sequence;
            const url = new URL(panel.dataset.url); url.search = new URLSearchParams(new FormData(form));
            try {
                const { data } = await request(url, { signal: controller.signal, loadingButton: form.querySelector('[type="submit"]') });
                if (token !== sequence) return;
                const labels = JSON.parse(output.dataset.labels); output.replaceChildren();
                const grid = document.createElement('div');
                grid.style.cssText = 'display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:.65rem;';
                for (const [key, label] of Object.entries(labels)) {
                    const card = document.createElement('div'); card.className = 'cu04-card'; card.style.padding = '.65rem';
                    const lbl = document.createElement('span'); lbl.className = 'f15-muted'; lbl.textContent = label;
                    const val = document.createElement('strong'); val.style.display = 'block'; val.style.fontSize = '1.15rem';
                    const num = Number(data.statistics[key] || 0);
                    val.textContent = key.endsWith('_agorot')
                        ? new Intl.NumberFormat(document.documentElement.lang, { style: 'currency', currency: 'ILS' }).format(num / 100)
                        : new Intl.NumberFormat(document.documentElement.lang).format(num);
                    card.append(lbl, val); grid.append(card);
                }
                output.append(grid);
                loaded = true;
            } catch (error) {
                if (error.name !== 'AbortError') output.textContent = extractErrorMessage(error, panel.dataset.error);
            }
        };
        panel.addEventListener('toggle', () => { if (panel.open && !loaded) load(); });
        form.addEventListener('submit', event => { event.preventDefault(); load(); });
    });
}
bindStatistics();

// Show page live state synchronization (stop / resume / historical pagination without Full Page Reload)
const showRoot = document.querySelector('[data-offer-show-root]');
if (showRoot) {
    let showController;
    const refreshShow = async (url, feedbackMsg = null, isError = false) => {
        showController?.abort();
        showController = new AbortController();
        showRoot.setAttribute('aria-busy', 'true');
        try {
            const { data: html } = await request(url, {
                headers: { 'X-Offer-Show': '1' },
                expect: 'html',
                signal: showController.signal,
            });
            showRoot.innerHTML = html;
            if (url !== location.href) history.replaceState({}, '', url);
            bindStatistics();
            if (feedbackMsg) {
                const fb = showRoot.querySelector('[data-offer-command-feedback]');
                if (fb) {
                    fb.className = 'bw-alert ' + (isError ? 'bw-alert--error' : 'bw-alert--success');
                    fb.textContent = feedbackMsg;
                    fb.hidden = false;
                }
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                const fb = showRoot.querySelector('[data-offer-command-feedback]');
                if (fb) {
                    fb.className = 'bw-alert bw-alert--error';
                    fb.textContent = extractErrorMessage(error, fb.dataset.error);
                    fb.hidden = false;
                }
            }
        } finally {
            showRoot.removeAttribute('aria-busy');
        }
    };

    document.addEventListener('offer:changed', (e) => {
        refreshShow(showRoot.dataset.url || location.href, e.detail?.message || null, false);
    });

    showRoot.addEventListener('click', (e) => {
        const link = e.target.closest('[data-offer-show-pagination] a');
        if (link?.href) {
            e.preventDefault();
            refreshShow(link.href);
        }
    });
}

// List filters & pagination
const filters = document.querySelector('[data-offer-filter]');
if (filters) {
    const results = document.querySelector('[data-offer-results]');
    let controller, sequence = 0, timer;
    const refresh = async (url, feedbackMsg = null) => {
        controller?.abort(); controller = new AbortController(); const token = ++sequence;
        results.setAttribute('aria-busy', 'true');
        try {
            const { data: html } = await request(url, {
                headers: { 'X-Offer-List': '1' },
                expect: 'html',
                signal: controller.signal,
            });
            if (token === sequence) {
                results.innerHTML = html;
                history.replaceState({}, '', url);
                if (feedbackMsg) {
                    const msg = results.querySelector('[data-offer-command-feedback]');
                    if (msg) {
                        msg.className = 'bw-alert bw-alert--success';
                        msg.textContent = feedbackMsg;
                        msg.hidden = false;
                    }
                }
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                const message = results.querySelector('[data-offer-command-feedback]');
                if (message) {
                    message.textContent = extractErrorMessage(error, message.dataset.error);
                    message.className = 'bw-alert bw-alert--error';
                    message.hidden = false;
                }
            }
        } finally {
            if (token === sequence) results.removeAttribute('aria-busy');
        }
    };
    document.addEventListener('offer:changed', (e) => refresh(location.href, e.detail?.message || null));
    filters.addEventListener('submit', event => {
        event.preventDefault();
        const url = new URL(filters.action);
        url.search = new URLSearchParams(new FormData(filters));
        refresh(url);
    });
    filters.addEventListener('change', () => filters.requestSubmit());
    filters.querySelector('[type=search]')?.addEventListener('input', () => {
        clearTimeout(timer); timer = setTimeout(() => filters.requestSubmit(), 250);
    });
    results.addEventListener('click', event => {
        const link = event.target.closest('a[href*="page="]');
        if (link) { event.preventDefault(); refresh(link.href); }
    });
}

function initialize(form) {
    if (!form || initialized.has(form)) return;
    initialized.add(form);

    let labels = {};
    try { labels = JSON.parse(form.dataset.previewLabels || '{}'); } catch { labels = {}; }
    form.dataset.overlap = form.querySelector('[data-offer-overlap]')?.textContent || '';
    for (const audience of ['retail', 'wholesale']) {
        form.dataset[audience] = form.querySelector(`[name="${audience}_method"]`)?.closest('fieldset')?.querySelector('legend')?.textContent || audience;
    }

    const scope = form.querySelector('[data-offer-scope]');
    const search = form.querySelector('[data-offer-search]');
    const options = form.querySelector('[data-offer-options]');
    const skeleton = form.querySelector('[data-offer-options-skeleton]');
    const selected = form.querySelector('[data-offer-selected]');
    const selectedBadge = form.querySelector('[data-offer-selected-count]');
    const feedback = form.querySelector('[data-offer-feedback]');
    const more = form.querySelector('[data-offer-more]');

    const initialSelectedHtml = selected ? selected.innerHTML : '';

    const updateSelectedCount = () => {
        if (!selectedBadge) return;
        const count = selected.querySelectorAll('input:checked').length;
        selectedBadge.textContent = `${labels.selected_count || ''}: ${count}`;
    };

    form.querySelectorAll('[data-offer-audience]').forEach(group => {
        const toggle = group.querySelector('input[type=checkbox]');
        const fields = group.querySelector('[data-offer-audience-fields]');
        const methodSel = group.querySelector('[data-offer-method]');
        const unitEl = group.querySelector('[data-amount-unit]');
        const labelEl = group.querySelector('[data-amount-label]');
        const amountInput = group.querySelector('input[name$="_amount"]');
        const sync = () => { fields.hidden = !toggle.checked; };
        const syncMethod = () => {
            if (!methodSel) return;
            const isFixed = methodSel.value === 'fixed_price';
            if (unitEl) unitEl.textContent = isFixed ? '₪' : '%';
            if (labelEl) {
                labelEl.textContent = isFixed
                    ? (labelEl.dataset.fixedLabel || labelEl.textContent)
                    : (labelEl.dataset.pctLabel || labelEl.textContent);
            }
            if (amountInput) {
                amountInput.placeholder = isFixed
                    ? (amountInput.dataset.fixedPlaceholder || '')
                    : (amountInput.dataset.pctPlaceholder || '');
            }
        };
        toggle.addEventListener('change', sync);
        methodSel?.addEventListener('change', syncMethod);
        sync();
        syncMethod();
    });

    const fields = { products: 'product_ids[]', variants: 'variant_ids[]', brands: 'brand_ids[]', categories: 'category_ids[]' };
    let page = 1, timer, controller, sequence = 0;

    async function load(append = false) {
        form.querySelector('[data-offer-types]').hidden = scope.value !== 'product_types';
        form.querySelector('[data-offer-targets]').hidden = !fields[scope.value];
        const searchWrap = form.querySelector('[data-offer-search-wrap]');
        if (searchWrap) searchWrap.hidden = !fields[scope.value];

        const fixed = form.querySelector('[name=quick_product_id]');
        const fixedWholeProduct = Boolean(fixed && scope.value === 'products');
        options.hidden = fixedWholeProduct;
        if (searchWrap && fixedWholeProduct) searchWrap.hidden = true;
        if (fixedWholeProduct) { options.replaceChildren(); more.hidden = true; return; }
        if (!fields[scope.value]) return;

        controller?.abort(); controller = new AbortController(); const token = ++sequence;
        if (skeleton && !append) skeleton.hidden = false;
        const url = new URL(form.dataset.targetUrl, location.href);
        url.search = new URLSearchParams({ kind: scope.value, q: search.value, page: String(page) });
        if (fixed) url.searchParams.set('product_id', fixed.value);

        try {
            const { data } = await request(url, { signal: controller.signal });
            if (token !== sequence) return;
            if (!append) options.replaceChildren();
            const selectedIds = new Set([...selected.querySelectorAll('input')].filter(i => i.name === fields[scope.value]).map(i => i.value));
            for (const item of data.items) {
                if (selectedIds.has(String(item.id))) continue;
                const label = document.createElement('label');
                label.className = 'cu04-card';
                label.style.cssText = 'display:flex; align-items:center; gap:.5rem; padding:.5rem .65rem; cursor:pointer;';
                const input = document.createElement('input');
                input.type = 'checkbox'; input.name = fields[scope.value]; input.value = item.id;
                label.append(input);
                if (item.thumbnail) {
                    const img = document.createElement('img');
                    img.src = item.thumbnail; img.width = 32; img.height = 32; img.loading = 'lazy'; img.alt = '';
                    img.style.cssText = 'border-radius:6px; object-fit:cover; flex-shrink:0;';
                    label.append(img);
                }
                const text = document.createElement('bdi'); text.textContent = item.label;
                label.append(text); options.append(label);
            }
            more.hidden = !data.next;
        } catch (error) {
            if (error.name !== 'AbortError') {
                feedback.className = 'bw-alert bw-alert--error';
                feedback.textContent = extractErrorMessage(error, form.dataset.error);
                feedback.hidden = false;
            }
        } finally {
            if (skeleton && token === sequence) skeleton.hidden = true;
        }
    }

    scope.addEventListener('change', () => { selected.replaceChildren(); updateSelectedCount(); page = 1; load(); });
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { page = 1; load(); }, 300); });
    more.addEventListener('click', () => { page++; load(true); });
    options.addEventListener('change', event => {
        if (event.target.checked) {
            const lbl = event.target.closest('label');
            lbl.className = 'cu04-badge';
            lbl.style.cssText = 'display:inline-flex; align-items:center; gap:.35rem; cursor:pointer;';
            selected.append(lbl);
            updateSelectedCount();
        }
    });
    selected.addEventListener('change', event => {
        if (!event.target.checked) {
            event.target.closest('label').remove();
            updateSelectedCount();
            page = 1;
            load();
        }
    });

    let previewController, previewSequence = 0, previewTimer, hasPreview = false;
    form.addEventListener('input', () => {
        if (hasPreview) {
            clearTimeout(previewTimer);
            previewTimer = setTimeout(() => form.querySelector('[data-offer-preview]')?.click(), 350);
        }
    });

    form.querySelector('[data-offer-preview]')?.addEventListener('click', async () => {
        const output = form.querySelector('[data-offer-preview-result]');
        const previewBtn = form.querySelector('[data-offer-preview]');
        const body = new FormData(form); body.delete('_method');
        previewController?.abort(); previewController = new AbortController(); const token = ++previewSequence;
        output.setAttribute('aria-busy', 'true');
        setButtonLoading(previewBtn, true);
        try {
            const { data } = await request(form.dataset.previewUrl, {
                method: 'POST',
                body,
                signal: previewController.signal,
            });
            if (token !== previewSequence) return;
            hasPreview = true;
            output.replaceChildren();

            const retailConflicts = data.conflicts?.retail || [];
            const wholesaleConflicts = data.conflicts?.wholesale || [];
            const totalConflicts = retailConflicts.length + wholesaleConflicts.length;

            const summary = document.createElement('div');
            summary.style.cssText = 'display:flex; gap:.65rem; flex-wrap:wrap; margin-bottom:.75rem;';
            for (const [lbl, val] of [
                [labels.products_count || 'Products', data.product_count ?? 0],
                [labels.variants_count || 'Variants', data.variant_count ?? 0],
                [labels.conflicts_count || 'Conflicts', totalConflicts],
            ]) {
                const pill = document.createElement('span');
                pill.className = 'cu04-badge';
                pill.textContent = `${lbl}: ${val}`;
                summary.append(pill);
            }
            output.append(summary);

            if (data.variants.length) {
                const wrap = document.createElement('div'); wrap.className = 'bw-table-wrap';
                const tbl = document.createElement('table'); tbl.className = 'bw-table';
                const thead = document.createElement('thead');
                const htr = document.createElement('tr');
                for (const col of [
                    labels.product, labels.variant, labels.sku, labels.audience,
                    labels.original, labels.direct, labels.offer_disc, labels.mode,
                    labels.final, labels.total_pct, labels.savings, labels.conflict
                ]) {
                    const th = document.createElement('th'); th.textContent = col || ''; htr.append(th);
                }
                thead.append(htr); tbl.append(thead);

                const tb = document.createElement('tbody');
                const conflictMap = new Map();
                for (const c of retailConflicts) conflictMap.set(`retail:${c.variant_id}`, c);
                for (const c of wholesaleConflicts) conflictMap.set(`wholesale:${c.variant_id}`, c);

                for (const variant of data.variants) {
                    const entries = Object.entries(variant.prices || {});
                    if (!entries.length) {
                        const tr = document.createElement('tr');
                        const tdP = document.createElement('td'); tdP.textContent = variant.product || '—';
                        const tdV = document.createElement('td'); tdV.textContent = variant.label || '—';
                        const tdS = document.createElement('td'); tdS.textContent = variant.sku || '—';
                        const tdRest = document.createElement('td'); tdRest.colSpan = 9; tdRest.textContent = '—';
                        tr.append(tdP, tdV, tdS, tdRest);
                        tb.append(tr);
                        continue;
                    }
                    for (const [aud, price] of entries) {
                        const tr = document.createElement('tr');
                        const conf = conflictMap.get(`${aud}:${variant.id}`);
                        const offerDisp = price.offer_method === 'fixed_price'
                            ? `${(price.offer_value / 100).toFixed(2)} ₪`
                            : `${(price.offer_value / 100).toFixed(2)}%`;
                        const directDisp = price.with_direct_discount
                            ? `${(price.direct_bps / 100).toFixed(2)}%`
                            : `${(price.direct_bps / 100).toFixed(2)}% (${labels.excluded || 'excluded'})`;
                        const cells = [
                            variant.product || '—',
                            variant.label || '—',
                            variant.sku || '—',
                            form.dataset[aud] || aud,
                            `${(price.base_agorot / 100).toFixed(2)} ₪`,
                            directDisp,
                            offerDisp,
                            price.with_direct_discount ? (labels.with_direct || '') : (labels.without_direct || ''),
                            `${(price.final_agorot / 100).toFixed(2)} ₪`,
                            `${price.total_discount_percent ?? 0}%`,
                            `${(price.savings_agorot / 100).toFixed(2)} ₪`,
                            conf ? `${labels.conflict_with || ''} ${conf.offer_name}` : (labels.no_conflict || '—'),
                        ];
                        cells.forEach((val, idx) => {
                            const td = document.createElement('td');
                            td.textContent = val;
                            if (idx === 8) td.style.fontWeight = '700';
                            if (idx === 11 && conf) td.style.color = '#dc2626';
                            tr.append(td);
                        });
                        tb.append(tr);
                    }
                }
                tbl.append(tb); wrap.append(tbl); output.append(wrap);
            } else {
                const empty = document.createElement('p'); empty.className = 'f15-muted'; empty.textContent = labels.empty_targets || '';
                output.append(empty);
            }

            const hasConflicts = totalConflicts > 0;
            const ackWrap = form.querySelector('[data-offer-ack-wrap]');
            const ackInput = ackWrap?.querySelector('input[type="checkbox"]');
            if (ackWrap) ackWrap.hidden = !hasConflicts;
            if (ackInput && !hasConflicts) ackInput.checked = false;
            if (hasConflicts) {
                const warning = document.createElement('div');
                warning.className = 'bw-alert bw-alert--error';
                warning.style.marginTop = '.65rem';
                const pMain = document.createElement('p');
                pMain.style.margin = '0';
                pMain.textContent = form.dataset.overlap;
                warning.append(pMain);

                const allConflicts = [
                    ...retailConflicts.map(c => ({ ...c, aud: form.dataset.retail || 'retail' })),
                    ...wholesaleConflicts.map(c => ({ ...c, aud: form.dataset.wholesale || 'wholesale' })),
                ];
                const increased = allConflicts.filter(c => c.price_increased);
                if (increased.length) {
                    const ul = document.createElement('ul');
                    ul.style.margin = '.4rem 0 0';
                    for (const c of increased) {
                        const li = document.createElement('li');
                        const cur = (c.current_final_agorot / 100).toFixed(2);
                        const nxt = (c.new_final_agorot / 100).toFixed(2);
                        const diff = (c.price_diff_agorot / 100).toFixed(2);
                        li.textContent = `${labels.price_increase_warning || 'Price increase'}: ${c.product_name || ''} (${c.variant_label || c.sku}) [${c.aud}] — ${c.offer_name}: ${cur} ₪ → ${nxt} ₪ (+${diff} ₪)`;
                        ul.append(li);
                    }
                    warning.append(ul);
                }
                output.append(warning);
            }
        } catch (error) {
            if (error.name !== 'AbortError' && token === previewSequence) {
                output.textContent = extractErrorMessage(error, form.dataset.error);
            }
        } finally {
            if (token === previewSequence) {
                output.removeAttribute('aria-busy');
                setButtonLoading(previewBtn, false);
            }
        }
    });

    let saveMode = 'list';
    const saveAnotherBtn = form.querySelector('[data-offer-save-another]');
    const clearBtn = form.querySelector('[data-offer-clear]');
    const resetSavedBtn = form.querySelector('[data-offer-reset-saved]');
    let dirty = false;
    form.addEventListener('input', () => { dirty = true; });

    saveAnotherBtn?.addEventListener('click', () => {
        saveMode = 'another';
        form.requestSubmit();
    });
    clearBtn?.addEventListener('click', () => {
        if (dirty && !confirm(form.dataset.confirmClear || '')) return;
        form.reset();
        selected.replaceChildren();
        updateSelectedCount();
        form.querySelector('[data-offer-preview-result]')?.replaceChildren();
        dirty = false;
    });
    resetSavedBtn?.addEventListener('click', () => {
        if (dirty && !confirm(form.dataset.confirmReset || '')) return;
        form.reset();
        if (selected) selected.innerHTML = initialSelectedHtml;
        form.querySelectorAll('[data-offer-audience]').forEach(g => {
            const toggle = g.querySelector('input[type=checkbox]');
            const fieldsBox = g.querySelector('[data-offer-audience-fields]');
            if (toggle && fieldsBox) fieldsBox.hidden = !toggle.checked;
        });
        form.querySelector('[data-offer-preview-result]')?.replaceChildren();
        updateSelectedCount();
        page = 1;
        load();
        dirty = false;
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const submit = form.querySelector('[type=submit]');
        feedback.hidden = true; feedback.textContent = '';

        try {
            const { skipped, data } = await request(form.action, {
                method: 'POST',
                body: new FormData(form),
                lockTarget: form,
                loadingButton: submit,
            });
            if (skipped) return;
            dirty = false;
            feedback.className = 'bw-alert bw-alert--success';
            feedback.textContent = form.dataset.saved;
            feedback.hidden = false;
            document.dispatchEvent(new CustomEvent('offer:changed', { detail: { message: form.dataset.saved } }));
            if (saveMode === 'another') {
                saveMode = 'list';
                form.reset();
                selected.replaceChildren();
                updateSelectedCount();
                form.querySelector('[data-offer-preview-result]')?.replaceChildren();
                const cmd = form.querySelector('[data-offer-command-key]');
                if (cmd && crypto?.randomUUID) cmd.value = crypto.randomUUID();
            } else if (!form.closest('dialog') && form.dataset.indexUrl) {
                window.location.assign(form.dataset.indexUrl);
                return;
            } else if (data?.offer) {
                form.action = data.update_url;
                for (const [name, value] of Object.entries({ _method: 'PATCH', version: data.offer.version, exclude_offer_id: data.offer.id })) {
                    let input = form.querySelector(`[name="${name}"]`);
                    if (!input) { input = document.createElement('input'); input.type = 'hidden'; input.name = name; form.append(input); }
                    input.value = value;
                }
            } else {
                const version = form.querySelector('[name=version]');
                if (version) version.value = Number(version.value) + 1;
            }
        } catch (error) {
            saveMode = 'list';
            feedback.className = 'bw-alert bw-alert--error';
            feedback.textContent = extractErrorMessage(error, form.dataset.error);
            feedback.hidden = false;
            if (error?.errors) {
                const firstFieldName = Object.keys(error.errors)[0];
                const targetInput = form.querySelector(`[name="${firstFieldName}"]`) || form.querySelector(`[name^="${firstFieldName}["]`);
                targetInput?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                targetInput?.focus();
            }
        } finally {
            if (saveAnotherBtn) saveAnotherBtn.disabled = false;
        }
    });

    updateSelectedCount();
    load();
}

document.querySelectorAll('[data-offer-form]').forEach(initialize);

document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-offer-command]');
    if (!form) return;
    event.preventDefault();
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        return;
    }
    const button = form.querySelector('button[type="submit"]') || form.querySelector('button');
    const output = document.querySelector('[data-offer-command-feedback]');
    try {
        const { skipped, data } = await request(form.action, {
            method: 'POST',
            body: new FormData(form),
            lockTarget: form,
            loadingButton: button,
        });
        if (skipped) return;
        const msg = data?.message || output?.dataset.saved || '';
        if (output) {
            output.className = 'bw-alert bw-alert--success';
            output.textContent = msg;
            if (data?.edit_url) {
                const link = document.createElement('a'); link.href = data.edit_url; link.textContent = ' #' + data.id;
                output.append(link);
            }
            output.hidden = false;
        }
        document.dispatchEvent(new CustomEvent('offer:changed', { detail: { message: msg } }));
    } catch (error) {
        if (output) {
            output.className = 'bw-alert bw-alert--error';
            output.textContent = extractErrorMessage(error, output.dataset.error);
            output.hidden = false;
        }
    }
});

document.querySelectorAll('[data-new-product-offer]').forEach(toggle => {
    const form = toggle.closest('form'), fields = form.querySelector('[data-initial-offer]');
    const variantSelection = fields.querySelector('[data-draft-variant-selection]'), variantChoices = fields.querySelector('[data-draft-variants]');
    const draftChoices = () => {
        const saved = new Set([...variantChoices.querySelectorAll('input:checked')].map(input => input.value));
        variantChoices.replaceChildren();
        variantChoices.hidden = variantSelection.value !== 'selected';
        for (const sku of form.querySelectorAll('input[name^="variants["][name$="[sku]"]')) {
            const index = sku.name.match(/^variants\[(\d+)\]/)?.[1];
            if (index === undefined) continue;
            const label = document.createElement('label'), input = document.createElement('input');
            input.type = 'checkbox'; input.name = 'initial_offer[variant_indexes][]'; input.value = index;
            input.checked = saved.has(index); input.disabled = variantChoices.hidden;
            const title = form.querySelector(`[name="variants[${index}][label_${document.documentElement.lang}]"]`);
            label.append(input, document.createTextNode((title?.value || '') + ' · ' + sku.value));
            variantChoices.append(label);
        }
    };
    variantSelection.addEventListener('change', draftChoices);
    form.addEventListener('input', event => { if (event.target.name?.startsWith('variants[')) draftChoices(); });
    toggle.addEventListener('change', () => { fields.hidden = fields.disabled = !toggle.checked; });
    let saved = false;
    const preview = form.querySelector('[data-initial-offer-preview]');
    let previewController, previewVersion = 0;
    preview?.addEventListener('click', async () => {
        previewController?.abort(); previewController = new AbortController(); const version = ++previewVersion;
        const output = form.querySelector('[data-initial-offer-preview-result]');
        try {
            const { data } = await request(preview.dataset.url, {
                method: 'POST',
                body: new FormData(form),
                signal: previewController.signal,
                loadingButton: preview,
            });
            if (version !== previewVersion) return;
            output.replaceChildren();
            for (const item of data.variants) {
                const row = document.createElement('p');
                row.textContent = [item.sku, item.label, item.audience, `${item.base} → ${item.final} ₪`].join(' · ');
                output.append(row);
            }
        } catch (error) {
            if (error.name !== 'AbortError' && version === previewVersion) {
                output.textContent = extractErrorMessage(error, preview.dataset.error);
            }
        }
    });
    form.addEventListener('submit', async event => {
        if (!toggle.checked) return;
        event.preventDefault(); if (saved) return;
        const submit = form.querySelector('[type=submit]');
        let fb = form.querySelector('[data-initial-feedback]');
        if (!fb) { fb = document.createElement('p'); fb.dataset.initialFeedback = ''; fb.setAttribute('role', 'status'); form.append(fb); }
        try {
            const { skipped, data } = await request(form.action, {
                method: 'POST',
                body: new FormData(form),
                lockTarget: form,
                loadingButton: submit,
            });
            if (skipped) return;
            saved = true; fb.replaceChildren();
            const link = document.createElement('a'); link.href = data.show_url; link.textContent = data.product.internal_code;
            fb.append(link);
        } catch (error) {
            fb.textContent = extractErrorMessage(error, '—');
        }
    });
});

document.addEventListener('click', async event => {
    const link = event.target.closest('[data-quick-offer]');
    if (!link) return;
    event.preventDefault();
    const dialog = document.createElement('dialog');
    dialog.className = 'offer-editor-dialog';
    dialog.setAttribute('aria-label', link.textContent.trim());
    const close = document.createElement('button');
    close.type = 'button'; close.textContent = '×'; close.setAttribute('aria-label', link.dataset.close); close.className = 'offer-editor-close';
    dialog.append(close); document.body.append(dialog); dialog.showModal();
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { dialog.remove(); link.focus(); });
    try {
        const { data: html } = await request(link.href, { headers: { 'X-Offer-Partial': '1' }, expect: 'html' });
        const content = document.createElement('div');
        content.innerHTML = html;
        dialog.append(content);
        initialize(content.querySelector('[data-offer-form]'));
    } catch (error) {
        dialog.append(document.createTextNode(extractErrorMessage(error, link.dataset.error)));
    }
});
