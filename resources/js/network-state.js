export function isLoopbackOrigin(hostname = window.location.hostname) {
    return /^(?:localhost|127(?:\.\d{1,3}){3}|\[?::1\]?)$|\.localhost$/i.test(hostname);
}

export function isBrowserOffline() {
    if (isLoopbackOrigin()) return false;
    return navigator.onLine === false;
}
