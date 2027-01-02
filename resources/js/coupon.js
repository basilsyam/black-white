let requestSequence = 0;

document.querySelectorAll('[data-coupon-validator]').forEach((form) => {
    // Checkout validates against its complete order quote and owns the cart code.
    if (form.closest('[data-checkout]')) return;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const sequence = ++requestSequence;
        const result = form.querySelector('[data-coupon-results]');
        const code = form.querySelector('[name="code"]').value.trim();
        if (!code) {
            return;
        }

        result.textContent = '...';
        try {
            let lines = JSON.parse(form.dataset.lines || '[]');
            if (!Array.isArray(lines) || lines.length === 0) {
                const checkoutCartRaw = document.querySelector('[data-checkout-cart]')?.value;
                if (checkoutCartRaw) {
                    try {
                        const parsed = JSON.parse(checkoutCartRaw);
                        if (Array.isArray(parsed)) {
                            lines = parsed;
                        } else if (Array.isArray(parsed?.lines)) {
                            lines = parsed.lines;
                        }
                    } catch {}
                }
            }
            if (!Array.isArray(lines) || lines.length === 0) {
                try {
                    const saved = JSON.parse(localStorage.getItem('bw.cart.v1') || '{}');
                    if (Array.isArray(saved.lines)) lines = saved.lines;
                } catch {}
            }
            const response = await fetch(form.dataset.endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
                body: JSON.stringify({
                    codes: [code],
                    lines,
                    delivery_fee_agorot: Number(form.querySelector('[name="delivery_fee_agorot"]').value || 0),
                    delivery_region: form.querySelector('[name="delivery_region"]').value || null,
                }),
            });
            const payload = await response.json();
            if (sequence !== requestSequence) {
                return;
            }
            if (!response.ok) {
                result.textContent = payload.errors?.lines?.[0] || payload.message || form.dataset.errorText;
                return;
            }
            const issue = payload.ineligible?.[0]
                || payload.no_benefit?.[0]
                || payload.superseded?.[0];
            const reason = issue?.reason;
            const reasonKey = reason
                ? `reason${reason.split(/[-_]/).map((part) => part.charAt(0).toUpperCase()+part.slice(1)).join('')}`
                : '';
            result.textContent = payload.applied?.length
                ? payload.applied.map((coupon) => coupon.code).join(', ')
                : (issue?.message || form.dataset[reasonKey] || form.dataset.invalidText);
        } catch {
            if (sequence === requestSequence) {
                result.textContent = form.dataset.errorText;
            }
        }
    });
});
