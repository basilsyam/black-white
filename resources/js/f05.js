const root = document.querySelector('.f05[data-catalog]');
if (root) {
    const form = root.querySelector('[data-filter-form]');
    const results = root.querySelector('[data-catalog-results]');
    const message = root.querySelector('[data-filter-message]');
    const sidebar = root.querySelector('[data-filter-container]');
    let current; let sequence = 0; let timer; let pendingUrl = null;
    root.addEventListener('catalog:refresh', () => request(location.href, false));
    const request = async (url, push = true) => {
        const target = String(url);
        if (pendingUrl === target) return;
        current?.abort(); current = new AbortController(); const token = ++sequence;
        pendingUrl = target;
        results.setAttribute('aria-busy', 'true'); message.textContent = '';
        try {
            const response = await fetch(target, { headers: {'X-Catalog-Partial': '1'}, signal: current.signal, redirect: 'error' });
            if (!response.ok) throw new Error('request failed');
            const html = await response.text(); if (token !== sequence) return;
            results.innerHTML = html;
            document.dispatchEvent(new Event('storefront:updated'));
            if (push) history.pushState({}, '', target);
        } catch (error) { if (error.name !== 'AbortError' && token === sequence) message.textContent = root.dataset.error; }
        finally { if (token === sequence) { pendingUrl = null; results.removeAttribute('aria-busy'); } }
    };
    const urlFromForm = () => { const url = new URL(form.action); for (const [key, value] of new FormData(form)) if (value !== '') url.searchParams.append(key, value); return url; };
    form.addEventListener('submit', e => {
        e.preventDefault();
        clearTimeout(timer);
        if(sidebar.classList.contains('is-open')) {
            root.querySelector('[data-close-filters]').click();
        }
        request(urlFromForm());
    });
    root.querySelector('.f05-filter-title a').addEventListener('click',event=>{
        event.preventDefault();
        clearTimeout(timer);
        for(const control of form.elements){if(control.type==='checkbox')control.checked=false;else if(control.name)control.value=control.name==='sort'?'order':'';}
        root.querySelector('[data-brand-search]').value='';root.querySelectorAll('[data-brand-option]').forEach(label=>label.hidden=false);
        request(event.currentTarget.href);
    });
    form.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(() => request(urlFromForm()), 200); });
    root.querySelector('[data-brand-search]').addEventListener('input', e => { const query = e.target.value.toLocaleLowerCase(); root.querySelectorAll('[data-brand-option]').forEach(label => label.hidden = !label.textContent.toLocaleLowerCase().includes(query)); });
    root.addEventListener('click', e => { const link = e.target.closest('.f05-pagination a'); if (link) { e.preventDefault(); clearTimeout(timer); request(link.href); } });
    root.querySelector('[data-open-filters]').addEventListener('click', () => { sidebar.classList.add('is-open'); document.body.classList.add('f01-locked'); sidebar.querySelector('[data-close-filters]').focus(); });
    root.querySelector('[data-close-filters]').addEventListener('click', () => { sidebar.classList.remove('is-open'); document.body.classList.remove('f01-locked'); root.querySelector('[data-open-filters]').focus(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && sidebar.classList.contains('is-open')) root.querySelector('[data-close-filters]').click(); });
    window.addEventListener('popstate', () => {
        const params = new URL(location.href).searchParams;
        for (const control of form.elements) {
            if (!control.name) continue;
            if (control.type === 'checkbox') control.checked = params.getAll(control.name).includes(control.value);
            else control.value = params.get(control.name) ?? (control.name === 'sort' ? 'order' : '');
        }
        request(location.href, false);
    });
}
