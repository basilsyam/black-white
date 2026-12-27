export function renderCartErrors(container, payload, retry) {
    const locale = document.documentElement.lang;
    const labels = locale === 'ar' ? ['هذا المنتج أو الحجم لم يعد متاحًا', 'إزالة من السلة'] : locale === 'he' ? ['המוצר או המידה אינם זמינים עוד', 'הסרה מהסל'] : ['This product or size is no longer available', 'Remove from cart'];
    container.replaceChildren();
    for (const [key, messages] of Object.entries(payload.errors || {})) {
        const match = key.match(/^lines\.(\d+)\.variant_id$/);
        const row = document.createElement('p');
        row.textContent = match ? `${labels[0]} (#${Number(match[1]) + 1}) ` : [].concat(messages).join(' ');
        if (match) {
            const state = JSON.parse(localStorage.getItem('bw.cart.v1') || '{}');
            const id = state.lines?.[Number(match[1])]?.variant_id;
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = labels[1];
            button.addEventListener('click', () => {
                const latest = JSON.parse(localStorage.getItem('bw.cart.v1') || '{}');
                latest.lines = (latest.lines || []).filter(line => line.variant_id !== id);
                localStorage.setItem('bw.cart.v1', JSON.stringify(latest));
                window.dispatchEvent(new Event('bw-cart-changed'));
                retry();
            });
            row.append(button);
        }
        container.append(row);
    }
    if (!container.childNodes.length) container.textContent = payload.message || 'Unable to load order summary.';
}
