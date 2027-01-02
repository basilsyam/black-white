import { spawn } from 'node:child_process';
import { writeFileSync, mkdirSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { createServer } from 'node:net';

const base = process.argv[2];
if (!base?.startsWith('http://127.0.0.1:9031')) throw new Error('Only the isolated preview is allowed.');
const chrome = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const profile = mkdtempSync(join(tmpdir(), 'bw-cu04-chrome-'));
const port = await new Promise((resolvePort, rejectPort) => {
    const server = createServer();
    server.once('error', rejectPort);
    server.listen(0, '127.0.0.1', () => {
        const assigned = server.address().port;
        server.close(() => resolvePort(assigned));
    });
});
const browser = spawn(chrome, ['--headless=new', '--disable-gpu', '--remote-debugging-port=' + port,
    '--user-data-dir=' + profile, '--no-first-run', 'about:blank'], { stdio: ['ignore', 'pipe', 'pipe'] });
let browserError = '';
browser.stderr.on('data', chunk => { browserError += chunk.toString(); });
const delay = ms => new Promise(r => setTimeout(r, ms));
try {
    let target;
    for (let n = 0; n < 50; n++) {
        try {
            const tabs = await fetch('http://127.0.0.1:' + port + '/json/list').then(r => r.json());
            target = tabs.find(t => t.type === 'page');
            if (target) break;
        } catch {}
        await delay(200);
    }
    if (!target) throw new Error('Headless Chrome did not start. Exit ' + browser.exitCode + ' ' + browserError.slice(-900));
    const socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolveOpen, reject) => {
        socket.onopen = resolveOpen;
        socket.onerror = reject;
    });
    let counter = 0;
    const pending = new Map();
    socket.onmessage = event => {
        const data = JSON.parse(event.data);
        if (data.id && pending.has(data.id)) {
            const { resolveResult, rejectResult } = pending.get(data.id);
            pending.delete(data.id);
            data.error ? rejectResult(new Error(data.error.message)) : resolveResult(data.result);
        }
    };
    socket.onclose = () => {
        for (const { rejectResult } of pending.values()) rejectResult(new Error('Headless Edge disconnected during browser verification.'));
        pending.clear();
    };
    const send = (method, params = {}) => new Promise((resolveResult, rejectResult) => {
        const id = ++counter;
        const timeout = setTimeout(() => {
            pending.delete(id);
            rejectResult(new Error('Headless Edge did not answer ' + method + ' within 30 seconds.'));
        }, 30000);
        pending.set(id, {
            resolveResult: value => { clearTimeout(timeout); resolveResult(value); },
            rejectResult: error => { clearTimeout(timeout); rejectResult(error); },
        });
        socket.send(JSON.stringify({ id, method, params }));
    });
    await send('Page.enable');
    await send('Runtime.enable');
    const evalJs = async expression => {
        const evaluated = await send('Runtime.evaluate', {
            expression, returnByValue: true, awaitPromise: true,
        });
        if (evaluated.exceptionDetails) throw new Error(evaluated.exceptionDetails.exception?.description || evaluated.exceptionDetails.text);
        return evaluated.result.value;
    };
    const out = resolve('docs/screenshots/cu04');
    mkdirSync(out, { recursive: true });
    for (const width of [390, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', {
            width, height: width === 390 ? 844 : 900, deviceScaleFactor: 1, mobile: width === 390,
        });
        for (const locale of ['ar', 'en', 'he']) {
            await send('Page.navigate', { url: base + '/?lang=' + locale });
            let loaded = false;
            for (let attempt = 0; attempt < 50; attempt++) {
                await delay(300);
                loaded = await evalJs(`location.href.includes('lang=${locale}') && document.readyState === 'complete' && document.documentElement.lang === '${locale}' && document.body?.textContent.includes('Black & White')`);
                if (loaded) break;
            }
            if (!loaded) throw new Error('Homepage did not finish loading for ' + locale);
            for (const theme of ['light', 'dark']) {
                await evalJs(`localStorage.setItem('bw.theme.v1', '${theme}'); document.documentElement.dataset.theme = '${theme}'`);
                await delay(250);
                const state = await evalJs('({title:document.title,dir:document.documentElement.dir,lang:document.documentElement.lang,overflow:document.documentElement.scrollWidth>innerWidth,sections:document.querySelectorAll(".f02-section").length})');
                if (state.lang !== locale || state.dir !== (locale === 'en' ? 'ltr' : 'rtl') || state.overflow) {
                    throw new Error('Layout check failed ' + JSON.stringify({ width, locale, theme, state }));
                }
                if (state.sections < 3) throw new Error('Seeded product sections did not render: ' + JSON.stringify({ width, locale, theme, state }));
                const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
                writeFileSync(join(out, `home-${width}-${locale}-${theme}.png`), Buffer.from(shot.data, 'base64'));
                process.stdout.write(JSON.stringify({ width, locale, theme, ...state }) + '\n');
            }
        }
    }
    await evalJs(`document.querySelector('[data-f01-open="search"]').click()`);
    await delay(500);
    const searchOpen = await evalJs('({open:document.querySelector("#f01-search").open, placeholder:document.querySelector("#f01-search input[name=q]").placeholder})');
    if (!searchOpen.open || !searchOpen.placeholder) throw new Error('Search did not open: ' + JSON.stringify(searchOpen));
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    if (await evalJs('document.querySelector("#f01-search").open')) throw new Error('Search did not close with Escape.');
    process.stdout.write('Search open and Escape passed ' + JSON.stringify(searchOpen) + '\n');
    await send('Page.navigate', { url: base + '/admin/homepage-sections?lang=ar' });
    await delay(1100);
    const admin = await evalJs('({url:location.href,title:document.title})');
    process.stdout.write('Admin redirect without staff session ' + JSON.stringify(admin) + '\n');
    if (!admin.url.endsWith('/login')) throw new Error('Admin route did not protect the page.');
    await send('Page.navigate', { url: base + '/a?lang=ar' });
    let loginReady = false;
    for (let attempt = 0; attempt < 40; attempt++) {
        await delay(250);
        loginReady = await evalJs('location.pathname === "/a" && !!document.querySelector("form[data-sa-submit] [name=username]")');
        if (loginReady) break;
    }
    if (!loginReady) throw new Error('Staff login form did not load.');
    const password = process.env.CU04_BROWSER_PASSWORD;
    if (!password) throw new Error('Isolated browser password missing.');
    await evalJs(`(() => {
        const form = document.querySelector('form[data-sa-submit]');
        form.querySelector('[name="username"]').value = 'cu04_preview';
        form.querySelector('[name="password"]').value = ${JSON.stringify(password)};
        form.submit();
    })()`);
    for (let attempt = 0; attempt < 40; attempt++) {
        await delay(250);
        if (await evalJs('location.pathname !== "/a"')) break;
    }
    const loginState = await evalJs('({url:location.href,error:document.querySelector("[role=alert]")?.textContent?.slice(0,120)})');
    process.stdout.write('Staff login result ' + JSON.stringify(loginState) + '\n');
    await send('Page.navigate', { url: base + '/admin/homepage-sections?lang=ar' });
    await delay(1400);
    const editor = await evalJs('({url:location.href,lang:document.documentElement.lang,dir:document.documentElement.dir,editor:!!document.querySelector("[data-cu04]"),overflow:document.documentElement.scrollWidth>innerWidth})');
    if (!editor.editor || editor.overflow || editor.dir !== 'rtl') throw new Error('Admin editor did not render: ' + JSON.stringify(editor));
    if (await evalJs('!!document.querySelector("[data-list] [data-system-key=promotions]")')) throw new Error('Obsolete promotions section is visible in admin.');
    const adminShot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    writeFileSync(join(out, 'admin-1440-' + editor.lang + '-dark.png'), Buffer.from(adminShot.data, 'base64'));
    process.stdout.write('Authenticated admin editor ' + JSON.stringify(editor) + '\n');
    await evalJs(`document.querySelector('[data-new]').click()`);
    await delay(250);
    const opened = await evalJs('!document.querySelector("[data-editor]").hidden');
    if (!opened) throw new Error('New section editor did not open.');
    const prepared = await evalJs(`(() => {
        const form = document.querySelector('[data-editor]');
        form.elements.name_ar.value = 'قسم معاينة CU04';
        form.elements.name_en.value = 'CU04 Browser Preview';
        form.elements.name_he.value = 'מקטע תצוגה CU04';
        form.elements.banner_mode.value = 'title';
        return {invalid:[...form.elements].filter(x => !x.checkValidity()).map(x => x.name),url:location.href};
    })()`);
    if (prepared.invalid.length) throw new Error('Admin form invalid before save: ' + JSON.stringify(prepared));
    const handler = await evalJs('typeof document.querySelector("[data-editor]").onsubmit');
    if (handler !== 'function') throw new Error('Admin save handler was not installed.');
    await evalJs(`document.querySelector('[data-editor]').requestSubmit()`);
    let saved;
    for (let attempt = 0; attempt < 40; attempt++) {
        await delay(250);
        saved = await evalJs('({url:location.href,visible:!document.querySelector("[data-editor]").hidden,row:[...document.querySelectorAll("[data-list] strong")].some(x=>x.textContent.includes("CU04")),status:document.querySelector("[data-status]").textContent})');
        if (!saved.visible || saved.status) break;
    }
    if (saved.visible || !saved.row || !saved.url.includes('/admin/homepage-sections')) throw new Error('No-reload section save failed: ' + JSON.stringify(saved));
    process.stdout.write('No-reload section creation ' + JSON.stringify(saved) + '\n');
    socket.close();
} finally {
    browser.kill();
}
