const CART_KEY = 'bw.cart.v1';
const WISH_KEY = 'bw.wishlist.v1';

function read(key, fallback) {
    try {
        const parsed = JSON.parse(localStorage.getItem(key) || 'null');
        return parsed && typeof parsed === 'object' ? parsed : fallback;
    } catch {
        return fallback;
    }
}

function write(key, value) {
    localStorage.setItem(key, JSON.stringify(value));
}

function cartState() {
    const state = read(CART_KEY, { version: 1, lines: [], codes: [], region: null });
    return {
        version: 1,
        lines: Array.isArray(state.lines) ? state.lines.filter((line) => Number.isInteger(line.variant_id) && line.quantity > 0) : [],
        codes: Array.isArray(state.codes) ? state.codes.filter((code) => typeof code === 'string') : [],
        region: typeof state.region === 'string' ? state.region : null,
    };
}

function saveCart(state) {
    write(CART_KEY, state);
    window.dispatchEvent(new CustomEvent('bw-cart-changed'));
}

function addLine(variantId, productId, quantity = 1, max = 99) {
    if (!Number.isInteger(variantId) || variantId < 1 || !Number.isInteger(quantity) || quantity < 1 || !Number.isInteger(max) || max < 1) return false;
    const state = cartState();
    const existing = state.lines.find((line) => line.variant_id === variantId);
    if (existing) {
        if (existing.quantity + quantity > max) return false;
        existing.quantity = Math.min(99, existing.quantity + quantity);
    } else {
        if (quantity > max) return false;
        state.lines.push({ variant_id: variantId, product_id: productId, quantity });
    }
    saveCart(state);
    return true;
}

function removeLine(variantId, quantity = null) {
    const state = cartState();
    const line = state.lines.find((item) => item.variant_id === variantId);
    if (!line) {
        return;
    }
    if (quantity === null || line.quantity <= quantity) {
        state.lines = state.lines.filter((item) => item.variant_id !== variantId);
    } else {
        line.quantity -= quantity;
    }
    saveCart(state);
}

function escapeHtml(value) {
    const element = document.createElement('div');
    element.textContent = String(value ?? '');
    return element.innerHTML;
}

async function quote(url, csrf, state, phone = null) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf,
        },
        body: JSON.stringify({
            lines: state.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })),
            codes: state.codes,
            delivery_region_id: state.region,
            phone,
        }),
    });
    const payload = await response.json();
    if (!response.ok) {
        throw payload;
    }
    return payload;
}

function renderCartPage(page) {
    const state = cartState();
    const regionSelect = page.querySelector('[data-cart-region]');
    const summary = page.querySelector('[data-cart-summary]');
    const items = page.querySelector('[data-cart-items]');
    const coupons = page.querySelector('[data-cart-coupons]');
    const empty = page.querySelector('[data-cart-empty]');
    const checkout = page.querySelector('[data-cart-checkout]');

    if (state.region) {
        regionSelect.value = state.region;
    } else {
        state.region = regionSelect.value;
        saveCart(state);
    }

    if (state.lines.length === 0) {
        empty.hidden = false;
        items.textContent = '';
        summary.textContent = '';
        checkout.hidden = true;
        coupons.textContent = '';
        return;
    }

    empty.hidden = true;
    checkout.hidden = false;
    coupons.replaceChildren(...state.codes.map((code) => {
        const chip = document.createElement('span');
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.cartRemoveCoupon = code;
        button.setAttribute('aria-label', `${page.dataset.removeText || 'Remove'} ${code}`);
        button.textContent = '×';
        chip.append(`${code} `, button);
        return chip;
    }));
    summary.textContent = '...';
    quote(page.dataset.quoteUrl, page.dataset.csrf, state)
        .then((payload) => {
            const removeLabel = escapeHtml(page.dataset.removeText || 'Remove');
            const unavailableText = escapeHtml(page.dataset.wholesaleUnavailable || '');
            items.innerHTML = payload.lines.map((line) => `
                <article>
                    <strong><bdi dir="auto">${escapeHtml(line.product_name)}</bdi></strong>
                    <span><bdi dir="auto">${escapeHtml(line.variant_name)}</bdi></span>
                    <span>${line.quantity}</span>
                    <button type="button" data-cart-dec="${line.variant_id}" aria-label="- ${escapeHtml(line.product_name)}">-</button>
                    <button type="button" data-cart-inc="${line.variant_id}" aria-label="+ ${escapeHtml(line.product_name)}">+</button>
                    <button type="button" data-cart-remove="${line.variant_id}" aria-label="${removeLabel} ${escapeHtml(line.product_name)}">${escapeHtml('×')}</button>
                    ${line.available ? '' : `<b>${line.availability_reason === 'wholesale_unavailable' && unavailableText ? unavailableText : escapeHtml(line.availability_reason)}</b>`}
                </article>
            `).join('');
            summary.textContent = `${(payload.merchandise_subtotal_agorot / 100).toFixed(2)} ILS — ${(payload.final_order_total_agorot / 100).toFixed(2)} ILS`;

            const minBox = page.querySelector('[data-cart-wholesale-min]');
            const min = payload.wholesale_minimum;
            if (minBox && min && min.enabled) {
                minBox.hidden = false;
                const pct = Math.min(100, Math.max(0, Number(min.percent || 0)));
                const cur = (min.qualifying_subtotal_agorot / 100).toFixed(2);
                const req = (min.min_order_agorot / 100).toFixed(2);
                const rem = (min.remaining_agorot / 100).toFixed(2);
                minBox.classList.toggle('is-met', Boolean(min.meets_minimum));
                minBox.innerHTML = `
                    <strong>${escapeHtml(page.dataset.minTitle || '')}</strong>
                    <div class="f18-min-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${pct}"><span style="width:${pct}%"></span></div>
                    <p>${escapeHtml(page.dataset.minCurrent || '')}: <bdi dir="ltr">${cur} ILS</bdi> · ${escapeHtml(page.dataset.minThreshold || '')}: <bdi dir="ltr">${req} ILS</bdi></p>
                    <p>${min.meets_minimum ? escapeHtml(page.dataset.minReached || '') : `${escapeHtml(page.dataset.minRemaining || '')}: <bdi dir="ltr">${rem} ILS</bdi>`}</p>
                    <p class="f15-hint">${escapeHtml(page.dataset.minBasis || '')}</p>
                    ${min.meets_minimum ? '' : `<a class="f15-link-gold" href="${escapeHtml(page.dataset.catalogUrl || '/catalog')}">${escapeHtml(page.dataset.minContinue || '')}</a>`}
                `;
                checkout.hidden = !min.meets_minimum || Boolean(payload.has_unavailable_lines);
            } else if (minBox) {
                minBox.hidden = true;
                checkout.hidden = Boolean(payload.has_unavailable_lines);
            }
        })
        .catch((payload) => {
            summary.textContent = payload?.errors?.lines?.[0] || payload?.message || page.dataset.errorText;
        });
}

document.querySelectorAll('[data-add-to-cart]').forEach((button) => {
    button.addEventListener('click', () => {
        const quantity = Number(button.closest('[data-product-detail]')?.querySelector('[data-detail-quantity]')?.value || 1);
        const added = addLine(Number(button.dataset.variantId), Number(button.dataset.productId), quantity, Number(button.dataset.max || 99));
        if (added) button.textContent = '✓';
        else {
            const status = button.closest('[data-product-detail]')?.querySelector('[data-detail-status]');
            if (status) status.textContent = button.dataset.limitText || '';
        }
    });
});

document.querySelectorAll('[data-add-wishlist]').forEach((button) => {
    button.addEventListener('click', () => {
        const state = read(WISH_KEY, { version: 1, items: [] });
        const item = { product_id: Number(button.dataset.productId), variant_id: Number(button.dataset.variantId) };
        state.items = state.items.filter((entry) => entry.product_id !== item.product_id);
        state.items.push(item);
        write(WISH_KEY, state);
    });
});

document.querySelectorAll('[data-cart-page]').forEach((page) => {
    renderCartPage(page);

    page.querySelector('[data-cart-region]').addEventListener('change', (event) => {
        const state = cartState();
        state.region = event.target.value;
        saveCart(state);
        renderCartPage(page);
    });

    page.querySelector('[data-cart-add-coupon]').addEventListener('click', () => {
        const input = page.querySelector('[data-cart-coupon]');
        const code = input.value.trim();
        if (!code) {
            return;
        }
        const state = cartState();
        state.codes = [...new Set([...state.codes, code.toUpperCase().replace(/[\s-]+/g, '')])];
        saveCart(state);
        input.value = '';
        renderCartPage(page);
    });

    page.querySelector('[data-cart-clear]').addEventListener('click', () => {
        saveCart({ version: 1, lines: [], codes: [], region: cartState().region });
        renderCartPage(page);
    });

    page.querySelector('[data-cart-items]').addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) {
            return;
        }
        const variantId = Number(button.dataset.cartInc || button.dataset.cartDec || button.dataset.cartRemove);
        if (button.dataset.cartInc) {
            addLine(variantId, 0, 1);
        } else if (button.dataset.cartDec) {
            removeLine(variantId, 1);
        } else {
            removeLine(variantId);
        }
        renderCartPage(page);
    });

    page.querySelector('[data-cart-coupons]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-cart-remove-coupon]');
        if (!button) {
            return;
        }
        const state = cartState();
        state.codes = state.codes.filter((code) => code !== button.dataset.cartRemoveCoupon);
        saveCart(state);
        renderCartPage(page);
    });
});

document.querySelectorAll('[data-wishlist-page]').forEach(async (page) => {
    const state = read(WISH_KEY, { version: 1, items: [] });
    const container = page.querySelector('[data-wishlist-items]');
    const empty = page.querySelector('[data-wishlist-empty]');
    if (!state.items.length) {
        empty.hidden = false;
        return;
    }
    empty.hidden = true;
    container.textContent = '';

    for (const item of state.items) {
        const response = await fetch(`/catalog/products/${item.product_id}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            continue;
        }
        const payload = await response.json();
        const article = document.createElement('article');
        const link = document.createElement('a');
        link.href = `/catalog/products/${item.product_id}?variant=${item.variant_id}`;
        const nameBdi = document.createElement('bdi');
        nameBdi.dir = 'auto';
        nameBdi.textContent = payload.product.name;
        link.appendChild(nameBdi);
        article.appendChild(link);
        const add = document.createElement('button');
        add.type = 'button';
        add.textContent = page.dataset.addText;
        add.addEventListener('click', () => {
            addLine(item.variant_id, item.product_id, 1);
        });
        article.appendChild(add);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = page.dataset.removeText;
        remove.addEventListener('click', () => {
            const current = read(WISH_KEY, { version: 1, items: [] });
            current.items = current.items.filter((entry) => entry.product_id !== item.product_id);
            write(WISH_KEY, current);
            article.remove();
            if (!current.items.length) {
                empty.hidden = false;
            }
        });
        article.appendChild(remove);
        container.appendChild(article);
    }
});

window.bwCart = {
    cartState,
    saveCart,
    addLine,
    removeLine,
};
