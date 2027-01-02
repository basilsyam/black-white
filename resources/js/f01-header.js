const header = document.querySelector('[data-f01-header]');
if (header) {
    const overlays = document.querySelector('[data-f01-overlays]');
    const mobile = matchMedia('(max-width: 767px)');
    let active, opener, previewController, previewTimer, searchController, searchTimer;
    const request = async (url, options = {}) => {
        const response = await fetch(url, { ...options, headers: { Accept: 'application/json', ...options.headers }, cache: 'no-store' });
        if (!response.ok) throw Error(String(response.status));
        return response.json();
    };
    const element = (tag, value, className) => {
        const node = document.createElement(tag);
        if (value !== undefined) node.textContent = value;
        if (className) node.className = className;
        return node;
    };
    const money = value => new Intl.NumberFormat(document.documentElement.lang, { style: 'currency', currency: 'ILS' }).format(value / 100);
    const productUrl = id => header.dataset.product.replace('__ID__', encodeURIComponent(id));
    const button = (label, callback) => {
        const node = element('button', label);
        node.type = 'button';
        node.addEventListener('click', callback);
        return node;
    };
    function close(restore = true) {
        if (!active) return;
        previewController?.abort();
        searchController?.abort();
        clearTimeout(previewTimer);
        clearTimeout(searchTimer);
        active.close();
        opener?.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('f01-locked');
        if (restore) opener?.focus();
        active = null;
    }
    function open(trigger) {
        const target = document.getElementById('f01-' + trigger.dataset.f01Open);
        if (!target) return;
        if (active === target) { close(); return; }
        const previous = opener;
        close(false);
        opener = trigger.closest('dialog') ? previous : trigger;
        active = target;
        opener?.setAttribute('aria-expanded', 'true');
        const modal = target.classList.contains('f01-drawer') || mobile.matches;
        if (modal) {
            target.showModal();
            document.body.classList.add('f01-locked');
        } else {
            target.show();
            if (target.classList.contains('f01-dropdown')) {
                const rect = trigger.getBoundingClientRect();
                target.style.top = rect.bottom + 6 + 'px';
                target.style.left = Math.max(8, Math.min(innerWidth - target.offsetWidth - 8, rect.left + rect.width / 2 - target.offsetWidth / 2)) + 'px';
            }
        }
        if (target.id === 'f01-search') { searchInput.focus(); loadSuggestions(); }
        else if (target.id === 'f01-brands') loadBrands(target);
        else if (target.id === 'f01-cart' || target.id === 'f01-wishlist') renderPreview();
        else target.querySelector('button, a, summary')?.focus();
    }
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-f01-open]');
        if (trigger) { event.preventDefault(); open(trigger); return; }
        if (event.target.closest('[data-f01-close]') || (active && (event.target === active || !active.contains(event.target)) && !event.target.closest('[data-f01-theme]'))) close();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && active) { event.preventDefault(); close(); }
    });
    overlays.querySelectorAll('dialog').forEach(dialog => dialog.addEventListener('cancel', event => { event.preventDefault(); close(); }));
    mobile.addEventListener('change', () => close());
    const syncTheme = () => {
        const isDark = document.documentElement.dataset.theme === 'dark';
        document.querySelectorAll('[data-f01-theme]').forEach(node => node.setAttribute('aria-pressed', String(isDark)));
        const meta = document.querySelector('meta[data-bw-theme-color]');
        if (meta) meta.setAttribute('content', isDark ? '#000000' : '#FFFFFF');
    };
    syncTheme();
    document.querySelectorAll('[data-f01-theme]').forEach(node => node.addEventListener('click', () => {
        const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = theme;
        try { localStorage.setItem('bw.theme.v1', theme); } catch {}
        syncTheme();
    }));
    const scrollState = () => header.classList.toggle('f01-scrolled', scrollY > 12);
    scrollState();
    window.addEventListener('scroll', scrollState, { passive: true });
    const search = overlays.querySelector('[data-f01-search]');
    const searchInput = search.elements.q;
    const suggestions = search.querySelector('[data-f01-suggestions]');
    const suggestionGroup = search.querySelector('[data-f01-suggestion-group]');
    const results = search.querySelector('[data-f01-results]');
    async function loadSuggestions() {
        if (suggestions.childElementCount) return;
        try {
            const data = await request(search.dataset.suggestions);
            if (active?.id !== 'f01-search') return;
            suggestions.replaceChildren(...data.suggestions.map(item => {
                const link = element('a', item.term); link.href = item.url; return link;
            }));
            suggestionGroup.hidden = !data.suggestions.length;
        } catch { suggestions.textContent = header.dataset.error; }
    }
    function card(name, image, url, description) {
        const article = element('article', undefined, 'f01-item');
        if (image) {
            const img = element('img'); img.src = image; img.alt = ''; img.width = 92; img.height = 92; img.loading = 'lazy'; article.append(img);
        }
        const content = element('div', undefined, 'f01-item-content');
        const link = element('a'); link.href = url;
        const title = element('bdi', name); link.append(title); content.append(link);
        if (description) content.append(element('bdi', description));
        article.append(content);
        return { article, content };
    }
    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchController?.abort();
        results.replaceChildren();
        results.removeAttribute('aria-busy');
        const query = searchInput.value.trim();
        suggestionGroup.hidden = query.length > 0 || !suggestions.childElementCount;
        if (query.length < 2) return;
        searchTimer = setTimeout(async () => {
            searchController = new AbortController();
            const signal = searchController.signal;
            results.setAttribute('aria-busy', 'true');
            const loading = element('span', header.dataset.loading, 'f01-visually-hidden');
            const skeletons = Array.from({ length: 3 }, () => element('div', undefined, 'f01-search-skeleton'));
            results.replaceChildren(loading, ...skeletons);
            try {
                const data = await request(search.dataset.autocomplete + '?q=' + encodeURIComponent(query), { signal });
                if (signal.aborted || active?.id !== 'f01-search') return;
                const items = data.results.products.map(p => {
                    const title = p.brand_name ? `${p.brand_name} · ${p.name}` : p.name;
                    const c = card(title, p.thumbnail, p.url, p.price_agorot == null ? '' : money(p.price_agorot));
                    const img = c.article.querySelector('img');
                    if (img) { img.loading = 'lazy'; img.decoding = 'async'; img.width = 48; img.height = 48; }
                    return c.article;
                });
                for (const p of [...data.results.brands, ...data.results.categories]) {
                    const link = element('a', p.name); link.href = p.url; items.push(link);
                }
                results.replaceChildren(...items);
                results.classList.remove('f01-results--fade');
                void results.offsetWidth;
                results.classList.add('f01-results--fade');
                if (!items.length) results.textContent = header.dataset.unavailable;
            } catch { if (!signal.aborted) results.textContent = header.dataset.error; }
            finally { if (!signal.aborted) results.removeAttribute('aria-busy'); }
        }, 300);
    });
    async function loadBrands(root) {
        const list = root.querySelector('[data-f01-brand-list]');
        if (list.dataset.loaded) return;
        try {
            const response = await request(header.dataset.brands);
            list.replaceChildren(...response.brands.data.map(brand => {
                const link = element('a', brand.name); link.href = header.dataset.brands + '/' + encodeURIComponent(brand.id); return link;
            }));
            list.dataset.loaded = 'true';
        } catch { list.textContent = header.dataset.error; }
    }
    overlays.querySelector('[data-f01-brands]')?.addEventListener('toggle', event => { if (event.target.open) loadBrands(event.target); });
    function wishlist() {
        try { return JSON.parse(localStorage.getItem('bw.wishlist.v1'))?.items || []; } catch { return []; }
    }
    const updateCount = () => {
        const count = window.bwCart.cartState().lines.reduce((sum, line) => sum + Number(line.quantity), 0);
        document.querySelectorAll('[data-f01-count]').forEach(node => { node.textContent = count; node.hidden = count === 0; });
        const wishCount = wishlist().length;
        document.querySelectorAll('[data-f01-wish-count]').forEach(node => { node.textContent = wishCount; node.hidden = wishCount === 0; });
    };
    window.addEventListener('bw-wishlist-changed', updateCount);
    async function renderPreview() {
        const panel = active;
        if (!panel || !['f01-cart', 'f01-wishlist'].includes(panel.id)) return;
        previewController?.abort();
        previewController = new AbortController();
        const signal = previewController.signal;
        const list = panel.querySelector('[data-f01-items]');
        const total = panel.querySelector('[data-f01-total]');
        const cart = panel.id === 'f01-cart';
        const state = window.bwCart.cartState();
        const items = cart ? state.lines : wishlist();
        if (total) total.textContent = '—';
        list.textContent = items.length ? header.dataset.loading : cart ? header.dataset.emptyCart : header.dataset.emptyWishlist;
        if (!items.length) return;
        try {
            let quoted = null;
            let quoteFailed = false;
            if (cart && state.region) {
                try {
                    quoted = await request(header.dataset.quote, { method: 'POST', signal, headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': header.dataset.csrf }, body: JSON.stringify({ lines: state.lines.map(({ variant_id, quantity }) => ({ variant_id, quantity })), codes: state.codes, delivery_region_id: state.region }) });
                } catch {
                    if (signal.aborted) return;
                    quoteFailed = true;
                }
            }
            const sliced = items.slice(0, 50);
            const productsById = new Map();
            const missingIds = [...new Set(
                sliced
                    .filter(item => {
                        const line = quoted?.lines.find(l => l.variant_id === item.variant_id);
                        return !line;
                    })
                    .map(item => Number(item.product_id))
                    .filter(id => Number.isInteger(id) && id > 0)
            )];
            if (missingIds.length > 0) {
                try {
                    const batchUrl = new URL(header.dataset.catalog, window.location.origin);
                    missingIds.forEach(id => batchUrl.searchParams.append('ids[]', String(id)));
                    const batchData = await request(batchUrl.toString(), { signal });
                    for (const prod of (batchData?.products?.data || [])) {
                        productsById.set(Number(prod.id), prod);
                    }
                } catch {
                    if (signal.aborted) return;
                }
            }
            const rows = [];
            for (const item of sliced) {
                const line = quoted?.lines.find(line => line.variant_id === item.variant_id);
                const id = line?.product_id || item.product_id;
                const product = id ? productsById.get(Number(id)) : undefined;
                const variant = product?.variants.find(v => v.id === item.variant_id);
                const name = line?.product_name || product?.name || header.dataset.unavailable;
                const cost = line?.line_subtotal_agorot ?? variant?.price_agorot;
                const thumb = line?.image_url || product?.images?.[0]?.card_url;
                const row = card(name, thumb, id ? productUrl(id) : header.dataset.catalog, cost == null ? '' : money(cost));
                row.content.append(element('bdi', line?.variant_name || variant?.label || ''));
                const actions = element('div', undefined, 'f01-item-actions');
                if (cart) {
                    const minus = button('−', () => window.bwCart.removeLine(item.variant_id, 1));
                    const plus = button('+', () => window.bwCart.addLine(item.variant_id, id, 1));
                    minus.setAttribute('aria-label', header.dataset.remove + ' ' + name);
                    plus.setAttribute('aria-label', header.dataset.add + ' ' + name);
                    plus.disabled = item.quantity >= 99 || line?.available === false || variant?.purchasable === false;
                    actions.append(minus, element('bdi', item.quantity), plus, button(header.dataset.remove, () => window.bwCart.removeLine(item.variant_id)));
                    if (line?.available === false) row.content.append(element('p', header.dataset.unavailable));
                } else {
                    if (variant?.purchasable) actions.append(button(header.dataset.add, () => window.bwCart.addLine(item.variant_id, id, 1)));
                    actions.append(button(header.dataset.remove, () => {
                        try { localStorage.setItem('bw.wishlist.v1', JSON.stringify({ version: 1, items: wishlist().filter(entry => entry.product_id !== item.product_id) })); renderPreview(); } catch {}
                    }));
                }
                row.content.append(actions); rows.push(row.article);
            }
            if (signal.aborted || active !== panel) return;
            list.replaceChildren(...rows);
            if (total && quoted) total.textContent = money(quoted.merchandise_subtotal_agorot);
            if (cart && !quoted) list.append(element('p', quoteFailed ? header.dataset.error : header.dataset.regionRequired));
        } catch { if (!signal.aborted) list.textContent = header.dataset.error; }
    }
    updateCount();
    window.addEventListener('bw-cart-changed', () => {
        updateCount();
        if (active?.id === 'f01-cart') {
            previewController?.abort();
            clearTimeout(previewTimer);
            previewTimer = setTimeout(renderPreview, 300);
        }
    });
    window.addEventListener('storage', updateCount);
}
