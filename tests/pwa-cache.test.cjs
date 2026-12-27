const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');

test('service worker never intercepts private requests or stores navigation responses', async () => {
    const handlers = {};
    const writes = [];
    const navState = { language: 'he', onLine: true };
    const cache = {
        match: async (key) => typeof key === 'string' ? new Response('<head></head>Offline') : undefined,
        put: async (request) => writes.push(request.url),
    };
    let failFetch = false;
    vm.runInNewContext(readFileSync('public/sw.js', 'utf8'), {
        self: { addEventListener: (name, handler) => { handlers[name] = handler; } },
        registration: { scope: 'https://shop.test/' },
        navigator: navState, URL, Response,
        caches: { open: async () => cache },
        fetch: async () => {
            if (failFetch) throw new Error('disconnected');
            return new Response('online', { headers: { 'Content-Type': 'text/css' } });
        },
    });
    function request(path, method = 'GET', mode = 'navigate') {
        let result;
        handlers.fetch({
            request: { url: new URL(path, 'https://shop.test').href, method, mode },
            respondWith: value => { result = value; },
        });
        return result;
    }
    for (const path of ['/admin/orders', '/admin/customers', '/admin/merchant-applications', '/admin/wholesale-settings', '/promotional-offers', '/promotional-offers/12', '/login', '/register', '/forgot-password', '/password/reset', '/password/reset/abc', '/profile', '/account', '/account/orders', '/account/profile', '/account/favorites', '/account/password', '/merchant/apply', '/checkout', '/orders/42/success', '/search/autocomplete', '/merchant/status']) {
        assert.equal(request(path), undefined, path);
    }
    assert.equal(request('/cart', 'POST'), undefined);
    assert.equal(request('https://example.test/build/assets/app-12345678.css', 'GET', 'cors'), undefined);
    assert.equal(await (await request('/catalog?lang=he')).text(), 'online');
    assert.deepEqual(writes, []);
    await request('/build/assets/app-12345678.css', 'GET', 'cors');
    assert.deepEqual(writes, ['https://shop.test/build/assets/app-12345678.css']);

    // Server hiccup while online must NOT serve a fake offline page.
    failFetch = true;
    navState.onLine = true;
    await assert.rejects(request('/catalog'), /disconnected/);

    // Genuine offline state serves the cached localized offline fallback.
    navState.onLine = false;
    assert.match(await (await request('/catalog')).text(), /Offline/);
    assert.equal(writes.length, 1);
});

test('service worker disables interception, clears caches, and self-unregisters on loopback origins', async () => {
    const handlers = {};
    const deletedCaches = [];
    let skippedWaiting = false;
    let unregistered = false;

    vm.runInNewContext(readFileSync('public/sw.js', 'utf8'), {
        self: {
            addEventListener: (name, handler) => { handlers[name] = handler; },
            skipWaiting: () => { skippedWaiting = true; },
        },
        registration: {
            scope: 'http://127.0.0.1:8000/',
            unregister: async () => { unregistered = true; return true; },
        },
        navigator: { language: 'ar', onLine: false }, URL, Response,
        caches: {
            open: async () => { throw new Error('loopback must not open cache'); },
            keys: async () => ['bw-storefront-v2', 'bw-storefront-v3', 'unrelated-cache'],
            delete: async (key) => { deletedCaches.push(key); return true; },
        },
        fetch: async () => { throw new Error('loopback must not intercept fetch'); },
    });

    let installWait;
    handlers.install({ waitUntil: p => { installWait = p; } });
    assert.equal(skippedWaiting, true);
    assert.equal(installWait, undefined);

    let activateWait;
    handlers.activate({ waitUntil: p => { activateWait = p; } });
    await activateWait;
    assert.deepEqual(deletedCaches, ['bw-storefront-v2', 'bw-storefront-v3']);
    assert.equal(unregistered, true);

    let intercepted;
    handlers.fetch({
        request: { url: 'http://127.0.0.1:8000/?lang=ar', method: 'GET', mode: 'navigate' },
        respondWith: value => { intercepted = value; },
    });
    assert.equal(intercepted, undefined);
});
