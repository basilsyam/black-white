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
    const state = read(CART_KEY, {
        version: 1,
        lines: [],
        codes: [],
        region: null,
        gifts: [],
        selected_offers: [],
        declined_offers: [],
    });
    const codes = Array.isArray(state.codes)
        ? state.codes.filter((code) => typeof code === 'string' && code.trim() !== '').slice(0, 1)
        : [];
    const gifts = Array.isArray(state.gifts)
        ? state.gifts.filter((g) => g && Number.isInteger(g.offer_id) && Number.isInteger(g.variant_id) && g.quantity > 0)
        : [];
    const selectedOffers = Array.isArray(state.selected_offers)
        ? state.selected_offers.filter((id) => Number.isInteger(id) && id > 0)
        : [];
    const declinedOffers = Array.isArray(state.declined_offers)
        ? state.declined_offers.filter((id) => Number.isInteger(id) && id > 0)
        : [];

    return {
        version: 1,
        lines: Array.isArray(state.lines) ? state.lines.filter((line) => Number.isInteger(line.variant_id) && line.quantity > 0) : [],
        codes,
        region: typeof state.region === 'string' ? state.region : null,
        gifts,
        selected_offers: selectedOffers,
        declined_offers: declinedOffers,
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

function setGiftSelection(offerId, variantId, quantity = 1) {
    const state = cartState();
    state.gifts = state.gifts.filter((g) => g.offer_id !== offerId);
    if (variantId > 0 && quantity > 0) {
        state.gifts.push({ offer_id: offerId, variant_id: variantId, quantity });
    }
    saveCart(state);
}

function escapeHtml(value) {
    const element = document.createElement('div');
    element.textContent = String(value ?? '');
    return element.innerHTML;
}

function formatIls(agorot) {
    return `${(Number(agorot || 0) / 100).toFixed(2)} ₪`;
}

let activeCartQuoteController = null;
let activeCartQuoteSeq = 0;

async function quote(url, csrf, state, phone = null, signal = undefined) {
    const response = await fetch(url, {
        method: 'POST',
        signal,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf,
        },
        body: JSON.stringify({
            lines: state.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })),
            codes: state.codes.slice(0, 1),
            gift_selections: state.gifts,
            selected_offer_ids: state.selected_offers,
            declined_offer_ids: state.declined_offers,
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

import { renderCartErrors } from './cart-validation';

function renderCartPage(page) {
    const state = cartState();
    const regionSelect = page.querySelector('[data-cart-region]');
    const summary = page.querySelector('[data-cart-summary]');
    const items = page.querySelector('[data-cart-items]');
    const giftsBox = page.querySelector('[data-cart-gifts]');
    const promoControls = page.querySelector('[data-cart-promo-controls]');
    const coupons = page.querySelector('[data-cart-coupons]');
    const couponFeedback = page.querySelector('[data-cart-coupon-feedback]');
    const empty = page.querySelector('[data-cart-empty]');
    const checkout = page.querySelector('[data-cart-checkout]');
    let strings = {};
    try {
        strings = JSON.parse(page.dataset.promoStrings || '{}');
    } catch {
        strings = {};
    }

    if (state.region) {
        regionSelect.value = state.region;
    } else {
        state.region = regionSelect.value;
        saveCart(state);
    }

    if (state.lines.length === 0) {
        empty.hidden = false;
        items.textContent = '';
        if (giftsBox) giftsBox.textContent = '';
        if (promoControls) promoControls.textContent = '';
        if (couponFeedback) couponFeedback.textContent = '';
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
    activeCartQuoteController?.abort();
    activeCartQuoteController = new AbortController();
    const quoteSignal = activeCartQuoteController.signal;
    const seq = ++activeCartQuoteSeq;
    quote(page.dataset.quoteUrl, page.dataset.csrf, state, null, quoteSignal)
        .then((payload) => {
            if (seq !== activeCartQuoteSeq || quoteSignal.aborted) return;
            const removeLabel = escapeHtml(page.dataset.removeText || 'Remove');
            const unavailableText = escapeHtml(page.dataset.wholesaleUnavailable || '');

            items.innerHTML = (payload.lines || []).map((line) => {
                const segmentsHtml = Array.isArray(line.segments) && line.segments.length > 0
                    ? `<ul class="po-cart-segments">${line.segments.map((seg) => {
                        const segTitle = seg.kind === 'promotional'
                            ? escapeHtml((strings.qualifying_segment || '').replace('__OFFER__', seg.offer_name || ''))
                            : escapeHtml(strings.regular_segment || '');
                        const saved = seg.discount_agorot > 0
                            ? ` · <em><bdi>${escapeHtml((strings.saved_badge || '').replace('__AMOUNT__', (seg.discount_agorot / 100).toFixed(2)))}</bdi></em>`
                            : '';
                        return `<li><span>${seg.quantity} × ${segTitle}:</span> <strong><bdi>${escapeHtml(formatIls(seg.subtotal_agorot))}</bdi></strong>${saved}</li>`;
                    }).join('')}</ul>`
                    : '';

                return `
                    <article class="po-cart-line">
                        <div class="po-cart-line__top">
                            <strong><bdi dir="auto">${escapeHtml(line.product_name)}</bdi></strong>
                            <span><bdi dir="auto">${escapeHtml(line.variant_name)}</bdi></span>
                            <span>× ${line.quantity}</span>
                            <strong><bdi>${escapeHtml(formatIls(line.line_subtotal_agorot))}</bdi></strong>
                            <div class="po-cart-line__btns">
                                <button type="button" data-cart-dec="${line.variant_id}" aria-label="- ${escapeHtml(line.product_name)}">-</button>
                                <button type="button" data-cart-inc="${line.variant_id}" aria-label="+ ${escapeHtml(line.product_name)}">+</button>
                                <button type="button" data-cart-remove="${line.variant_id}" aria-label="${removeLabel} ${escapeHtml(line.product_name)}">${escapeHtml('×')}</button>
                            </div>
                        </div>
                        ${segmentsHtml}
                        ${line.available ? '' : `<b>${line.availability_reason === 'wholesale_unavailable' && unavailableText ? unavailableText : escapeHtml(line.availability_reason)}</b>`}
                    </article>
                `;
            }).join('');

            if (giftsBox) {
                giftsBox.innerHTML = (payload.gift_lines || []).map((gLine) => `
                    <article class="po-cart-line po-cart-line--gift">
                        <div class="po-cart-line__top">
                            <span class="po-pill po-pill--gold">${escapeHtml(strings.gift_badge || '')}</span>
                            <strong><bdi dir="auto">${escapeHtml(gLine.product_name)} · ${escapeHtml(gLine.variant_name)}</bdi></strong>
                            <span>× ${gLine.quantity}</span>
                            <strong><bdi>${escapeHtml(strings.free_price || '0.00 ₪')}</bdi></strong>
                        </div>
                        <small><bdi>${escapeHtml((strings.linked_to_offer || '').replace('__OFFER__', gLine.promotional_offer_name || ''))}</bdi></small>
                    </article>
                `).join('');
            }

            if (promoControls) {
                const blocks = [];

                // Blocking issues & opt-out controls
                for (const issue of (payload.promotional_blocking_issues || [])) {
                    const declineBtn = issue.offer_id
                        ? `<button type="button" class="po-btn-outline" data-cart-decline-offer="${issue.offer_id}">${escapeHtml(strings.continue_without_offer || '')}</button>`
                        : '';
                    blocks.push(`<div class="po-notice" role="alert"><span>${escapeHtml(issue.message || '')}</span>${declineBtn}</div>`);
                }

                // Customer-choice gift prompts
                for (const prompt of (payload.gift_prompts || [])) {
                    const currentChoice = prompt.selected?.[0]?.variant_id || prompt.options?.[0]?.variant_id || '';
                    const opts = (prompt.options || []).map((opt) => `
                        <option value="${opt.variant_id}" ${Number(currentChoice) === Number(opt.variant_id) ? 'selected' : ''}>
                            ${escapeHtml(opt.product_name)} — ${escapeHtml(opt.variant_name)}
                        </option>
                    `).join('');
                    if (opts) {
                        blocks.push(`
                            <div class="po-rule-box">
                                <strong><bdi>${escapeHtml(strings.choose_gift_heading || '')}: ${escapeHtml(prompt.offer_name)}</bdi> (×${prompt.required_gift_quantity})</strong>
                                <div class="po-gift-picker__controls">
                                    <select data-cart-gift-select="${prompt.offer_id}" data-gift-qty="${prompt.required_gift_quantity}">${opts}</select>
                                    <button type="button" class="po-card__cta" data-cart-gift-apply="${prompt.offer_id}">${escapeHtml(strings.choose_gift_button || '')}</button>
                                </div>
                            </div>
                        `);
                    }
                }

                // Competing offers selector
                for (const group of (payload.competing_offer_groups || [])) {
                    const offerBtns = (group.offers || []).map((o) => `
                        <div class="po-bundle-item">
                            <div>
                                <strong><bdi>${escapeHtml(o.name)}</bdi></strong>
                                <span>(${escapeHtml(o.offer_type_label)})</span>
                            </div>
                            <button type="button" class="po-card__cta" data-cart-select-offer="${o.offer_id}">${escapeHtml(strings.select_this_offer || '')}</button>
                        </div>
                    `).join('');
                    const allGroupIds = (group.offers || []).map((o) => o.offer_id).join(',');
                    blocks.push(`
                        <div class="po-rule-box">
                            <strong>${escapeHtml(strings.competing_offers_heading || '')}</strong>
                            ${offerBtns}
                            <button type="button" class="po-btn-outline" data-cart-decline-group="${escapeHtml(allGroupIds)}">${escapeHtml(strings.continue_without_offer || '')}</button>
                        </div>
                    `);
                }

                // Spend-threshold progress
                for (const prog of (payload.spend_threshold_progress || [])) {
                    if (!prog.qualified && prog.remaining_agorot > 0) {
                        const remText = (strings.spend_progress_remaining || '__AMOUNT__ remaining for __OFFER__')
                            .replace('__AMOUNT__', formatIls(prog.remaining_agorot))
                            .replace('__OFFER__', prog.offer_name || '');
                        blocks.push(`<p class="po-muted"><bdi>${escapeHtml(remText)}</bdi></p>`);
                    }
                }

                // Purchase limit violations (without silently changing cart)
                for (const viol of (payload.limit_violations || [])) {
                    const fixLabel = (strings.fix_limit_btn || 'Adjust to :limit').replace(':limit', String(viol.allowed_quantity));
                    blocks.push(`
                        <div class="po-rule-box" role="alert">
                            <p class="po-coupon-err"><bdi>${escapeHtml(viol.product_name || '')}${viol.variant_name ? ` (${escapeHtml(viol.variant_name)})` : ''}: ${escapeHtml(viol.message || '')}</bdi></p>
                            <button type="button" class="po-btn-outline" data-cart-fix-limit="${viol.variant_id}" data-limit-qty="${viol.allowed_quantity}">${escapeHtml(fixLabel)}</button>
                        </div>
                    `);
                }

                if (state.declined_offers.length > 0) {
                    blocks.push(`<button type="button" class="po-btn-outline" data-cart-restore-offers>${escapeHtml(strings.restore_declined_offers || '')}</button>`);
                }

                promoControls.innerHTML = blocks.join('');
            }

            if (couponFeedback) {
                const reasonDict = strings.coupon_reasons || {};
                const messages = [];
                for (const app of (payload.applied || [])) {
                    messages.push(`<p class="po-coupon-ok">${escapeHtml((strings.coupon_accepted || '').replace('__CODE__', app.code).replace('__AMOUNT__', (app.discount_agorot / 100).toFixed(2)))}</p>`);
                }
                for (const item of [...(payload.ineligible || []), ...(payload.no_benefit || [])]) {
                    const reasonText = item.message || reasonDict[item.reason] || item.reason;
                    messages.push(`<p class="po-coupon-err" role="alert"><bdi>${escapeHtml(item.code)}</bdi>: ${escapeHtml(reasonText)}</p>`);
                }
                for (const prov of (payload.provisional || [])) {
                    if (prov.code && reasonDict[prov.reason]) {
                        messages.push(`<p class="po-muted"><bdi>${escapeHtml(prov.code)}</bdi>: ${escapeHtml(reasonDict[prov.reason])}</p>`);
                    }
                }
                couponFeedback.innerHTML = messages.join('');
            }

            const appliedOffersHtml = Array.isArray(payload.promotional_offers) && payload.promotional_offers.length > 0
                ? `<div class="po-applied-summary"><strong>${escapeHtml(strings.applied_offers_heading || '')}:</strong><ul>${payload.promotional_offers.map((o) => `<li><bdi>${escapeHtml(o.name)}</bdi>${o.discount_agorot > 0 ? ` (−<bdi>${escapeHtml(formatIls(o.discount_agorot))}</bdi>)` : ''}</li>`).join('')}</ul></div>`
                : '';

            const totalDiscount = Number(payload.merchandise_discount_agorot || 0) + Number(payload.delivery_discount_agorot || 0);
            summary.innerHTML = `
                ${appliedOffersHtml}
                <p><span>${escapeHtml(strings.subtotal_label || '')}:</span> <strong><bdi>${escapeHtml(formatIls(payload.merchandise_subtotal_agorot))}</bdi></strong></p>
                ${totalDiscount > 0 ? `<p><span>${escapeHtml(strings.discount_label || '')}:</span> <strong>−<bdi>${escapeHtml(formatIls(totalDiscount))}</bdi></strong></p>` : ''}
                <p><span>${escapeHtml(strings.delivery_label || '')}:</span> <strong><bdi>${escapeHtml(formatIls(payload.final_delivery_fee_agorot))}</bdi></strong></p>
                <p><span>${escapeHtml(strings.total_label || '')}:</span> <strong><bdi>${escapeHtml(formatIls(payload.final_order_total_agorot))}</bdi></strong></p>
            `;

            const blocked = Boolean(payload.has_unavailable_lines) || Boolean(payload.has_blocking_promotional_issues);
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
                    <p>${escapeHtml(page.dataset.minCurrent || '')}: <bdi dir="ltr">${cur} ₪</bdi> · ${escapeHtml(page.dataset.minThreshold || '')}: <bdi dir="ltr">${req} ₪</bdi></p>
                    <p>${min.meets_minimum ? escapeHtml(page.dataset.minReached || '') : `${escapeHtml(page.dataset.minRemaining || '')}: <bdi dir="ltr">${rem} ₪</bdi>`}</p>
                    <p class="f15-hint">${escapeHtml(page.dataset.minBasis || '')}</p>
                    ${min.meets_minimum ? '' : `<a class="f15-link-gold" href="${escapeHtml(page.dataset.catalogUrl || '/catalog')}">${escapeHtml(page.dataset.minContinue || '')}</a>`}
                `;
                checkout.hidden = !min.meets_minimum || blocked;
            } else if (minBox) {
                minBox.hidden = true;
                checkout.hidden = blocked;
            }
        })
        .catch((payload) => {
            if (payload?.name === 'AbortError' || seq !== activeCartQuoteSeq || quoteSignal.aborted) return;
            checkout.hidden = true;
            renderCartErrors(summary, payload || {}, () => renderCartPage(page));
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
        const normalized = code.toUpperCase().replace(/[\s-]+/g, '');
        if (!normalized) {
            return;
        }
        const state = cartState();
        // Single-coupon per order rule: replace any prior code with the new single code.
        state.codes = [normalized];
        saveCart(state);
        input.value = '';
        renderCartPage(page);
    });

    page.querySelector('[data-cart-clear]').addEventListener('click', () => {
        saveCart({
            version: 1,
            lines: [],
            codes: [],
            region: cartState().region,
            gifts: [],
            selected_offers: [],
            declined_offers: [],
        });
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

    page.querySelector('[data-cart-promo-controls]')?.addEventListener('click', (event) => {
        const giftApply = event.target.closest('[data-cart-gift-apply]');
        if (giftApply) {
            const offerId = Number(giftApply.dataset.cartGiftApply);
            const select = page.querySelector(`[data-cart-gift-select="${offerId}"]`);
            if (select) {
                setGiftSelection(offerId, Number(select.value), Number(select.dataset.giftQty || 1));
                renderCartPage(page);
            }
            return;
        }

        const selectOfferBtn = event.target.closest('[data-cart-select-offer]');
        if (selectOfferBtn) {
            const offerId = Number(selectOfferBtn.dataset.cartSelectOffer);
            const state = cartState();
            state.selected_offers = [...new Set([...state.selected_offers, offerId])];
            state.declined_offers = state.declined_offers.filter((id) => id !== offerId);
            saveCart(state);
            renderCartPage(page);
            return;
        }

        const declineBtn = event.target.closest('[data-cart-decline-offer]');
        if (declineBtn) {
            const offerId = Number(declineBtn.dataset.cartDeclineOffer);
            const state = cartState();
            state.declined_offers = [...new Set([...state.declined_offers, offerId])];
            state.selected_offers = state.selected_offers.filter((id) => id !== offerId);
            saveCart(state);
            renderCartPage(page);
            return;
        }

        const declineGroupBtn = event.target.closest('[data-cart-decline-group]');
        if (declineGroupBtn) {
            const ids = String(declineGroupBtn.dataset.cartDeclineGroup || '')
                .split(',')
                .map((v) => Number(v))
                .filter((id) => Number.isInteger(id) && id > 0);
            const state = cartState();
            state.declined_offers = [...new Set([...state.declined_offers, ...ids])];
            state.selected_offers = state.selected_offers.filter((id) => !ids.includes(id));
            saveCart(state);
            renderCartPage(page);
            return;
        }

        if (event.target.closest('[data-cart-restore-offers]')) {
            const state = cartState();
            state.declined_offers = [];
            state.selected_offers = [];
            saveCart(state);
            renderCartPage(page);
            return;
        }

        const fixLimitBtn = event.target.closest('[data-cart-fix-limit]');
        if (fixLimitBtn) {
            const vid = Number(fixLimitBtn.dataset.cartFixLimit);
            const allowedQty = Math.max(1, Number(fixLimitBtn.dataset.limitQty || 1));
            const state = cartState();
            state.lines = state.lines.map((item) => Number(item.variant_id) === vid ? { ...item, quantity: allowedQty } : item);
            saveCart(state);
            renderCartPage(page);
        }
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

    const uniqueIds = [...new Set(state.items.map((i) => Number(i.product_id)).filter((id) => Number.isInteger(id) && id > 0))].slice(0, 50);
    if (!uniqueIds.length) {
        empty.hidden = false;
        return;
    }
    const batchUrl = new URL('/catalog', window.location.origin);
    uniqueIds.forEach((id) => batchUrl.searchParams.append('ids[]', String(id)));
    const batchRes = await fetch(batchUrl.toString(), { headers: { Accept: 'application/json' } });
    if (!batchRes.ok) {
        return;
    }
    const batchPayload = await batchRes.json();
    const productsById = new Map((batchPayload?.products?.data || []).map((p) => [Number(p.id), p]));

    for (const item of state.items) {
        const product = productsById.get(Number(item.product_id));
        if (!product) {
            continue;
        }
        const article = document.createElement('article');
        const link = document.createElement('a');
        link.href = `/catalog/products/${item.product_id}?variant=${item.variant_id}`;
        const nameBdi = document.createElement('bdi');
        nameBdi.dir = 'auto';
        nameBdi.textContent = product.name;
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
    setGiftSelection,
};
