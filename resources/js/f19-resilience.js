import { isBrowserOffline, isLoopbackOrigin } from './network-state';

const MOTION_KEY = 'bw.reduce_motion.v1';

// Lightweight single-region accessible toast manager
function ensureToastRegion() {
    let region = document.querySelector('[data-f19-toast-region]');
    if (!region) {
        region = document.createElement('div');
        region.className = 'f19-toast-region';
        region.setAttribute('data-f19-toast-region', '');
        region.setAttribute('aria-live', 'polite');
        region.setAttribute('aria-atomic', 'true');
        document.body.append(region);
    }
    return region;
}

let toastTimer = null;
let lastToastMessage = '';

export function showToast(message, type = 'success', duration = 4000) {
    if (!message || message === lastToastMessage) return;
    lastToastMessage = message;
    clearTimeout(toastTimer);

    const region = ensureToastRegion();
    const toast = document.createElement('div');
    toast.className = `f19-toast is-${type}`;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const text = document.createElement('span');
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'f19-toast-close';
    close.setAttribute('aria-label', document.body.dataset.f19Dismiss || 'Close');
    close.textContent = '×';
    close.addEventListener('click', () => {
        toast.remove();
        lastToastMessage = '';
    });

    toast.append(text, close);
    region.replaceChildren(toast);

    if (duration > 0 && type !== 'error') {
        toastTimer = setTimeout(() => {
            toast.remove();
            lastToastMessage = '';
        }, duration);
    }
}

window.bwToast = showToast;

// Single-shot broken product image fallback (BW monogram, preserves aspect ratio, no infinite retry loop)
document.addEventListener('error', (event) => {
    const img = event.target;
    if (!(img instanceof HTMLImageElement)) return;
    if (img.dataset.f19FallbackDone === '1') return;
    if (!img.closest('.product-card, .f02-card, .f05-card, .f16-order-card, .gallery-main, [data-product-gallery]')) return;

    img.dataset.f19FallbackDone = '1';
    const fallback = document.createElement('div');
    fallback.className = 'f19-img-fallback';
    fallback.setAttribute('role', 'img');
    fallback.setAttribute('aria-label', img.alt || 'Black & White');
    fallback.textContent = 'BW';
    img.replaceWith(fallback);
}, true);

// Discoverable accessibility Reduce Motion preference (persisted nonsensitive preference)
function applyMotionPreference(enabled) {
    if (enabled) document.documentElement.dataset.reduceMotion = '1';
    else delete document.documentElement.dataset.reduceMotion;

    document.querySelectorAll('[data-reduce-motion-toggle]').forEach((btn) => {
        btn.setAttribute('aria-pressed', String(enabled));
    });

    window.dispatchEvent(new CustomEvent('bw-motion-changed', { detail: { reduced: enabled } }));
}

function initMotionToggle() {
    let stored = false;
    try {
        stored = localStorage.getItem(MOTION_KEY) === '1';
    } catch {}
    applyMotionPreference(stored);

    document.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-reduce-motion-toggle]');
        if (!btn) return;
        const next = document.documentElement.dataset.reduceMotion !== '1';
        try {
            localStorage.setItem(MOTION_KEY, next ? '1' : '0');
        } catch {}
        applyMotionPreference(next);
        showToast(next ? btn.dataset.onLabel : btn.dataset.offLabel, 'success', 2500);
    });
}

// Reconnect notification (never auto-replays writes!)
let wasOffline = isBrowserOffline();
window.addEventListener('offline', () => {
    if (isLoopbackOrigin()) return;
    wasOffline = true;
    const msg = document.body.dataset.f19Offline;
    if (msg) showToast(msg, 'warning', 0);
});
window.addEventListener('online', () => {
    if (!wasOffline) return;
    wasOffline = false;
    const msg = document.body.dataset.f19Reconnected;
    if (msg) showToast(msg, 'success', 3500);
});

initMotionToggle();
