const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');

test('service worker never intercepts private requests or stores navigation responses', async () => {
    const handlers = {};
    const writes = [];
    const cache = {
        match: async (key) => typeof key === 'string' ? new Response('<head></head>Offline') : undefined,
        put: async (request) => writes.push(request.url),
    };
    let offline = false;
    vm.runInNewContext(readFileSync('public/sw.js', 'utf8'), {
        self: { addEventListener: (name, handler) => { handlers[name] = handler; } },
        registration: { scope: 'https://shop.test/' },
        navigator: { language: 'he' }, URL, Response,
        caches: { open: async () => cache },
        fetch: async () => {
            if (offline) throw new Error('disconnected');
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
    offline = true;
    assert.match(await (await request('/catalog')).text(), /Offline/);
    assert.equal(writes.length, 1);
});
