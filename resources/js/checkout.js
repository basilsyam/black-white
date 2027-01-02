import { isBrowserOffline, isLoopbackOrigin } from './network-state';
import { renderCartErrors } from './cart-validation';

const CART_KEY = 'bw.cart.v1';
const ATTEMPT_KEY = 'bw.checkout.attempt.v1';

function read(key, fallback) {
    try {
        return JSON.parse(localStorage.getItem(key) || 'null') || fallback;
    } catch {
        return fallback;
    }
}

function write(key, value) {
    localStorage.setItem(key, JSON.stringify(value));
}

function randomKey() {
    if (crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

function cartState() {
    const state = read(CART_KEY, { version: 1, lines: [], codes: [], region: null });
    return {
        version: 1,
        lines: Array.isArray(state.lines) ? state.lines : [],
        codes: Array.isArray(state.codes) ? state.codes.slice(0, 1) : [],
        region: state.region,
        gifts: Array.isArray(state.gifts) ? state.gifts : [],
        selected_offers: Array.isArray(state.selected_offers) ? state.selected_offers : [],
        declined_offers: Array.isArray(state.declined_offers) ? state.declined_offers : [],
    };
}

function promoPayload(current, regionValue) {
    return {
        lines: current.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })),
        codes: current.codes,
        gift_selections: current.gifts,
        selected_offer_ids: current.selected_offers,
        declined_offer_ids: current.declined_offers,
        delivery_region_id: regionValue,
    };
}

document.querySelectorAll('[data-checkout]').forEach((section) => {
    const form = section.querySelector('[data-checkout-form]');
    const region = form.querySelector('[data-checkout-region]');
    const summary = section.querySelector('[data-checkout-summary]');
    const summaryBox = section.querySelector('.checkout-summary');
    const summaryTotal = section.querySelector('[data-summary-total]');
    const error = section.querySelector('[data-checkout-error]');
    const submit = section.querySelector('[data-checkout-submit]');
    const fingerprint = form.querySelector('[data-checkout-fingerprint]');
    const cartInput = form.querySelector('[data-checkout-cart]');
    const idempotency = form.querySelector('[data-checkout-idempotency]');
    const reconfirmBox = section.querySelector('[data-quote-reconfirm]');
    const reconfirmInput = reconfirmBox?.querySelector('input[name="reconfirm"]');
    const couponForm = section.querySelector('[data-coupon-validator]');
    const couponInput = couponForm?.querySelector('[name="code"]');
    const couponResult = couponForm?.querySelector('[data-coupon-results]');
    const couponButton = couponForm?.querySelector('[type="submit"]');
    const couponRemove = couponForm?.querySelector('[data-coupon-remove]');
    let currentQuote = null;
    let requestSequence = 0;
    let isSubmitting = false;

    function formatSummary(quote) {
        return `${(quote.final_order_total_agorot / 100).toFixed(2)} ₪`;
    }

    function renderSummary(quote) {
        summaryTotal.textContent = formatSummary(quote);
        const list = document.createElement('ul');
        for (const line of [...(quote.lines || []), ...(quote.gift_lines || [])]) {
            const item = document.createElement('li');
            const name = document.createElement('span');
            const amount = document.createElement('bdi');
            if (line.image_url) {
                const image = document.createElement('img');
                image.src = line.image_url;
                image.alt = '';
                image.width = 48;
                image.height = 48;
                image.loading = 'lazy';
                item.append(image);
            }
            name.textContent = `${line.product_name} · ${line.variant_name} × ${line.quantity}${line.is_gift ? ' 🎁' : ''}`;
            amount.textContent = `${(line.line_subtotal_agorot / 100).toFixed(2)} ₪`;
            item.append(name, amount);
            list.append(item);
        }
        const row = (label, value) => {
            const p = document.createElement('p');
            const caption = document.createElement('span');
            const amount = document.createElement('bdi');
            amount.dir = 'ltr';
            caption.textContent = label;
            amount.textContent = `${(value / 100).toFixed(2)} ₪`;
            p.append(caption, amount);
            return p;
        };
        const originalMerchandise = quote.lines.reduce((sum, l) => {
            const origUnit = Number(l.original_unit_price_agorot ?? l.unit_price_agorot ?? 0);
            return sum + (origUnit * Number(l.quantity || 1));
        }, 0);
        const displaySubtotal = originalMerchandise > 0 ? originalMerchandise : quote.merchandise_subtotal_agorot;
        const offerDiscount = Math.max(0, displaySubtotal - (quote.merchandise_subtotal_agorot || 0));
        const totalDiscount = offerDiscount + (quote.merchandise_discount_agorot || 0) + (quote.delivery_discount_agorot || 0);
        summary.replaceChildren(list,
            row(section.dataset.subtotalLabel, displaySubtotal),
            row(section.dataset.discountLabel, totalDiscount),
            row(section.dataset.deliveryLabel, quote.final_delivery_fee_agorot),
            row(section.dataset.totalLabel, quote.final_order_total_agorot));
    }

    const mobile = matchMedia('(max-width: 760px)');
    const syncSummary = () => { if (!mobile.matches) summaryBox.open = true; };
    if (mobile.matches) summaryBox.open = false;
    mobile.addEventListener('change', syncSummary);

    function requireReconfirmation() {
        if (reconfirmBox) {
            reconfirmBox.hidden = false;
        }
        if (reconfirmInput) {
            reconfirmInput.required = true;
            reconfirmInput.checked = false;
        }
    }

    function couponIssueText(issue) {
        if (!issue) return couponForm?.dataset.invalidText || '';
        const key = issue.reason
            ? `reason${issue.reason.split(/[-_]/).map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join('')}`
            : '';
        return issue.message || couponForm?.dataset[key] || couponForm?.dataset.invalidText || '';
    }

    function showCouponResult(quote, current) {
        if (!couponForm) return;
        const applied = quote.applied?.[0];
        const issue = quote.ineligible?.[0] || quote.no_benefit?.[0] || quote.superseded?.[0] || quote.provisional?.[0];
        const savedCode = current.codes?.[0] || '';
        if (applied) {
            couponInput.value = applied.code;
            couponResult.textContent = (couponForm.dataset.acceptedText || '')
                .replace('__CODE__', applied.code)
                .replace('__AMOUNT__', (Number(applied.discount_agorot || 0) / 100).toFixed(2));
        } else {
            if (savedCode) couponInput.value = savedCode;
            couponResult.textContent = savedCode ? couponIssueText(issue) : '';
        }
        couponRemove.hidden = !savedCode;
    }

    function acceptQuote(payload, current) {
        if (currentQuote && currentQuote.fingerprint !== payload.fingerprint) {
            requireReconfirmation();
        }
        currentQuote = payload;
        fingerprint.value = payload.fingerprint;
        cartInput.value = JSON.stringify(promoPayload(current, current.region));
        renderSummary(payload);
        showCouponResult(payload, current);
        error.textContent = payload.has_blocking_promotional_issues
            ? (payload.promotional_blocking_issues?.[0]?.message || '')
            : '';
        submit.disabled = isSubmitting || isBrowserOffline() || Boolean(payload.has_blocking_promotional_issues);
    }

    const state = cartState();
    if (state.region) {
        region.value = state.region;
    }
    if (couponInput && state.codes[0]) couponInput.value = state.codes[0];

    idempotency.value = read(ATTEMPT_KEY, null) || randomKey();
    write(ATTEMPT_KEY, idempotency.value);

    async function refreshQuote() {
        const sequence = ++requestSequence;
        submit.disabled = true;
        fingerprint.value = '';
        summary.setAttribute('aria-busy', 'true');
        const current = cartState();
        current.region = region.value;
        summary.textContent = '...';
        try {
            const response = await fetch(section.dataset.quoteUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': section.dataset.csrf,
                },
                body: JSON.stringify(promoPayload(current, current.region)),
            });
            const payload = await response.json();
            if (sequence !== requestSequence) {
                return;
            }
            if (!response.ok) {
                currentQuote = null;
                fingerprint.value = '';
                summaryTotal.textContent = '—';
                renderCartErrors(summary, payload, refreshQuote);
                error.textContent = payload.errors?.lines?.[0] || payload.message || section.dataset.errorText;
                return;
            }
            acceptQuote(payload, current);
        } catch {
            if (sequence === requestSequence) {
                currentQuote = null;
                summaryTotal.textContent = '—';
                error.textContent = section.dataset.networkErrorText;
                summary.textContent = section.dataset.networkErrorText;
            }
        } finally {
            if (sequence === requestSequence) {
                summary.removeAttribute('aria-busy');
            }
        }
    }

    couponForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const code = couponInput.value.trim().toUpperCase().replace(/[\s-]+/g, '');
        if (!code || isSubmitting) return;

        const sequence = ++requestSequence;
        const current = cartState();
        current.region = region.value;
        const candidate = { ...current, codes: [code] };
        couponButton.disabled = true;
        submit.disabled = true;
        couponResult.textContent = '...';
        try {
            const response = await fetch(section.dataset.quoteUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': section.dataset.csrf,
                },
                body: JSON.stringify(promoPayload(candidate, candidate.region)),
            });
            const payload = await response.json();
            if (sequence !== requestSequence) return;
            if (!response.ok) {
                couponResult.textContent = payload.errors?.codes?.[0] || payload.errors?.lines?.[0]
                    || payload.message || section.dataset.errorText;
                if (!currentQuote) refreshQuote();
                return;
            }
            if (!payload.applied?.some((item) => item.code === code)) {
                couponResult.textContent = couponIssueText(payload.ineligible?.[0]
                    || payload.no_benefit?.[0] || payload.superseded?.[0] || payload.provisional?.[0]);
                if (!currentQuote) refreshQuote();
                return;
            }
            write(CART_KEY, candidate);
            acceptQuote(payload, candidate);
        } catch {
            if (sequence === requestSequence) {
                couponResult.textContent = section.dataset.networkErrorText;
                if (!currentQuote) refreshQuote();
            }
        } finally {
            couponButton.disabled = false;
            if (currentQuote && sequence === requestSequence) {
                submit.disabled = isSubmitting || isBrowserOffline() || Boolean(currentQuote.has_blocking_promotional_issues);
            }
        }
    });

    couponRemove?.addEventListener('click', () => {
        const current = cartState();
        current.codes = [];
        write(CART_KEY, current);
        couponInput.value = '';
        couponResult.textContent = '';
        couponRemove.hidden = true;
        refreshQuote();
    });

    region.addEventListener('change', refreshQuote);
    window.addEventListener('storage', (event) => { if (event.key === CART_KEY) refreshQuote(); });
    window.addEventListener('offline', () => {
        if (isLoopbackOrigin()) return;
        ++requestSequence;
        submit.disabled = true;
    });
    window.addEventListener('online', refreshQuote);
    refreshQuote();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (isBrowserOffline() || !currentQuote || submit.disabled || isSubmitting) return;
        const policyAck = form.querySelector('[name="policy_acknowledged"]');
        if (policyAck && !policyAck.checked) {
            policyAck.reportValidity();
            policyAck.focus();
            return;
        }
        if (reconfirmBox && !reconfirmBox.hidden && reconfirmInput && !reconfirmInput.checked) {
            reconfirmInput.reportValidity();
            return;
        }
        isSubmitting = true;
        submit.disabled = true;
        submit.classList.add('is-pending');
        submit.setAttribute('aria-busy', 'true');
        error.textContent = '';
        let submittedLines = [];
        try {
            submittedLines = JSON.parse(cartInput.value || '{}').lines || [];
        } catch {
            submittedLines = [];
        }
        const formData = new FormData(form);
        try {
            const response = await fetch(section.dataset.submitUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': section.dataset.csrf,
                },
                body: formData,
            });
            const payload = await response.json();
            if (response.status === 409 && payload.message === section.dataset.policyChangedText) {
                for (const [key, version] of Object.entries(payload.policy_versions || {})) {
                    const input = form.querySelector(`[name="${key}_version"]`);
                    if (input) input.value = version;
                }
                if (policyAck) { policyAck.checked = false; policyAck.focus(); }
                error.textContent = payload.message;
                isSubmitting = false;
                submit.classList.remove('is-pending');
                submit.removeAttribute('aria-busy');
                submit.disabled = !navigator.onLine;
                return;
            }
            if (response.status === 409 && payload.quote) {
                currentQuote = payload.quote;
                fingerprint.value = payload.quote.fingerprint;
                cartInput.value = JSON.stringify(promoPayload(cartState(), region.value));
                renderSummary(payload.quote);
                requireReconfirmation();
                error.textContent = payload.message;
                isSubmitting = false;
                submit.classList.remove('is-pending');
                submit.removeAttribute('aria-busy');
                submit.disabled = !navigator.onLine;
                return;
            }
            if (!response.ok) {
                if (Object.keys(payload.errors || {}).some(key => /^lines\.\d+\.variant_id$/.test(key))) {
                    currentQuote = null;
                    fingerprint.value = '';
                    renderCartErrors(summary, payload, refreshQuote);
                }
                error.textContent = payload.errors?.promotional_offers?.[0] || payload.errors?.lines?.[0] || payload.errors?.wholesale_minimum?.[0] || payload.errors?.phone?.[0] || payload.message || section.dataset.errorText;
                isSubmitting = false;
                submit.classList.remove('is-pending');
                submit.removeAttribute('aria-busy');
                submit.disabled = isBrowserOffline() || !currentQuote || Boolean(currentQuote?.has_blocking_promotional_issues);
                return;
            }

            const current = cartState();
            submittedLines.forEach((line) => {
                const active = current.lines.find((item) => Number(item.variant_id) === Number(line.variant_id));
                if (active) {
                    active.quantity = Math.max(0, Number(active.quantity) - Number(line.quantity));
                }
            });
            current.lines = current.lines.filter((line) => Number(line.quantity) > 0);
            write(CART_KEY, current);
            localStorage.removeItem(ATTEMPT_KEY);
            window.location.href = payload.success_url;
        } catch {
            error.textContent = section.dataset.uncertainText || section.dataset.networkErrorText;
            isSubmitting = false;
            submit.classList.remove('is-pending');
            submit.removeAttribute('aria-busy');
            submit.disabled = !navigator.onLine;
        }
    });
});
