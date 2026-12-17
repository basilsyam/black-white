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
    let currentQuote = null;
    let requestSequence = 0;

    const state = cartState();
    if (state.region) {
        region.value = state.region;
    }

    idempotency.value = read(ATTEMPT_KEY, null) || randomKey();
    write(ATTEMPT_KEY, idempotency.value);

    async function refreshQuote() {
        const sequence = ++requestSequence;
        submit.disabled = true;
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
                error.textContent = payload.message || 'error';
                return;
            }
            if (currentQuote && currentQuote.fingerprint !== payload.fingerprint) {
                section.querySelector('[data-quote-reconfirm]').hidden = false;
            }
            currentQuote = payload;
            fingerprint.value = payload.fingerprint;
            cartInput.value = JSON.stringify({
                lines: current.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })),
                codes: current.codes,
                delivery_region_id: current.region,
            });
            summary.textContent = `${payload.merchandise_subtotal_agorot / 100} ILS → ${payload.final_order_total_agorot / 100} ILS`;
            error.textContent = '';
            submit.disabled = !navigator.onLine;
        } catch {
            if (sequence === requestSequence) {
                error.textContent = 'network error';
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
        if (!navigator.onLine || !currentQuote || submit.disabled) return;
        submit.disabled = true;
        error.textContent = '';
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
                section.querySelector('[data-quote-reconfirm]').hidden = false;
                error.textContent = payload.message;
                submit.disabled = false;
                return;
            }
            if (!response.ok) {
                error.textContent = payload.message || 'error';
                submit.disabled = false;
                return;
            }

            const submitted = cartState();
            const current = cartState();
            submitted.lines.forEach((line) => {
                const active = current.lines.find((item) => item.variant_id === line.variant_id);
                if (active) {
                    active.quantity = Math.max(0, active.quantity - line.quantity);
                }
            });
            current.lines = current.lines.filter((line) => line.quantity > 0);
            write(CART_KEY, current);
            localStorage.removeItem(ATTEMPT_KEY);
            window.location.href = payload.success_url;
        } catch {
            error.textContent = 'network error — retry safely';
            submit.disabled = false;
        }
    });
});
