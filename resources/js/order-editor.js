const formatMoney = (agorot) => (Number(agorot || 0) / 100).toFixed(2);
const escapeHtml = (value) => {
    const el = document.createElement('div');
    el.textContent = String(value ?? '');
    return el.innerHTML;
};

document.querySelectorAll('[data-order-editor]').forEach((root) => {
    const toggleBtn = document.querySelector('[data-order-editor-toggle]');
    const closeBtn = root.querySelector('[data-oe-close]');
    const panel = root;
    const statusBox = root.querySelector('[data-oe-status]');
    const unsavedBox = root.querySelector('[data-oe-unsaved]');
    const confirmDiscardBtn = root.querySelector('[data-oe-discard-confirm]');
    const cancelDiscardBtn = root.querySelector('[data-oe-discard-cancel]');
    const linesBody = root.querySelector('[data-oe-lines]');
    const giftsBody = root.querySelector('[data-oe-gifts]');
    const searchInput = root.querySelector('[data-oe-search-q]');
    const searchBtn = root.querySelector('[data-oe-search-btn]');
    const searchResults = root.querySelector('[data-oe-search-results]');
    const loadMoreBtn = root.querySelector('[data-oe-search-more]');
    const previewBtn = root.querySelector('[data-oe-preview-btn]');
    const saveBtn = root.querySelector('[data-oe-save-btn]');
    const previewContainer = root.querySelector('[data-oe-preview]');
    const reasonInput = root.querySelector('[data-oe-reason]');
    const internalNoteInput = root.querySelector('[data-oe-internal-note]');
    const manualDiscountInput = root.querySelector('[data-oe-manual-discount]');
    const manualDiscountReasonInput = root.querySelector('[data-oe-manual-discount-reason]');
    const removeCouponCheckbox = root.querySelector('[data-oe-remove-coupon]');
    const deliveryFeeInput = root.querySelector('[data-oe-delivery-fee]');
    const deliveryFeeReasonInput = root.querySelector('[data-oe-delivery-fee-reason]');
    const resetDeliveryCheckbox = root.querySelector('[data-oe-reset-delivery]');

    const csrfToken = root.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const labels = JSON.parse(root.dataset.labels || '{}');
    const canOverridePrice = root.dataset.canOverridePrice === '1';
    const canEditLines = root.dataset.canEditLines === '1';
    const canManageGifts = root.dataset.canManageGifts === '1';

    let state = {
        version: Number(root.dataset.version || 1),
        lines: JSON.parse(root.dataset.initialLines || '[]'),
        gifts: JSON.parse(root.dataset.initialGifts || '[]'),
        giftActions: [],
        dirty: false,
        saving: false,
        previewSeq: 0,
        searchPage: 1,
        searchQuery: '',
        idempotencyKey: crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`,
    };

    const setStatus = (message, type = 'error') => {
        if (!statusBox) return;
        statusBox.textContent = message;
        statusBox.className = `admin-alert admin-alert-${type}`;
        statusBox.hidden = !message;
    };

    const markDirty = () => {
        state.dirty = true;
        if (unsavedBox) unsavedBox.hidden = true;
    };

    const renderLines = () => {
        if (!linesBody) return;
        linesBody.replaceChildren();
        state.lines.forEach((line, idx) => {
            const tr = document.createElement('tr');
            tr.dataset.variantId = String(line.variant_id);

            const tdName = document.createElement('td');
            const bdi = document.createElement('bdi');
            bdi.dir = 'auto';
            bdi.textContent = `${line.product_name} · ${line.variant_name}`;
            const skuSmall = document.createElement('small');
            skuSmall.className = 'admin-optional';
            skuSmall.textContent = ` (${line.sku})`;
            tdName.append(bdi, skuSmall);

            const tdQty = document.createElement('td');
            const qtyInput = document.createElement('input');
            qtyInput.type = 'number';
            qtyInput.min = '1';
            qtyInput.max = '1000';
            qtyInput.value = String(line.quantity);
            qtyInput.disabled = !canEditLines;
            qtyInput.setAttribute('aria-label', `${line.product_name} ${labels.qty || 'Qty'}`);
            qtyInput.addEventListener('change', () => {
                line.quantity = Math.max(1, parseInt(qtyInput.value || '1', 10));
                qtyInput.value = String(line.quantity);
                markDirty();
            });
            tdQty.append(qtyInput);

            const tdMode = document.createElement('td');
            const modeSelect = document.createElement('select');
            modeSelect.setAttribute('aria-label', labels.priceMode || 'Price mode');
            [
                ['keep_historical', labels.priceKeep || 'Historical'],
                ['use_current', labels.priceCurrent || 'Current'],
                ...(canOverridePrice ? [['manual', labels.priceManual || 'Manual']] : []),
            ].forEach(([val, txt]) => {
                const opt = document.createElement('option');
                opt.value = val;
                opt.textContent = txt;
                opt.selected = line.price_mode === val;
                modeSelect.append(opt);
            });
            tdMode.append(modeSelect);

            const tdPrice = document.createElement('td');
            const priceInput = document.createElement('input');
            priceInput.type = 'number';
            priceInput.step = '0.01';
            priceInput.min = '0.01';
            priceInput.value = line.manual_price ?? formatMoney(line.unit_price_agorot);
            priceInput.disabled = !canOverridePrice || line.price_mode !== 'manual';
            priceInput.setAttribute('aria-label', labels.manualPrice || 'Manual price');
            priceInput.addEventListener('input', () => {
                line.manual_price = priceInput.value;
                markDirty();
            });

            const priceReasonInput = document.createElement('input');
            priceReasonInput.type = 'text';
            priceReasonInput.maxLength = 255;
            priceReasonInput.placeholder = labels.manualPriceReason || 'Reason';
            priceReasonInput.value = line.manual_price_reason || '';
            priceReasonInput.hidden = line.price_mode !== 'manual';
            priceReasonInput.addEventListener('input', () => {
                line.manual_price_reason = priceReasonInput.value;
                markDirty();
            });

            modeSelect.addEventListener('change', () => {
                line.price_mode = modeSelect.value;
                const isManual = line.price_mode === 'manual';
                priceInput.disabled = !canOverridePrice || !isManual;
                priceReasonInput.hidden = !isManual;
                if (isManual && !line.manual_price) {
                    line.manual_price = formatMoney(line.unit_price_agorot);
                    priceInput.value = line.manual_price;
                }
                markDirty();
            });
            tdPrice.append(priceInput, priceReasonInput);

            const tdAct = document.createElement('td');
            if (canEditLines && state.lines.length > 1) {
                const rmBtn = document.createElement('button');
                rmBtn.type = 'button';
                rmBtn.className = 'admin-button-secondary';
                rmBtn.textContent = labels.remove || 'Remove';
                rmBtn.addEventListener('click', () => {
                    state.lines.splice(idx, 1);
                    markDirty();
                    renderLines();
                });
                tdAct.append(rmBtn);
            }

            tr.append(tdName, tdQty, tdMode, tdPrice, tdAct);
            linesBody.append(tr);
        });
    };

    const renderGifts = () => {
        if (!giftsBody) return;
        giftsBody.replaceChildren();
        state.gifts.forEach((gift) => {
            const row = document.createElement('div');
            row.className = 'oe-gift-row';
            const title = document.createElement('span');
            title.textContent = `${gift.product_name} (${gift.variant_name}) × ${gift.quantity}`;
            row.append(title);

            if (canManageGifts) {
                const sel = document.createElement('select');
                [
                    ['', '—'],
                    ['remove', labels.removeGift || 'Remove gift'],
                    ['retain_exception', labels.retainGift || 'Retain as exception'],
                ].forEach(([val, txt]) => {
                    const opt = document.createElement('option');
                    opt.value = val;
                    opt.textContent = txt;
                    sel.append(opt);
                });

                const reason = document.createElement('input');
                reason.type = 'text';
                reason.placeholder = labels.giftReason || 'Gift reason';
                reason.hidden = true;

                const syncGiftAction = () => {
                    state.giftActions = state.giftActions.filter((a) => a.gift_item_id !== gift.id);
                    if (sel.value) {
                        state.giftActions.push({
                            action: sel.value,
                            gift_item_id: gift.id,
                            reason: reason.value,
                        });
                    }
                    markDirty();
                };

                sel.addEventListener('change', () => {
                    reason.hidden = !sel.value;
                    syncGiftAction();
                });
                reason.addEventListener('input', syncGiftAction);
                row.append(sel, reason);
            }
            giftsBody.append(row);
        });
    };

    const collectPayload = () => ({
        version: state.version,
        idempotency_key: state.idempotencyKey,
        reason: reasonInput?.value || '',
        internal_note: internalNoteInput?.value || '',
        lines: state.lines.map((l) => ({
            variant_id: l.variant_id,
            quantity: l.quantity,
            price_mode: l.price_mode || 'keep_historical',
            manual_price: l.price_mode === 'manual' ? String(l.manual_price || '') : null,
            manual_price_reason: l.price_mode === 'manual' ? String(l.manual_price_reason || '') : null,
        })),
        manual_discount: manualDiscountInput && manualDiscountInput.value !== '' ? manualDiscountInput.value : null,
        manual_discount_reason: manualDiscountReasonInput?.value || '',
        remove_coupon: Boolean(removeCouponCheckbox?.checked),
        delivery_fee: deliveryFeeInput && deliveryFeeInput.value !== '' ? deliveryFeeInput.value : null,
        delivery_fee_override_reason: deliveryFeeReasonInput?.value || '',
        reset_delivery_fee: Boolean(resetDeliveryCheckbox?.checked),
        gift_actions: state.giftActions,
    });

    const renderPreview = (preview) => {
        if (!previewContainer) return;
        previewContainer.hidden = false;
        const diff = Number(preview.financial_diff_agorot || 0);
        const diffSign = diff > 0 ? '+' : (diff < 0 ? '-' : '');
        const diffFormatted = `${diffSign}${formatMoney(Math.abs(diff))} ₪`;

        const badgeFor = (status) => {
            const map = {
                added: '+ ' + (labels.status_added || 'Added'),
                removed: '− ' + (labels.status_removed || 'Removed'),
                price_increased: '↑ ' + (labels.status_price_increased || 'Price increased'),
                price_decreased: '↓ ' + (labels.status_price_decreased || 'Price decreased'),
                qty_changed: '⇄ ' + (labels.status_qty_changed || 'Qty changed'),
                unchanged: '= ' + (labels.status_unchanged || 'Unchanged'),
                gift_added: '+ ' + (labels.status_gift_added || 'Gift added'),
                gift_removed: '− ' + (labels.status_gift_removed || 'Gift removed'),
                gift_exception: '! ' + (labels.status_gift_exception || 'Gift exception'),
            };
            return map[status] || status;
        };

        const wrapper = document.createElement('div');
        wrapper.className = 'oe-preview-box';

        if (Array.isArray(preview.warnings) && preview.warnings.length > 0) {
            preview.warnings.forEach((w) => {
                const warn = document.createElement('p');
                warn.className = 'admin-alert admin-alert-warning';
                warn.setAttribute('role', 'alert');
                warn.textContent = w;
                wrapper.append(warn);
            });
        }

        const summary = document.createElement('div');
        summary.className = 'oe-summary-grid';
        summary.innerHTML = `
            <div><strong>${escapeHtml(labels.before || 'Before')}:</strong> <bdi dir="ltr">${escapeHtml(formatMoney(preview.before.final_total_agorot))} ₪</bdi></div>
            <div><strong>${escapeHtml(labels.after || 'After')}:</strong> <bdi dir="ltr">${escapeHtml(formatMoney(preview.after.final_total_agorot))} ₪</bdi></div>
            <div><strong>${escapeHtml(labels.diff || 'Difference')}:</strong> <bdi dir="ltr">${escapeHtml(diffFormatted)}</bdi></div>
            <div><strong>${escapeHtml(labels.paid || 'Paid')}:</strong> <bdi dir="ltr">${escapeHtml(formatMoney(preview.after.paid_amount_agorot))} ₪</bdi></div>
            <div><strong>${escapeHtml(labels.outstanding || 'Outstanding')}:</strong> <bdi dir="ltr">${escapeHtml(formatMoney(preview.after.outstanding_agorot))} ₪</bdi></div>
            ${preview.after.excess_agorot > 0 ? `<div><strong>${escapeHtml(labels.excess || 'Excess')}:</strong> <bdi dir="ltr">${escapeHtml(formatMoney(preview.after.excess_agorot))} ₪</bdi></div>` : ''}
        `;
        wrapper.append(summary);

        const table = document.createElement('table');
        table.className = 'oe-diff-table';
        const thead = document.createElement('thead');
        thead.innerHTML = `<tr>
            <th>${escapeHtml(labels.item || 'Item')}</th>
            <th>${escapeHtml(labels.change || 'Change')}</th>
            <th>${escapeHtml(labels.before || 'Before')}</th>
            <th>${escapeHtml(labels.after || 'After')}</th>
            <th>${escapeHtml(labels.stockDelta || 'Stock')}</th>
        </tr>`;
        table.append(thead);

        const tbody = document.createElement('tbody');
        (preview.line_diffs || []).forEach((d) => {
            const tr = document.createElement('tr');
            tr.className = `oe-diff-row is-${escapeHtml(d.status)}`;
            const stockText = d.stock_delta === 0 ? '0' : (d.stock_delta > 0 ? `+${d.stock_delta}` : String(d.stock_delta));
            tr.innerHTML = `
                <td><bdi dir="auto">${escapeHtml(d.product_name)} · ${escapeHtml(d.variant_name)}</bdi></td>
                <td><span class="oe-diff-badge is-${escapeHtml(d.status)}">${escapeHtml(badgeFor(d.status))}</span></td>
                <td><bdi dir="ltr">${escapeHtml(d.old_qty)} × ${escapeHtml(formatMoney(d.old_unit_agorot))} = ${escapeHtml(formatMoney(d.old_total_agorot))} ₪</bdi></td>
                <td><bdi dir="ltr">${escapeHtml(d.new_qty)} × ${escapeHtml(formatMoney(d.new_unit_agorot))} = ${escapeHtml(formatMoney(d.new_total_agorot))} ₪</bdi></td>
                <td><bdi dir="ltr">${escapeHtml(stockText)}</bdi></td>
            `;
            tbody.append(tr);
        });
        table.append(tbody);
        wrapper.append(table);

        previewContainer.replaceChildren(wrapper);
    };

    const runPreview = async () => {
        const seq = ++state.previewSeq;
        setStatus('');
        if (previewBtn) {
            previewBtn.disabled = true;
            previewBtn.classList.add('is-pending');
            previewBtn.setAttribute('aria-busy', 'true');
        }
        try {
            const res = await fetch(root.dataset.previewUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify(collectPayload()),
            });
            if (seq !== state.previewSeq) return;
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const firstErr = Object.values(data.errors || {}).flat()[0] || data.message || 'Error';
                setStatus(firstErr, 'error');
                return;
            }
            renderPreview(data.preview);
        } catch {
            if (seq === state.previewSeq) setStatus(labels.networkError || 'Network error', 'error');
        } finally {
            if (seq === state.previewSeq && previewBtn) {
                previewBtn.disabled = false;
                previewBtn.classList.remove('is-pending');
                previewBtn.removeAttribute('aria-busy');
            }
        }
    };

    const runSearch = async (append = false) => {
        if (!root.dataset.searchUrl || !searchResults) return;
        const url = new URL(root.dataset.searchUrl, window.location.origin);
        url.searchParams.set('q', state.searchQuery);
        url.searchParams.set('page', String(state.searchPage));

        const res = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = await res.json();
        if (!append) searchResults.replaceChildren();

        (data.items || []).forEach((prod) => {
            (prod.variants || []).forEach((v) => {
                const item = document.createElement('div');
                item.className = 'oe-search-item';
                const info = document.createElement('span');
                info.textContent = `${prod.name} · ${v.label} (${v.sku}) — ${v.unit_price_formatted} ₪ | ${labels.stock || 'Stock'}: ${v.stock_quantity}`;
                const addBtn = document.createElement('button');
                addBtn.type = 'button';
                addBtn.textContent = labels.addToOrder || 'Add';
                addBtn.disabled = v.stock_quantity <= 0;
                addBtn.addEventListener('click', () => {
                    const existing = state.lines.find((l) => l.variant_id === v.variant_id);
                    if (existing) {
                        existing.quantity += 1;
                    } else {
                        state.lines.push({
                            variant_id: v.variant_id,
                            product_name: prod.name,
                            variant_name: v.label,
                            sku: v.sku,
                            quantity: 1,
                            price_mode: 'use_current',
                            unit_price_agorot: v.unit_price_agorot,
                            manual_price: null,
                            manual_price_reason: '',
                        });
                    }
                    markDirty();
                    renderLines();
                });
                item.append(info, addBtn);
                searchResults.append(item);
            });
        });

        if (loadMoreBtn) loadMoreBtn.hidden = !data.has_more;
    };

    toggleBtn?.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        toggleBtn.setAttribute('aria-expanded', String(!panel.hidden));
        if (!panel.hidden && searchResults && searchResults.children.length === 0 && canEditLines) {
            runSearch(false);
        }
    });

    closeBtn?.addEventListener('click', () => {
        if (state.dirty && unsavedBox) {
            unsavedBox.hidden = false;
            return;
        }
        panel.hidden = true;
        toggleBtn?.setAttribute('aria-expanded', 'false');
    });

    confirmDiscardBtn?.addEventListener('click', () => {
        state.dirty = false;
        if (unsavedBox) unsavedBox.hidden = true;
        panel.hidden = true;
        toggleBtn?.setAttribute('aria-expanded', 'false');
    });
    cancelDiscardBtn?.addEventListener('click', () => {
        if (unsavedBox) unsavedBox.hidden = true;
    });

    let searchTimer;
    searchInput?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.searchQuery = searchInput.value.trim();
            state.searchPage = 1;
            runSearch(false);
        }, 300);
    });
    searchBtn?.addEventListener('click', () => {
        state.searchQuery = searchInput?.value.trim() || '';
        state.searchPage = 1;
        runSearch(false);
    });
    loadMoreBtn?.addEventListener('click', () => {
        state.searchPage += 1;
        runSearch(true);
    });

    [reasonInput, internalNoteInput, manualDiscountInput, manualDiscountReasonInput, removeCouponCheckbox, deliveryFeeInput, deliveryFeeReasonInput, resetDeliveryCheckbox]
        .filter(Boolean)
        .forEach((el) => el.addEventListener('input', markDirty));

    previewBtn?.addEventListener('click', runPreview);

    saveBtn?.addEventListener('click', async () => {
        if (state.saving) return;
        state.saving = true;
        setStatus('');
        saveBtn.disabled = true;
        saveBtn.classList.add('is-pending');
        saveBtn.setAttribute('aria-busy', 'true');

        try {
            const res = await fetch(root.dataset.applyUrl, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify(collectPayload()),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const firstErr = Object.values(data.errors || {}).flat()[0] || data.message || 'Error';
                setStatus(firstErr, 'error');
                return;
            }

            state.version = Number(data.order.version);
            state.dirty = false;
            state.idempotencyKey = crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`;

            const totalTarget = document.querySelector('[data-admin-order-total]');
            if (totalTarget) totalTarget.textContent = `${data.order.final_total_formatted} ILS`;
            const verTarget = document.querySelector('[data-admin-order-version]');
            if (verTarget) verTarget.textContent = `(v${data.order.version})`;

            if (data.preview) renderPreview(data.preview);
            setStatus(data.message || 'Saved', 'success');
        } catch {
            setStatus(labels.networkError || 'Network error', 'error');
        } finally {
            state.saving = false;
            saveBtn.disabled = false;
            saveBtn.classList.remove('is-pending');
            saveBtn.removeAttribute('aria-busy');
        }
    });

    renderLines();
    renderGifts();
});

document.querySelectorAll('[data-oe-history-root]').forEach((box) => {
    const btn = box.querySelector('[data-oe-load-history]');
    const list = box.querySelector('[data-oe-history-list]');
    btn?.addEventListener('click', async () => {
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch(box.dataset.versionsUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const data = await res.json();
            if (!list) return;
            list.replaceChildren();
            if (!data.versions || data.versions.length === 0) {
                const empty = document.createElement('p');
                empty.textContent = box.dataset.emptyText || 'No edits';
                list.append(empty);
                return;
            }
            data.versions.forEach((v) => {
                const card = document.createElement('article');
                card.className = 'oe-history-card';
                const diffSign = v.financial_diff_agorot > 0 ? '+' : (v.financial_diff_agorot < 0 ? '-' : '');
                card.innerHTML = `
                    <h4>v${escapeHtml(v.version_number)} — ${escapeHtml(v.actor_name)} (${escapeHtml(v.created_at)})</h4>
                    <p>${escapeHtml(v.reason)}</p>
                    <p><bdi dir="ltr">${escapeHtml(formatMoney(v.previous_total_agorot))} ₪ → ${escapeHtml(formatMoney(v.new_total_agorot))} ₪ (${escapeHtml(diffSign)}${escapeHtml(formatMoney(Math.abs(v.financial_diff_agorot)))} ₪)</bdi></p>
                `;
                list.append(card);
            });
        } finally {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
        }
    });
});
