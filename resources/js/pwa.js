import { isBrowserOffline, isLoopbackOrigin } from './network-state';

const installButtons = [...document.querySelectorAll('[data-install-pwa]')];
const indicator = document.querySelector('[data-offline]');
let prompt;

window.addEventListener('beforeinstallprompt', event => {
    if (!installButtons.length) return;
    event.preventDefault();
    prompt = event;
    installButtons.forEach(button => { button.hidden = false; });
});
installButtons.forEach(button => button.addEventListener('click', async () => {
    if (!prompt) return;
    const current = prompt;
    prompt = null;
    installButtons.forEach(item => { item.hidden = true; });
    await current.prompt();
}));
window.addEventListener('appinstalled', () => { installButtons.forEach(button => { button.hidden = true; }); });

function updateConnection() {
    if (indicator) indicator.hidden = !isBrowserOffline();
}
window.addEventListener('online', updateConnection);
window.addEventListener('offline', updateConnection);
updateConnection();
document.addEventListener('submit', event => {
    if (isBrowserOffline() && event.target.method.toLowerCase() !== 'get') {
        event.preventDefault();
        event.stopImmediatePropagation();
        indicator?.focus();
    }
}, true);

if ('serviceWorker' in navigator) {
    if (isLoopbackOrigin()) {
        navigator.serviceWorker.getRegistrations()
            .then(registrations => Promise.all(registrations.map(reg => reg.unregister())))
            .catch(() => {});
        if ('caches' in window) {
            caches.keys()
                .then(keys => Promise.all(keys.filter(key => key.startsWith('bw-storefront-')).map(key => caches.delete(key))))
                .catch(() => {});
        }
    } else {
        const manifest = document.querySelector('link[rel="manifest"]');
        if (manifest && window.isSecureContext) {
            navigator.serviceWorker.register(new URL('sw.js', manifest.href), { updateViaCache: 'none' }).catch(() => {});
        }
    }
}
