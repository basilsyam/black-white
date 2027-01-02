document.querySelectorAll('[data-suggestion-form]').forEach((form) => {
    const type = form.querySelector('[data-suggestion-type]');
    const targetWrap = form.querySelector('[data-suggestion-target]');
    const select = form.querySelector('[data-suggestion-select]');
    const targetId = form.querySelector('[data-suggestion-id]');
    const keywordHint = form.querySelector('[data-suggestion-keyword-hint]');
    const linkedHint = form.querySelector('[data-suggestion-linked-hint]');
    let controller;
    let cache = {};

    const populateSelect = (items) => {
        if (!select) return;
        const previousId = select.dataset.selectedId || targetId.value || '';
        select.replaceChildren();
        const emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = '—';
        select.append(emptyOpt);

        for (const item of items) {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.textContent = item.label || item.term_en || item.term_ar || item.term_he;
            opt.dataset.termAr = item.term_ar || '';
            opt.dataset.termEn = item.term_en || '';
            opt.dataset.termHe = item.term_he || '';
            if (String(item.id) === String(previousId)) {
                opt.selected = true;
            }
            select.append(opt);
        }
    };

    const loadTargets = async (kind) => {
        if (cache[kind]) {
            populateSelect(cache[kind]);
            return;
        }
        controller?.abort();
        controller = new AbortController();
        const url = new URL(form.dataset.targetsUrl, window.location.href);
        url.searchParams.set('type', kind);
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (!response.ok) return;
            const payload = await response.json();
            cache[kind] = payload.targets || [];
            if (type.value === kind) {
                populateSelect(cache[kind]);
            }
        } catch {}
    };

    const syncType = (reset = false) => {
        const linked = type.value !== 'keyword';
        targetWrap.hidden = !linked;
        if (select) select.disabled = !linked;
        targetId.disabled = !linked;
        keywordHint.hidden = linked;
        linkedHint.hidden = !linked;

        if (reset) {
            targetId.value = '';
            if (select) {
                select.value = '';
                select.dataset.selectedId = '';
                select.setCustomValidity('');
            }
        }

        if (linked) {
            loadTargets(type.value);
        }
    };

    type.addEventListener('change', () => syncType(true));

    select?.addEventListener('change', () => {
        const opt = select.selectedOptions[0];
        targetId.value = select.value || '';
        select.setCustomValidity('');
        if (opt && select.value) {
            for (const [locale, key] of [['ar', 'termAr'], ['en', 'termEn'], ['he', 'termHe']]) {
                const input = form.querySelector(`[data-suggestion-term="${locale}"]`);
                if (input) input.value = opt.dataset[key] || '';
            }
        }
    });

    form.addEventListener('submit', (event) => {
        if (type.value !== 'keyword' && !targetId.value) {
            event.preventDefault();
            if (select) {
                select.setCustomValidity(form.dataset.targetRequired);
                select.reportValidity();
                select.focus();
            }
        }
    });

    syncType();
});
