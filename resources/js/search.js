document.querySelectorAll('[data-live-search]').forEach((root) => {
    const input = root.querySelector('[data-search-input]');
    const clearBtn = root.querySelector('[data-search-clear]');
    const panel = root.querySelector('[data-search-panel]');
    const suggestionsUrl = root.dataset.suggestionsUrl;
    const autocompleteUrl = root.dataset.autocompleteUrl;
    const debounceMs = Number(root.dataset.debounce || 300);

    if (!input || !panel || !suggestionsUrl || !autocompleteUrl) return;

    let debounceTimer = null;
    let controller = null;
    let requestSeq = 0;

    const renderSuggestions = async () => {
        const seq = ++requestSeq;
        controller?.abort();
        controller = new AbortController();

        try {
            const res = await fetch(suggestionsUrl, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (!res.ok || seq !== requestSeq) return;
            const data = await res.json();
            if (seq !== requestSeq) return;

            const items = data.suggestions || [];
            panel.innerHTML = '';
            if (items.length === 0) {
                panel.hidden = true;
                return;
            }
            const ul = document.createElement('ul');
            items.forEach((item) => {
                const li = document.createElement('li');
                const a = document.createElement('a');
                a.href = item.url;
                a.textContent = item.term;
                li.appendChild(a);
                ul.appendChild(li);
            });
            panel.appendChild(ul);
            panel.hidden = false;
        } catch (err) {
            if (err.name !== 'AbortError') panel.hidden = true;
        }
    };

    const renderAutocomplete = async (query) => {
        const seq = ++requestSeq;
        controller?.abort();
        controller = new AbortController();

        panel.textContent = root.dataset.loadingText || 'Searching...';
        panel.hidden = false;

        try {
            const url = `${autocompleteUrl}?q=${encodeURIComponent(query)}`;
            const res = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (!res.ok) throw new Error('Search failed');
            const data = await res.json();
            if (seq !== requestSeq) return;

            const products = data.results?.products || [];
            panel.innerHTML = '';

            if (products.length === 0) {
                panel.textContent = root.dataset.emptyText || 'No results';
                return;
            }

            const ul = document.createElement('ul');
            products.forEach((item) => {
                const li = document.createElement('li');
                const a = document.createElement('a');
                a.href = item.url;
                a.textContent = `${item.name}${item.price ? ` — ${item.price} ILS` : ''}`;
                li.appendChild(a);
                ul.appendChild(li);
            });
            panel.appendChild(ul);
        } catch (err) {
            if (err.name === 'AbortError' || seq !== requestSeq) return;
            panel.textContent = root.dataset.errorText || 'Search error';
        }
    };

    input.addEventListener('focus', () => {
        if (input.value.trim() === '') renderSuggestions();
    });

    input.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        const q = input.value.trim();
        if (q === '') {
            controller?.abort();
            renderSuggestions();
            return;
        }
        debounceTimer = setTimeout(() => renderAutocomplete(q), debounceMs);
    });

    clearBtn?.addEventListener('click', () => {
        input.value = '';
        controller?.abort();
        renderSuggestions();
        input.focus();
    });

    root.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') panel.hidden = true;
    });
});
