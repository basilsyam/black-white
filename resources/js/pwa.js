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
