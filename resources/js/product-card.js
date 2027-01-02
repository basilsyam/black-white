const mountedRails = new Map();
const reduced = matchMedia('(prefers-reduced-motion: reduce)');
const wishKey = 'bw.wishlist.v1';
function wishes() {
    try { return JSON.parse(localStorage.getItem(wishKey))?.items || []; } catch { return []; }
}
function updateHearts() {
    const saved = wishes();
    document.querySelectorAll('[data-product-card]').forEach(card => {
        card.querySelector('[data-card-wish]').setAttribute('aria-pressed', String(saved.some(item => item.product_id === Number(card.dataset.productId))));
    });
}
updateHearts();
window.addEventListener('storage', updateHearts);
function initializeRails() {
for (const [section, observer] of mountedRails) {
    if (!section.isConnected) { observer?.disconnect(); mountedRails.delete(section); }
}
for (const section of document.querySelectorAll('[data-product-rail]')) {
    if (mountedRails.has(section)) continue;
    const rail = section.querySelector('.f02-rail');
    const controls = section.querySelector('.f02-controls');
    const refresh = () => {
        const max = rail.scrollWidth - rail.clientWidth;
        const position = Math.abs(rail.scrollLeft);
        controls.hidden = max < 2;
        controls.querySelector('[data-rail-step="-1"]').disabled = position < 2;
        controls.querySelector('[data-rail-step="1"]').disabled = position >= max - 2;
    };
    controls.addEventListener('click', event => {
        const button = event.target.closest('[data-rail-step]');
        if (!button) return;
        const direction = getComputedStyle(rail).direction === 'rtl' ? -1 : 1;
        rail.scrollBy({ left: Number(button.dataset.railStep) * direction * rail.clientWidth, behavior: reduced.matches ? 'instant' : 'smooth' });
    });
    rail.addEventListener('scroll', refresh, { passive: true });
    const observer = 'ResizeObserver' in window ? new ResizeObserver(refresh) : null;
    observer?.observe(rail);
    mountedRails.set(section, observer);
    refresh();
}
updateHearts();
}
initializeRails();
document.addEventListener('storefront:updated', initializeRails);
const imageVersion = new WeakMap();
function changeImage(card, choice) {
    const image = card.querySelector('[data-card-photo] img');
    if (!image || !choice) return;
    const version = (imageVersion.get(card) || 0) + 1;
    imageVersion.set(card, version);
    const next = new Image();
    next.onload = () => {
        if (imageVersion.get(card) !== version) return;
        image.src = choice.dataset.cardImage;
        image.alt = choice.dataset.imageAlt;
        card.querySelectorAll('[data-card-image]').forEach(dot => dot.setAttribute('aria-pressed', String(dot === choice)));
    };
    next.src = choice.dataset.cardImage;
}
document.addEventListener('click', event => {
    const card = event.target.closest('[data-product-card]');
    if (!card) return;
    const size = event.target.closest('[data-card-size]');
    const status = card.querySelector('[data-card-status]');
    if (size) {
        card.dataset.variantId = size.dataset.id;
        const countdown = card.querySelector('[data-offer-countdown]');
        if (countdown) { countdown.dataset.end = size.dataset.offerEnd || ''; countdown.hidden = !size.dataset.offerEnd; }
        card.querySelectorAll('[data-card-size]').forEach(button => button.setAttribute('aria-pressed', String(button === size)));
        const wsUnavailable = size.dataset.wholesaleUnavailable === '1';
        card.querySelector('[data-card-price]').textContent = wsUnavailable ? (card.dataset.wholesaleUnavailable || '—') : (size.dataset.price + ' ₪');
        const old = card.querySelector('[data-card-old]');
        const discount = card.querySelector('[data-card-discount]');
        const savings = card.querySelector('[data-card-savings]');
        const hasDisc = !wsUnavailable && Boolean(size.dataset.discount);
        old.hidden = !hasDisc;
        if (discount) {
            discount.hidden = !hasDisc;
            discount.textContent = hasDisc ? `-${size.dataset.discount}%` : '';
        }
        old.querySelector('bdi').textContent = size.dataset.original + ' ₪';
        if (savings) {
            const hasSav = !wsUnavailable && size.dataset.savings && Number(size.dataset.savings) > 0;
            savings.hidden = !hasSav;
            savings.textContent = hasSav ? `${savings.dataset.prefix || ''} ${size.dataset.savings} ₪` : '';
        }
        card.querySelector('[data-card-add]').disabled = wsUnavailable || size.dataset.available !== '1';
        const statusMsg = wsUnavailable ? (card.dataset.wholesaleUnavailable || '') : (size.dataset.available === '1' ? '' : card.dataset.soldOut);
        status.textContent = statusMsg;
        status.hidden = !statusMsg;
        const variantImage = [...card.querySelectorAll('[data-card-image]')].find(dot => dot.dataset.imageVariant === size.dataset.id);
        if (variantImage) changeImage(card, variantImage);
    } else if (event.target.closest('[data-card-wish]')) {
        try {
            const product_id = Number(card.dataset.productId);
            const variant_id = Number(card.dataset.variantId);
            const items = wishes();
            const exists = items.some(item => item.product_id === product_id);
            const next = items.filter(item => item.product_id !== product_id);
            if (!exists) next.push({ product_id, variant_id });
            localStorage.setItem(wishKey, JSON.stringify({version: 1, items: next}));
            updateHearts();
            window.dispatchEvent(new Event('bw-wishlist-changed'));
        } catch { status.textContent = card.dataset.error; }
    } else if (event.target.closest('[data-card-add]')) {
        const button = card.querySelector('[data-card-add]');
        if (button.disabled || button.dataset.pending) return;
        button.dataset.pending = '1';
        button.classList.add('is-pending');
        button.setAttribute('aria-busy', 'true');
        try {
            window.bwCart.addLine(Number(card.dataset.variantId), Number(card.dataset.productId));
            status.textContent = card.dataset.added;
            status.hidden = false;
        } catch {
            status.textContent = card.dataset.error;
            status.hidden = false;
        } finally {
            setTimeout(() => {
                delete button.dataset.pending;
                button.classList.remove('is-pending');
                button.removeAttribute('aria-busy');
            }, 350);
        }
    } else {
        const dot = event.target.closest('[data-card-image]');
        if (dot) changeImage(card, dot);
    }
});
for (const photo of document.querySelectorAll('[data-card-photo]')) {
    const card = photo.closest('[data-product-card]');
    const dots = [...card.querySelectorAll('[data-card-image]')];
    if (dots.length < 2) continue;
    let timer, start, suppress = false;
    photo.addEventListener('pointerenter', event => {
        if (event.pointerType === 'mouse') timer = setTimeout(() => changeImage(card, dots[1]), 180);
    });
    photo.addEventListener('pointerleave', event => {
        clearTimeout(timer);
        if (event.pointerType === 'mouse') changeImage(card, dots[0]);
    });
    photo.addEventListener('touchstart', event => {
        if (event.touches.length === 1) start = [event.touches[0].clientX, event.touches[0].clientY];
    }, { passive: true });
    photo.addEventListener('touchend', event => {
        if (!start) return;
        const touch = event.changedTouches[0];
        const dx = touch.clientX - start[0], dy = touch.clientY - start[1];
        start = null;
        if (Math.abs(dx) < 40 || Math.abs(dx) < 1.4 * Math.abs(dy)) return;
        suppress = true;
        const index = dots.findIndex(dot => dot.getAttribute('aria-pressed') === 'true');
        const direction = getComputedStyle(card).direction === 'rtl' ? -1 : 1;
        changeImage(card, dots[Math.max(0, Math.min(dots.length - 1, index + (dx < 0 ? direction : -direction)))]);
        setTimeout(() => { suppress = false; }, 350);
    }, { passive: true });
    photo.addEventListener('click', event => { if (suppress) event.preventDefault(); });
}
