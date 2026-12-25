document.querySelectorAll('[data-offer-interactive]').forEach((box) => {
    let config = {};
    try {
        config = JSON.parse(box.dataset.offerInteractive || '{}');
    } catch {
        return;
    }
    const msg = box.querySelector('[data-offer-progress-msg]');
    const cart = () => window.bwCart?.cartState?.() ?? { lines: [] };

    const render = () => {
        if (!msg) return;
        const state = cart();
        if (config.offer_type === 'fixed_price_bundle') {
            const rows = config.bundle_builder || [];
            const ok = rows.length > 0 && rows.every((row) => {
                const have = state.lines
                    .filter((l) => row.options.some((o) => o.variant_id === l.variant_id))
                    .reduce((s, l) => s + l.quantity, 0);
                return have >= row.quantity;
            });
            msg.textContent = ok ? box.dataset.bundleReadyText : box.dataset.bundleMissingText;
            return;
        }
        const required = Number(config.required_quantity || 0);
        let current = 0;
        if (config.qualifying_all) {
            current = state.lines.reduce((s, l) => s + l.quantity, 0);
        } else {
            const ids = new Set(config.qualifying_variant_ids || []);
            current = state.lines.filter((l) => ids.has(l.variant_id)).reduce((s, l) => s + l.quantity, 0);
        }
        if (required > 0 && current >= required) {
            msg.textContent = box.dataset.readyText;
        } else {
            msg.textContent = (box.dataset.needMoreTemplate || '')
                .replace('__CUR__', String(current))
                .replace('__REQ__', String(required))
                .replace('__REM__', String(Math.max(0, required - current)));
        }
    };

    box.querySelector('[data-bundle-add-btn]')?.addEventListener('click', () => {
        const picks = [...box.querySelectorAll('[data-bundle-variant-pick]')];
        let allOk = true;
        picks.forEach((select) => {
            const opt = select.selectedOptions[0];
            if (!opt) return;
            const qty = Number(select.dataset.qty || 1);
            const ok = window.bwCart.addLine(Number(opt.value), Number(opt.dataset.productId), qty, Number(opt.dataset.max || 99));
            if (!ok) allOk = false;
        });
        if (msg) msg.textContent = allOk ? box.dataset.bundleAddedText : box.dataset.limitErrorText;
        if (allOk) render();
    });

    box.querySelector('[data-offer-gift-save]')?.addEventListener('click', () => {
        const select = box.querySelector('[data-offer-gift-select]');
        if (!select) return;
        window.bwCart.setGiftSelection(Number(config.offer_id), Number(select.value), Number(config.gift_quantity || 1));
        const saved = box.querySelector('[data-offer-gift-saved]');
        if (saved) saved.hidden = false;
    });

    window.addEventListener('bw-cart-changed', render);
    render();
});
