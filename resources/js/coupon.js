let requestSequence = 0;

document.querySelectorAll('[data-coupon-validator]').forEach((form) => {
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
            const response = await fetch(form.dataset.endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
                body: JSON.stringify({
                    codes: [code],
                    lines: JSON.parse(form.dataset.lines || '[]'),
                    delivery_fee_agorot: Number(form.querySelector('[name="delivery_fee_agorot"]').value || 0),
                    delivery_region: form.querySelector('[name="delivery_region"]').value || null,
                }),
            });
            const payload = await response.json();
            if (sequence !== requestSequence) {
                return;
            }
            result.textContent = payload.applied?.length
                ? payload.applied.map((coupon) => coupon.code).join(', ')
                : (payload.ineligible?.[0]?.reason || payload.no_benefit?.[0]?.reason || 'invalid');
        } catch {
            if (sequence === requestSequence) {
                result.textContent = 'error';
            }
        }
    });
});
