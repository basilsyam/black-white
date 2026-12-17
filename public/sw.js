/* Only immutable build assets and explicit offline files are cached. */
const cacheName = 'bw-storefront-v1';
const offlineFiles = ['ar', 'en', 'he'].map(lang => new URL('offline-'+lang+'.html', registration.scope).href);
self.addEventListener('install', event => {
    event.waitUntil(caches.open(cacheName).then(cache => cache.addAll(offlineFiles)));
});
self.addEventListener('activate', event => {
    event.waitUntil(caches.keys().then(keys => Promise.all(keys
        .filter(key => key.startsWith('bw-storefront-') && key !== cacheName)
        .map(key => caches.delete(key)))));
});
self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    const scope = new URL(registration.scope);
    if (request.method !== 'GET' || url.origin !== scope.origin || !url.pathname.startsWith(scope.pathname)) return;
    const path = url.pathname.slice(scope.pathname.length);
    if (request.mode === 'navigate' && /^(?:$|catalog(?:\/.*)?|cart|wishlist)$/.test(path)) {
        event.respondWith(fetch(request).catch(async () => {
            const lang = url.searchParams.get('lang') ?? navigator.language.split('-')[0];
            const offline = offlineFiles[['ar', 'en', 'he'].includes(lang) ? ['ar', 'en', 'he'].indexOf(lang) : 0];
            const response = await (await caches.open(cacheName)).match(offline);
            if (!response) return Response.error();
            return new Response((await response.text()).replace('<head>', '<head><base href="'+scope.href+'">'), {
                headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },
            });
        }));
    } else if (/^build\/assets\/[\w.-]+-[\w-]{8,}\.(css|js|woff2)$/.test(path) && !url.search) {
        event.respondWith((async () => {
            const cache = await caches.open(cacheName);
            const hit = await cache.match(request);
            if (hit) return hit;
            const response = await fetch(request);
            if (response.ok && !response.redirected && /(?:css|javascript|font\/woff2)/i.test(response.headers.get('content-type') ?? '')
                && !/private|no-store/i.test(response.headers.get('cache-control') ?? '')) {
                try { await cache.put(request, response.clone()); } catch { /* Asset remains usable without cache. */ }
            }
            return response;
        })());
    }
});
