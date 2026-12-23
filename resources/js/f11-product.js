document.querySelectorAll('[data-product-detail]').forEach((detail) => {
    const variants = [...detail.querySelectorAll('[data-detail-variant]')];
    const price = detail.querySelector('[data-detail-price]');
    const add = detail.querySelector('[data-add-to-cart]');
    const wish = detail.querySelector('[data-add-wishlist]');
    const status = detail.querySelector('[data-detail-status]');
    const mobilePrice = detail.querySelector('[data-mobile-price]');
    const mobileAdd = detail.querySelector('[data-mobile-add]');
    mobileAdd?.addEventListener('click', () => add?.click());
    variants.forEach((variant) => variant.addEventListener('click', () => {
        if (variant.disabled) return;
        const wsUnavailable = variant.dataset.wholesaleUnavailable === '1';
        const cur = detail.dataset.currency || '₪';
        const priceText = wsUnavailable ? (detail.dataset.wholesaleUnavailable || '—') : `${variant.dataset.price} ${cur}`;
        variants.forEach((item) => item.setAttribute('aria-pressed', String(item === variant)));
        price.querySelector('strong').textContent = priceText;
        const old = price.querySelector('del');
        if (old) { old.hidden = wsUnavailable || variant.dataset.discount !== '1'; old.textContent = `${variant.dataset.original} ${cur}`; }
        add.dataset.variantId = variant.dataset.id;
        add.disabled = wsUnavailable || variant.dataset.available !== '1';
        if (mobilePrice) mobilePrice.textContent = priceText;
        if (mobileAdd) mobileAdd.disabled = add.disabled;
        if (wish) wish.dataset.variantId = variant.dataset.id;
        status.textContent = wsUnavailable ? (detail.dataset.wholesaleUnavailable || '') : '';
    }));
});

document.querySelectorAll('[data-detail-tabs]').forEach((group) => {
    const tabs = [...group.querySelectorAll('[data-detail-tab]')];
    const panels = [...group.querySelectorAll('[data-detail-panel]')];
    const activate = (tab, focus = false) => {
        tabs.forEach((item) => { item.setAttribute('aria-selected', String(item === tab)); item.tabIndex = item === tab ? 0 : -1; });
        panels.forEach((panel) => { panel.hidden = panel.dataset.detailPanel !== tab.dataset.detailTab; });
        if (focus) tab.focus();
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab));
        tab.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
            event.preventDefault();
            activate(tabs[(index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length], true);
        });
    });
    if (tabs.length) activate(tabs[0]);
});

document.querySelectorAll('[data-related-url]').forEach((section) => {
    const button = section.querySelector('[data-related-more]');
    button?.addEventListener('click', async () => {
        if (button.disabled) return;
        button.disabled = true;
        try {
            const url = new URL(section.dataset.relatedUrl);
            url.searchParams.set('offset', button.dataset.offset);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error('related products failed');
            const data = await response.json();
            section.querySelector('[data-related-grid]').insertAdjacentHTML('beforeend', data.html);
            document.dispatchEvent(new Event('storefront:updated'));
            button.dataset.offset = data.next_offset;
            button.hidden = !data.has_more;
        } catch { /* Keep the current products; the visitor can retry. */ }
        finally { button.disabled = false; }
    });
});
