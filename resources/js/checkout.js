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
        codes: Array.isArray(state.codes) ? state.codes : [],
        region: state.region,
    };
}

document.querySelectorAll('[data-checkout]').forEach((section) => {
    const form = section.querySelector('[data-checkout-form]');
    const region = form.querySelector('[data-checkout-region]');
    const summary = section.querySelector('[data-checkout-summary]');
    const error = section.querySelector('[data-checkout-error]');
    const submit = section.querySelector('[data-checkout-submit]');
    const fingerprint = form.querySelector('[data-checkout-fingerprint]');
    const cartInput = form.querySelector('[data-checkout-cart]');
    const idempotency = form.querySelector('[data-checkout-idempotency]');
    const reconfirmBox = section.querySelector('[data-quote-reconfirm]');
    const reconfirmInput = reconfirmBox?.querySelector('input[name="reconfirm"]');
    let currentQuote = null;
    let requestSequence = 0;
    let isSubmitting = false;

    function formatSummary(quote) {
        return `${quote.merchandise_subtotal_agorot / 100} ILS → ${quote.final_order_total_agorot / 100} ILS`;
    }

    function requireReconfirmation() {
        if (reconfirmBox) {
            reconfirmBox.hidden = false;
        }
        if (reconfirmInput) {
            reconfirmInput.required = true;
            reconfirmInput.checked = false;
        }
    }

    const state = cartState();
    if (state.region) {
        region.value = state.region;
    }

    idempotency.value = read(ATTEMPT_KEY, null) || randomKey();
    write(ATTEMPT_KEY, idempotency.value);

    async function refreshQuote() {
        const sequence = ++requestSequence;
        submit.disabled = true;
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
                body: JSON.stringify({
                    lines: current.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })),
                    codes: current.codes,
                    delivery_region_id: current.region,
                }),
            });
            const payload = await response.json();
            if (sequence !== requestSequence) {
                return;
            }
            if (!response.ok) {
                error.textContent = payload.message || section.dataset.errorText;
                return;
            }
            if (currentQuote && currentQuote.fingerprint !== payload.fingerprint) {
                requireReconfirmation();
            }
            currentQuote = payload;
            fingerprint.value = payload.fingerprint;
            cartInput.value = JSON.stringify({
                lines: current.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })),
                codes: current.codes,
                delivery_region_id: current.region,
            });
            summary.textContent = formatSummary(payload);
            error.textContent = '';
            submit.disabled = isSubmitting || !navigator.onLine;
        } catch {
            if (sequence === requestSequence) {
                error.textContent = section.dataset.networkErrorText;
            }
        } finally {
            if (sequence === requestSequence) {
                summary.removeAttribute('aria-busy');
            }
        }
    }

    region.addEventListener('change', refreshQuote);
    window.addEventListener('offline', () => {
        ++requestSequence;
        submit.disabled = true;
    });
    window.addEventListener('online', refreshQuote);
    refreshQuote();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!navigator.onLine || !currentQuote || submit.disabled || isSubmitting) return;
        if (reconfirmBox && !reconfirmBox.hidden && reconfirmInput && !reconfirmInput.checked) {
            reconfirmInput.reportValidity();
            return;
        }
        isSubmitting = true;
        submit.disabled = true;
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
            if (response.status === 409 && payload.quote) {
                currentQuote = payload.quote;
                fingerprint.value = payload.quote.fingerprint;
                cartInput.value = JSON.stringify({
                    lines: cartState().lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })),
                    codes: cartState().codes,
                    delivery_region_id: region.value,
                });
                summary.textContent = formatSummary(payload.quote);
                requireReconfirmation();
                error.textContent = payload.message;
                isSubmitting = false;
                submit.removeAttribute('aria-busy');
                submit.disabled = !navigator.onLine;
                return;
            }
            if (!response.ok) {
                error.textContent = payload.message || section.dataset.errorText;
                isSubmitting = false;
                submit.removeAttribute('aria-busy');
                submit.disabled = !navigator.onLine;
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
            error.textContent = section.dataset.networkErrorText;
            isSubmitting = false;
            submit.removeAttribute('aria-busy');
            submit.disabled = !navigator.onLine;
        }
    });
});
