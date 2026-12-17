const install = document.querySelector('[data-install-pwa]');
const indicator = document.querySelector('[data-offline]');
let prompt;

window.addEventListener('beforeinstallprompt', event => {
    if (!install) return;
    event.preventDefault();
    prompt = event;
    install.hidden = false;
});
install?.addEventListener('click', async () => {
    if (!prompt) return;
    const current = prompt;
    prompt = null;
    install.hidden = true;
    await current.prompt();
});
window.addEventListener('appinstalled', () => { if (install) install.hidden = true; });

function updateConnection() {
    if (indicator) indicator.hidden = navigator.onLine;
}
window.addEventListener('online', updateConnection);
window.addEventListener('offline', updateConnection);
updateConnection();
document.addEventListener('submit', event => {
    if (!navigator.onLine && event.target.method.toLowerCase() !== 'get') {
        event.preventDefault();
        event.stopImmediatePropagation();
        indicator?.focus();
    }
}, true);

const manifest = document.querySelector('link[rel="manifest"]');
if (manifest && 'serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register(new URL('sw.js', manifest.href)).catch(() => {});
}
