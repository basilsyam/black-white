<x-admin-layout>
    <div data-missing-images-page>
        <div class="cu04-header-bar">
            <h2>
                {{ __('cu03.missing_images.title') }}
                <span class="cu04-badge" data-missing-count>{{ $products->total() }}</span>
            </h2>
        </div>

        <form method="get" action="{{ route('admin.products.missing-images') }}" data-missing-search-form style="margin-block-end:1rem; display:flex; gap:.5rem; flex-wrap:wrap;">
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('cu04.search') }}" data-missing-search-input>
            <button type="submit" class="promo-btn">{{ __('catalog.search') }}</button>
        </form>

        <div role="status" aria-live="polite" class="bw-alert" data-missing-status hidden style="margin-block-end:.75rem;"></div>

        <div data-missing-list>
            @forelse ($products as $product)
                <article class="admin-panel" data-missing-item="{{ $product->id }}" style="margin-block-end:.75rem; display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-start; justify-content:space-between;">
                    <div>
                        <strong>{{ $product->localized('name') }}</strong>
                        <span>({{ $product->brand?->localized('name') ?? '—' }})</span>
                        @if($product->variants->isNotEmpty())
                            <div><small dir="ltr">{{ $product->variants->pluck('sku')->filter()->implode(', ') }}</small></div>
                        @endif
                        <div style="margin-top:.35rem;">
                            <a href="{{ route('admin.products.show', $product) }}">{{ __('catalog.view') }}</a>
                        </div>
                    </div>
                    <x-admin-image-uploader :action="route('admin.products.images.store', $product)" />
                </article>
            @empty
                <p data-missing-empty>{{ __('cu03.missing_images.empty') }}</p>
            @endforelse
        </div>
        <p data-missing-empty-tpl hidden>{{ __('cu03.missing_images.empty') }}</p>
        {{ $products->links() }}
    </div>

    <script>
    (() => {
        const list = document.querySelector('[data-missing-list]');
        const countEl = document.querySelector('[data-missing-count]');
        const statusEl = document.querySelector('[data-missing-status]');
        const emptyTpl = document.querySelector('[data-missing-empty-tpl]');
        const searchInput = document.querySelector('[data-missing-search-input]');
        const searchForm = document.querySelector('[data-missing-search-form]');

        const showStatus = (msg, type = 'success') => {
            if (!statusEl) return;
            statusEl.className = `bw-alert bw-alert--${type}`;
            statusEl.textContent = msg;
            statusEl.hidden = false;
        };

        // Debounced search without full page reload
        let timer = null;
        const runSearch = async () => {
            if (!searchForm || !list) return;
            const url = new URL(searchForm.action);
            url.searchParams.set('q', searchInput?.value || '');
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return;
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newList = doc.querySelector('[data-missing-list]');
            const newCount = doc.querySelector('[data-missing-count]');
            if (newList) list.replaceChildren(...newList.children);
            if (newCount && countEl) countEl.textContent = newCount.textContent;
            initUploaders(list);
        };
        searchInput?.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(runSearch, 300); });
        searchForm?.addEventListener('submit', (e) => { e.preventDefault(); runSearch(); });

        function initUploaders(scope) {
            scope.querySelectorAll('[data-bw-uploader]').forEach((form) => {
                if (form.dataset.bound === '1') return;
                form.dataset.bound = '1';
                const input = form.querySelector('[data-uploader-input]');
                const previews = form.querySelector('[data-uploader-previews]');
                const submitBtn = form.querySelector('[data-uploader-submit]');
                const msgBox = form.querySelector('[data-uploader-status]');
                let filesList = [];
                let busy = false;

                const renderPreviews = () => {
                    previews.replaceChildren();
                    previews.hidden = filesList.length === 0;
                    filesList.forEach((file, idx) => {
                        const card = document.createElement('div');
                        card.className = 'bw-uploader__thumb';
                        const img = document.createElement('img');
                        img.src = URL.createObjectURL(file);
                        img.alt = '';
                        img.width = 64;
                        img.height = 64;
                        const rm = document.createElement('button');
                        rm.type = 'button';
                        rm.textContent = '×';
                        rm.onclick = () => {
                            filesList.splice(idx, 1);
                            const dt = new DataTransfer();
                            filesList.forEach(f => dt.items.add(f));
                            input.files = dt.files;
                            renderPreviews();
                        };
                        card.append(img, rm);
                        previews.append(card);
                    });
                };

                input?.addEventListener('change', () => {
                    filesList = Array.from(input.files || []);
                    renderPreviews();
                });

                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    if (busy || filesList.length === 0) return;
                    busy = true;
                    submitBtn.disabled = true;
                    if (msgBox) msgBox.hidden = true;
                    try {
                        const fd = new FormData(form);
                        fd.delete('images[]');
                        filesList.forEach(f => fd.append('images[]', f));
                        const res = await fetch(form.action, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json' },
                            body: fd,
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Error');
                        }
                        const card = form.closest('[data-missing-item]');
                        card?.remove();
                        if (countEl) {
                            const next = Math.max(0, (parseInt(countEl.textContent, 10) || 1) - 1);
                            countEl.textContent = String(next);
                            if (next === 0 && emptyTpl) {
                                const p = document.createElement('p');
                                p.textContent = emptyTpl.textContent;
                                list.replaceChildren(p);
                            }
                        }
                        showStatus(data.message || 'OK', 'success');
                    } catch (err) {
                        if (msgBox) {
                            msgBox.className = 'bw-alert bw-alert--error';
                            msgBox.textContent = err.message;
                            msgBox.hidden = false;
                        }
                    } finally {
                        busy = false;
                        submitBtn.disabled = false;
                    }
                });
            });
        }
        initUploaders(document);
    })();
    </script>
</x-admin-layout>
