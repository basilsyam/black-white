/* Only immutable build assets and explicit offline files are cached. */
const cacheName = 'bw-storefront-v3';
const scopeUrl = new URL(registration.scope);
const isLoopback = /^(?:localhost|127(?:\.\d{1,3}){3}|\[?::1\]?)$|\.localhost$/i.test(scopeUrl.hostname);
const offlineFiles = ['ar', 'en', 'he'].map(lang => new URL('offline-' + lang + '.html', registration.scope).href);

self.addEventListener('install', event => {
    if (typeof self.skipWaiting === 'function') self.skipWaiting();
    if (isLoopback) return;
    event.waitUntil(caches.open(cacheName).then(cache => cache.addAll(offlineFiles)));
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        if (typeof caches.keys === 'function') {
            const keys = await caches.keys();
            await Promise.all(keys
                .filter(key => key.startsWith('bw-storefront-') && (isLoopback || key !== cacheName))
                .map(key => caches.delete(key)));
        }
        if (isLoopback) {
            const reg = typeof registration !== 'undefined' ? registration : self.registration;
            if (reg && typeof reg.unregister === 'function') {
                try { await reg.unregister(); } catch { /* Ignore unregister race. */ }
            }
            return;
        }
        if (self.clients && typeof self.clients.claim === 'function') {
            await self.clients.claim();
        }
    })());
});

self.addEventListener('fetch', event => {
    if (isLoopback) return;
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== scopeUrl.origin || !url.pathname.startsWith(scopeUrl.pathname)) return;
    const path = url.pathname.slice(scopeUrl.pathname.length);
    if (request.mode === 'navigate' && /^(?:$|catalog(?:\/.*)?|cart|wishlist)$/.test(path)) {
        event.respondWith(fetch(request).catch(async error => {
            // Never mask a server timeout, restart, or aborted navigation as "no internet" while online.
            const nav = typeof navigator !== 'undefined' ? navigator : self.navigator;
            if (nav && nav.onLine === true) throw error;
            const lang = url.searchParams.get('lang') ?? (nav && nav.language ? nav.language.split('-')[0] : 'ar');
            const offline = offlineFiles[['ar', 'en', 'he'].includes(lang) ? ['ar', 'en', 'he'].indexOf(lang) : 0];
            const response = await (await caches.open(cacheName)).match(offline);
            if (!response) return Response.error();
            return new Response((await response.text()).replace('<head>', '<head><base href="' + scopeUrl.href + '">'), {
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
