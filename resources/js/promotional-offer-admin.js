document.querySelectorAll('form[data-confirm-message]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        if (form.dataset.bwConfirmed === '1') {
            return;
        }
        const message = form.dataset.confirmMessage;
        if (!message) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        const ok = window.bwAlerts ? await window.bwAlerts.confirm(message, event.submitter || form) : window.confirm(message);
        if (ok) {
            form.dataset.bwConfirmed = '1';
            form.submit();
        }
    }, true);
});

const promoForm = document.querySelector('[data-promo-offer-form]');
if (promoForm) {
    const typeSelect = promoForm.querySelector('[data-promo-type]');
    const qualifyingSection = promoForm.querySelector('[data-promo-section="qualifying"]');
    const quantitySection = promoForm.querySelector('[data-promo-section="quantity_fixed_price"]');
    const giftSection = promoForm.querySelector('[data-promo-section="buy_x_get_y_gift"]');
    const bundleSection = promoForm.querySelector('[data-promo-section="fixed_price_bundle"]');

    const qualifyingScopeSelect = promoForm.querySelector('[data-promo-scope="qualifying"]');
    const giftSourceSelect = promoForm.querySelector('[data-promo-gift-source]');
    const giftScopeSelect = promoForm.querySelector('[data-promo-scope="gift"]');
    const giftScopeWrap = promoForm.querySelector('[data-promo-gift-scope-wrap]');
    const giftTargetsWrap = promoForm.querySelector('[data-promo-gift-targets-wrap]');

    const previewBox = promoForm.querySelector('[data-promo-preview-box]');
    const previewTrigger = promoForm.querySelector('[data-promo-preview-trigger]');

    const audienceSelect = promoForm.querySelector('[data-promo-audience]');
    const bothOption = promoForm.querySelector('[data-promo-both-option]');
    const targetingSelect = promoForm.querySelector('[data-promo-targeting-mode]');
    const targetingWrap = promoForm.querySelector('[data-promo-targeting-wrap]');
    const merchantPicker = promoForm.querySelector('[data-promo-merchants-picker]');
    const merchantSearchInput = promoForm.querySelector('[data-promo-merchant-search]');
    const merchantSelectedList = promoForm.querySelector('[data-promo-merchant-selected]');
    const merchantResultsList = promoForm.querySelector('[data-promo-merchant-results]');
    const limitExceptionWrap = promoForm.querySelector('[data-promo-limit-exception-wrap]');
    const limitExceptionCheck = promoForm.querySelector('[data-promo-limit-exception]');
    const exceptionMaxWrap = promoForm.querySelector('[data-promo-exception-max-wrap]');

    const toggleSection = (section, visible) => {
        if (!section) return;
        section.hidden = !visible;
        section.querySelectorAll('input, select, textarea, button').forEach((el) => {
            if (el.matches('[data-bundle-target-select]')) {
                return;
            }
            el.disabled = !visible;
        });
    };

    const syncTargetPanels = (role, scope, enabled) => {
        promoForm.querySelectorAll(`[data-promo-target-panel^="${role}:"]`).forEach((panel) => {
            const panelScope = panel.dataset.promoTargetPanel.split(':')[1];
            const show = enabled && panelScope === scope;
            panel.hidden = !show;
            panel.querySelectorAll('input').forEach((input) => {
                input.disabled = !show;
            });
        });
    };

    const syncBundleRow = (row) => {
        const typeEl = row.querySelector('[data-bundle-item-type]');
        const activeType = typeEl?.value || 'product';
        const sectionActive = !bundleSection?.hidden;
        row.querySelectorAll('[data-bundle-target-select]').forEach((select) => {
            const match = select.dataset.bundleTargetSelect === activeType;
            select.hidden = !match;
            select.disabled = !(sectionActive && match);
        });
    };

    const syncAll = () => {
        const type = typeSelect?.value || 'quantity_fixed_price';
        const isQuantity = type === 'quantity_fixed_price';
        const isGift = type === 'buy_x_get_y_gift';
        const isSpend = type === 'spend_threshold_gift';
        const isBundle = type === 'fixed_price_bundle';

        if (bothOption) {
            bothOption.disabled = !isSpend;
            bothOption.hidden = !isSpend;
            if (!isSpend && audienceSelect?.value === 'both') {
                audienceSelect.value = 'retail';
            }
        }

        const audience = audienceSelect?.value || 'retail';
        const isWholesale = audience === 'wholesale';
        const isRetail = audience === 'retail';

        if (targetingWrap) targetingWrap.hidden = !isWholesale;
        if (targetingSelect) {
            targetingSelect.disabled = !isWholesale;
            if (!isWholesale) targetingSelect.value = 'audience';
        }
        const isPrivateMerchants = isWholesale && targetingSelect?.value === 'specific_merchants';
        if (merchantPicker) merchantPicker.hidden = !isPrivateMerchants;

        if (limitExceptionWrap) limitExceptionWrap.hidden = !(isRetail && !isPrivateMerchants);
        if (exceptionMaxWrap) exceptionMaxWrap.hidden = !(isRetail && limitExceptionCheck?.checked);

        toggleSection(qualifyingSection, isQuantity || isGift);
        toggleSection(quantitySection, isQuantity);
        toggleSection(giftSection, isGift || isSpend);
        toggleSection(bundleSection, isBundle);

        giftSection?.querySelectorAll('[data-promo-spend-only]').forEach((el) => {
            el.hidden = !isSpend;
            el.querySelectorAll('input, select').forEach((inp) => { inp.disabled = !isSpend; });
        });
        giftSection?.querySelectorAll('[data-promo-buy-x-only]').forEach((el) => {
            el.hidden = !isGift;
            el.querySelectorAll('input, select').forEach((inp) => { inp.disabled = !isGift; });
        });
        giftSection?.querySelectorAll('[data-promo-spend-both-ceilings]').forEach((el) => {
            const showBoth = isSpend && audience === 'both';
            el.hidden = !showBoth;
            el.querySelectorAll('input').forEach((inp) => { inp.disabled = !showBoth; });
        });

        syncTargetPanels('qualifying', qualifyingScopeSelect?.value || 'all', isQuantity || isGift);

        const specificGift = isSpend || (isGift && (giftSourceSelect?.value === 'specific_targets'));
        if (giftScopeWrap) giftScopeWrap.hidden = !specificGift;
        if (giftTargetsWrap) giftTargetsWrap.hidden = !specificGift;
        if (giftScopeSelect) giftScopeSelect.disabled = !specificGift;
        syncTargetPanels('gift', giftScopeSelect?.value || 'products', specificGift);

        promoForm.querySelectorAll('[data-bundle-row]').forEach(syncBundleRow);
        renderClientPreview();
    };

    if (merchantSearchInput && merchantPicker) {
        let timer = null;
        let controller = null;
        merchantSearchInput.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                if (controller) controller.abort();
                controller = new AbortController();
                const url = new URL(merchantPicker.dataset.merchantsUrl, window.location.origin);
                url.searchParams.set('q', merchantSearchInput.value.trim());
                try {
                    const res = await fetch(url.toString(), { headers: { Accept: 'application/json' }, signal: controller.signal });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (!merchantResultsList) return;
                    const selectedIds = new Set(Array.from(merchantSelectedList?.querySelectorAll('input:checked') || []).map((i) => i.value));
                    merchantResultsList.innerHTML = '';
                    for (const item of (data.items || [])) {
                        if (selectedIds.has(String(item.id))) continue;
                        const lbl = document.createElement('label');
                        const cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.name = 'targeted_merchant_ids[]';
                        cb.value = String(item.id);
                        cb.addEventListener('change', () => {
                            if (cb.checked && merchantSelectedList) merchantSelectedList.appendChild(lbl);
                        });
                        const span = document.createElement('span');
                        span.textContent = item.label;
                        lbl.append(cb, span);
                        merchantResultsList.appendChild(lbl);
                    }
                } catch {}
            }, 250);
        });
    }

    audienceSelect?.addEventListener('change', syncAll);
    targetingSelect?.addEventListener('change', syncAll);
    limitExceptionCheck?.addEventListener('change', syncAll);

    const selectedText = (select) => select?.selectedOptions?.[0]?.textContent?.trim() || '';

    const renderClientPreview = () => {
        if (!previewBox) return;
        const type = typeSelect?.value || 'quantity_fixed_price';
        const audienceText = selectedText(promoForm.querySelector('[data-promo-audience]'));
        const typeText = selectedText(typeSelect);
        const lines = [];

        if (audienceText) lines.push(audienceText);
        if (type === 'quantity_fixed_price') {
            const qty = promoForm.querySelector('input[name="required_quantity"]')?.value || '?';
            const price = promoForm.querySelector('input[name="fixed_total_price"]')?.value || '?';
            lines.push(`${typeText}: ${qty} -> ${price} ₪`);
        } else if (type === 'buy_x_get_y_gift') {
            const buy = promoForm.querySelector('input[name="buy_quantity"]')?.value || '?';
            const gift = promoForm.querySelector('input[name="gift_quantity"]')?.value || '?';
            lines.push(`${typeText}: ${buy} + ${gift}`);
        } else if (type === 'fixed_price_bundle') {
            const price = promoForm.querySelector('input[name="bundle_price"]')?.value || '?';
            const rowsCount = promoForm.querySelectorAll('[data-bundle-row]').length;
            lines.push(`${typeText}: ${price} ₪ (${rowsCount})`);
        }

        const ul = document.createElement('ul');
        lines.forEach((text) => {
            const li = document.createElement('li');
            li.textContent = text;
            ul.append(li);
        });
        previewBox.replaceChildren(ul);
    };

    const bindBundleRow = (row) => {
        row.querySelector('[data-bundle-item-type]')?.addEventListener('change', () => {
            syncBundleRow(row);
            renderClientPreview();
        });
        row.querySelector('[data-bundle-remove]')?.addEventListener('click', () => {
            const rows = promoForm.querySelectorAll('[data-bundle-row]');
            if (rows.length > 1) {
                row.remove();
                renderClientPreview();
            }
        });
    };

    let nextBundleIndex = promoForm.querySelectorAll('[data-bundle-row]').length;
    promoForm.querySelectorAll('[data-bundle-row]').forEach(bindBundleRow);

    promoForm.querySelector('[data-bundle-add]')?.addEventListener('click', () => {
        const tpl = promoForm.querySelector('[data-bundle-row-template]');
        const container = promoForm.querySelector('[data-bundle-rows]');
        if (!tpl || !container) return;
        const html = tpl.innerHTML.replaceAll('__INDEX__', String(nextBundleIndex++));
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        const row = wrapper.firstElementChild;
        if (row) {
            container.append(row);
            bindBundleRow(row);
            syncBundleRow(row);
            renderClientPreview();
        }
    });

    promoForm.querySelectorAll('[data-promo-list-filter]').forEach((input) => {
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            const panel = input.closest('[data-promo-target-panel]');
            panel?.querySelectorAll('[data-filter-item]').forEach((item) => {
                const text = item.textContent?.toLowerCase() || '';
                item.hidden = q !== '' && !text.includes(q);
            });
        });
    });

    previewTrigger?.addEventListener('click', async () => {
        const url = promoForm.dataset.previewUrl;
        if (!url || !previewBox) return;

        const formData = new FormData(promoForm);
        formData.delete('_method');

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: formData,
            });
            const data = await response.json();
            if (!response.ok) {
                const container = document.createElement('div');
                container.className = 'admin-alert admin-alert-error';
                const strong = document.createElement('strong');
                strong.textContent = promoForm.dataset.previewError || '';
                container.append(strong);
                if (data.errors) {
                    const ul = document.createElement('ul');
                    Object.values(data.errors).flat().forEach((msg) => {
                        const li = document.createElement('li');
                        li.textContent = String(msg);
                        ul.append(li);
                    });
                    container.append(ul);
                }
                previewBox.replaceChildren(container);
                return;
            }

            const wrapper = document.createElement('div');
            const heading = document.createElement('p');
            const strong = document.createElement('strong');
            strong.textContent = data.summary?.headline || '';
            heading.append(strong);
            wrapper.append(heading);

            const ul = document.createElement('ul');
            (data.summary?.bullets || []).forEach((line) => {
                const li = document.createElement('li');
                li.textContent = String(line);
                ul.append(li);
            });
            wrapper.append(ul);
            previewBox.replaceChildren(wrapper);
        } catch {
            previewBox.textContent = promoForm.dataset.previewError || '';
        }
    });

    typeSelect?.addEventListener('change', syncAll);
    qualifyingScopeSelect?.addEventListener('change', syncAll);
    giftSourceSelect?.addEventListener('change', syncAll);
    giftScopeSelect?.addEventListener('change', syncAll);
    promoForm.addEventListener('input', renderClientPreview);
    promoForm.addEventListener('change', renderClientPreview);

    syncAll();
}
