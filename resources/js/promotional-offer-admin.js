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
        const isBundle = type === 'fixed_price_bundle';

        toggleSection(qualifyingSection, isQuantity || isGift);
        toggleSection(quantitySection, isQuantity);
        toggleSection(giftSection, isGift);
        toggleSection(bundleSection, isBundle);

        syncTargetPanels('qualifying', qualifyingScopeSelect?.value || 'all', isQuantity || isGift);

        const specificGift = isGift && (giftSourceSelect?.value === 'specific_targets');
        if (giftScopeWrap) giftScopeWrap.hidden = !specificGift;
        if (giftTargetsWrap) giftTargetsWrap.hidden = !specificGift;
        if (giftScopeSelect) giftScopeSelect.disabled = !specificGift;
        syncTargetPanels('gift', giftScopeSelect?.value || 'products', specificGift);

        promoForm.querySelectorAll('[data-bundle-row]').forEach(syncBundleRow);
        renderClientPreview();
    };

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
