const mobileQuery = matchMedia('(max-width: 767px)');
const currentPerPage = () => (mobileQuery.matches ? 6 : 12);

const picksSection = document.querySelector('[data-f08-picks]');
if (picksSection) {
    const moreBtn = picksSection.querySelector('[data-f08-more]');
    const rail = picksSection.querySelector('.f02-rail');
    if (moreBtn && rail) {
        let pending = false;
        moreBtn.addEventListener('click', async () => {
            if (pending) return;
            pending = true;
            moreBtn.disabled = true;
            try {
                const offset = Number(picksSection.dataset.offset || '0');
                const url = `${picksSection.dataset.url}?offset=${encodeURIComponent(offset)}&limit=12`;
                const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!res.ok) throw new Error(String(res.status));
                const data = await res.json();
                if (data.html) {
                    const tpl = document.createElement('template');
                    tpl.innerHTML = data.html;
                    rail.append(tpl.content);
                    picksSection.dataset.offset = String(data.next_offset);
                    document.dispatchEvent(new Event('storefront:updated'));
                }
                if (!data.has_more) {
                    moreBtn.closest('.f08-picks-more')?.remove();
                }
            } catch {
                // Keep existing rail intact on failure
            } finally {
                pending = false;
                moreBtn.disabled = false;
            }
        });
    }
}

function mountPagedSection({ selector, gridAttr, statusAttr, buildQuery, onSuccess }) {
    const section = document.querySelector(selector);
    if (!section) return null;

    const grid = section.querySelector(`[${gridAttr}]`);
    const status = section.querySelector(`[${statusAttr}]`);
    let controller = null;
    let generation = 0;

    const load = async (page = 1, { scroll = false } = {}) => {
        controller?.abort();
        controller = new AbortController();
        const token = ++generation;
        const perPage = currentPerPage();
        section.setAttribute('aria-busy', 'true');
        if (status) {
            status.hidden = true;
            status.replaceChildren();
        }
        if (section.matches('[data-f10-section]') && grid) {
            const skel = document.createElement('div');
            skel.className = 'f10-skeleton-grid';
            const count = mobileQuery.matches ? 2 : 4;
            for (let i = 0; i < count; i++) {
                const card = document.createElement('div');
                card.className = 'f10-skeleton-card';
                skel.append(card);
            }
            grid.replaceChildren(skel);
        }

        try {
            const params = buildQuery(section, page, perPage);
            const res = await fetch(`${section.dataset.url}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
                cache: 'no-store',
            });
            if (!res.ok) throw new Error(String(res.status));
            const data = await res.json();
            if (token !== generation) return;

            grid.innerHTML = data.html;
            grid.classList.remove('f10-fade-in');
            void grid.offsetWidth;
            grid.classList.add('f10-fade-in');
            section.dataset.page = String(data.page);
            section.dataset.perPage = String(data.per_page);
            onSuccess?.(section, data);
            document.dispatchEvent(new Event('storefront:updated'));
            if (scroll) {
                section.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
            }
        } catch (err) {
            if (err?.name === 'AbortError' || token !== generation) return;
            if (status) {
                status.replaceChildren(document.createTextNode((section.dataset.error || 'Error') + ' '));
                if (section.dataset.retry) {
                    const retryBtn = document.createElement('button');
                    retryBtn.type = 'button';
                    retryBtn.className = 'promo-btn';
                    retryBtn.textContent = section.dataset.retry;
                    retryBtn.onclick = () => load(page, { scroll });
                    status.append(retryBtn);
                }
                status.hidden = false;
            }
        } finally {
            if (token === generation) {
                section.removeAttribute('aria-busy');
            }
        }
    };

    section.addEventListener('click', (event) => {
        const pageLink = event.target.closest('[data-home-page]');
        if (pageLink && section.contains(pageLink)) {
            event.preventDefault();
            const page = Number(pageLink.dataset.homePage || '1');
            load(page, { scroll: true });
        }
    });

    if (Number(section.dataset.perPage) !== currentPerPage()) {
        load(1);
    }

    mobileQuery.addEventListener('change', () => {
        if (Number(section.dataset.perPage) !== currentPerPage()) {
            load(1);
        }
    });

    return { section, load };
}

const f09 = mountPagedSection({
    selector: '[data-f09-section]',
    gridAttr: 'data-f09-grid',
    statusAttr: 'data-f09-status',
    buildQuery: (section, page, perPage) =>
        new URLSearchParams({
            gender: section.dataset.gender || 'men',
            page: String(page),
            per_page: String(perPage),
        }),
    onSuccess: (section, data) => {
        const viewAll = section.querySelector('[data-f09-view-all]');
        if (viewAll && data.catalog_url) {
            viewAll.href = data.catalog_url;
        }
    },
});

if (f09) {
    f09.section.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-f09-gender]');
        if (!btn) return;
        const gender = btn.dataset.f09Gender;
        if (!gender || gender === f09.section.dataset.gender) return;
        f09.section.dataset.gender = gender;
        f09.section.querySelectorAll('[data-f09-gender]').forEach((item) => {
            item.setAttribute('aria-pressed', String(item === btn));
        });
        f09.load(1);
    });
}

const f10 = mountPagedSection({
    selector: '[data-f10-section]',
    gridAttr: 'data-f10-grid',
    statusAttr: 'data-f10-status',
    buildQuery: (section, page, perPage) =>
        new URLSearchParams({
            filter_id: section.dataset.filterId || '',
            page: String(page),
            per_page: String(perPage),
        }),
});

if (f10) {
    f10.section.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-f10-filter]');
        if (!btn) return;
        const filterId = btn.dataset.f10Filter;
        if (!filterId || filterId === f10.section.dataset.filterId) return;
        f10.section.dataset.filterId = filterId;
        f10.section.querySelectorAll('[data-f10-filter]').forEach((item) => {
            item.setAttribute('aria-pressed', String(item === btn));
        });
        f10.load(1);
    });
}
