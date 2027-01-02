<x-admin-layout>
    <div data-inv-page data-csrf="{{ csrf_token() }}"
        data-label-available="{{ __('catalog.in_stock') }}"
        data-label-low="{{ __('catalog.low_stock') }}"
        data-label-out="{{ __('catalog.out_of_stock') }}">
        <div class="cu04-header-bar">
            <h2>{{ __('catalog.inventory') }}</h2>
            @can('stock.view_movements')
                <a class="promo-btn" href="{{ route('admin.inventory.history') }}">{{ __('catalog.inventory_history') }}</a>
            @endcan
        </div>

        <div class="cu04-card" style="margin-block-end:1rem;">
            <div style="display:flex; flex-wrap:wrap; gap:.65rem;">
                <span class="cu04-badge">{{ __('catalog.total_products') }}: <b data-inv-stat="total_products">{{ $summary['total_products'] }}</b></span>
                <span class="cu04-badge">{{ __('catalog.total_variants') }}: <b data-inv-stat="total_variants">{{ $summary['total_variants'] }}</b></span>
                <span class="cu04-badge">{{ __('catalog.total_units') }}: <b data-inv-stat="total_units">{{ $summary['total_units'] }}</b></span>
                <span class="cu04-badge">{{ __('catalog.reserved_qty') }}: <b data-inv-stat="total_reserved">{{ $summary['total_reserved'] }}</b></span>
                <span class="cu04-badge cu04-badge--visible">{{ __('catalog.available_qty') }}: <b data-inv-stat="total_available">{{ $summary['total_available'] }}</b></span>
                <span class="cu04-badge cu04-badge--scheduled">{{ __('catalog.low_stock') }}: <b data-inv-stat="low_stock">{{ $summary['low_stock'] }}</b></span>
                <span class="cu04-badge cu04-badge--hidden">{{ __('catalog.out_of_stock') }}: <b data-inv-stat="out_of_stock">{{ $summary['out_of_stock'] }}</b></span>
            </div>
        </div>

        <form method="get" action="{{ route('admin.inventory.index') }}" data-inv-filter-form style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin-block-end:1rem;">
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('cu04.search') }}" data-inv-search>
            <select name="brand_id">
                <option value="">{{ __('catalog.brands') }}</option>
                @foreach($brands as $b)
                    <option value="{{ $b->id }}" @selected($brandId === $b->id)>{{ $b->localized('name') }}</option>
                @endforeach
            </select>
            <select name="product_type">
                <option value="">{{ __('cu04.type') }}</option>
                @foreach(\App\Models\Product::TYPES as $pt)
                    <option value="{{ $pt }}" @selected($productType === $pt)>{{ __("cu04.type_{$pt}") }}</option>
                @endforeach
            </select>
            <select name="stock_status">
                <option value="">{{ __('ui.common.status') }}</option>
                <option value="available" @selected($stockStatus === 'available')>{{ __('catalog.in_stock') }}</option>
                <option value="low" @selected($stockStatus === 'low')>{{ __('catalog.low_stock') }}</option>
                <option value="out" @selected($stockStatus === 'out')>{{ __('catalog.out_of_stock') }}</option>
            </select>
            <select name="sort">
                <option value="">{{ __('cu04.sort') }}</option>
                <option value="stock_asc" @selected($sort === 'stock_asc')>{{ __('catalog.stock_quantity') }} ↑</option>
                <option value="stock_desc" @selected($sort === 'stock_desc')>{{ __('catalog.stock_quantity') }} ↓</option>
            </select>
            <button type="submit" class="promo-btn">{{ __('catalog.filter') }}</button>
            <a href="{{ route('admin.inventory.index') }}" class="promo-btn">{{ __('catalog.reset_filters') }}</a>
        </form>

        <div role="status" aria-live="polite" class="bw-alert" data-inv-status hidden style="margin-block-end:.75rem;"></div>

        <div style="overflow-x:auto;" data-inv-table-wrap>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('catalog.products') }}</th>
                        <th>{{ __('catalog.brands') }}</th>
                        <th>{{ __('cu04.type') }}</th>
                        <th>{{ __('catalog.variants') }}</th>
                        <th>{{ __('catalog.sku') }}</th>
                        <th>{{ __('catalog.stock_quantity') }}</th>
                        <th>{{ __('catalog.reserved_qty') }}</th>
                        <th>{{ __('catalog.available_qty') }}</th>
                        <th>{{ __('ui.common.status') }}</th>
                        <th>{{ __('ui.common.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($variants as $variant)
                        @php
                            $product = $variant->product;
                            $thumb = $product?->images->first()?->mediaAsset?->url('card');
                            $reserved = (int) ($reservedMap[$variant->id] ?? 0);
                            $available = max(0, (int) $variant->stock_quantity - $reserved);
                            $statusKey = $variant->stock_quantity <= 0 ? 'out' : ($variant->stock_quantity <= $threshold ? 'low' : 'available');
                            $badgeClass = $statusKey === 'out' ? 'cu04-badge--hidden' : ($statusKey === 'low' ? 'cu04-badge--scheduled' : 'cu04-badge--visible');
                            $statusText = $statusKey === 'out' ? __('catalog.out_of_stock') : ($statusKey === 'low' ? __('catalog.low_stock') : __('catalog.in_stock'));
                        @endphp
                        <tr data-inv-row="{{ $variant->id }}">
                            <td>
                                <div style="display:flex; align-items:center; gap:.5rem;">
                                    @if($thumb)
                                        <img src="{{ $thumb }}" width="36" height="36" loading="lazy" alt="" style="border-radius:.35rem; object-fit:cover;">
                                    @endif
                                    @can('stock.adjust')
                                        <button type="button" class="sa-link" style="background:none; border:0; padding:0; cursor:pointer; text-align:start;" data-inv-open="{{ $variant->id }}">
                                            {{ $product?->localized('name') }}
                                        </button>
                                    @else
                                        <span>{{ $product?->localized('name') }}</span>
                                    @endcan
                                </div>
                            </td>
                            <td>{{ $product?->brand?->localized('name') ?? '—' }}</td>
                            <td>{{ $product ? __("cu04.type_{$product->product_type}") : '—' }}</td>
                            <td>{{ $variant->localized('label') }}</td>
                            <td dir="ltr">{{ $variant->sku }}</td>
                            <td data-col-stock>{{ $variant->stock_quantity }}</td>
                            <td data-col-reserved>{{ $reserved }}</td>
                            <td data-col-available>{{ $available }}</td>
                            <td><span class="cu04-badge {{ $badgeClass }}" data-col-badge>{{ $statusText }}</span></td>
                            <td>
                                @can('stock.adjust')
                                    <button type="button" class="promo-btn"
                                        data-inv-open="{{ $variant->id }}"
                                        data-url="{{ route('admin.inventory.adjust', $variant) }}"
                                        data-name="{{ $product?->localized('name') }} ({{ $variant->localized('label') }})"
                                        data-sku="{{ $variant->sku }}"
                                        data-thumb="{{ $thumb ?? '' }}"
                                        data-stock="{{ $variant->stock_quantity }}"
                                        data-reserved="{{ $reserved }}"
                                        data-available="{{ $available }}">
                                        {{ __('catalog.adjust_stock') }}
                                    </button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $variants->links() }}
        </div>

        <dialog data-inv-modal style="border:1px solid var(--admin-border,#e2e8f0); border-radius:.85rem; padding:1.25rem; max-width:28rem; width:92%;">
            <form data-inv-modal-form data-no-pending>
                <div style="display:flex; align-items:center; gap:.65rem; margin-block-end:.75rem;">
                    <img src="" width="44" height="44" alt="" data-modal-thumb hidden style="border-radius:.4rem; object-fit:cover;">
                    <div>
                        <strong data-modal-name></strong>
                        <div><small dir="ltr" data-modal-sku></small></div>
                    </div>
                </div>
                <div style="display:flex; gap:.5rem; flex-wrap:wrap; margin-block-end:.85rem; font-size:.86rem;">
                    <span class="cu04-badge">{{ __('catalog.stock_quantity') }}: <b data-modal-stock>0</b></span>
                    <span class="cu04-badge">{{ __('catalog.reserved_qty') }}: <b data-modal-reserved>0</b></span>
                    <span class="cu04-badge cu04-badge--visible">{{ __('catalog.available_qty') }}: <b data-modal-available>0</b></span>
                </div>
                <div role="alert" class="bw-alert bw-alert--error" data-modal-err hidden style="margin-block-end:.75rem;"></div>
                <div style="display:grid; gap:.65rem;">
                    <label>{{ __('catalog.movement_type') }}
                        <select name="movement_type" required data-modal-type>
                            <option value="addition">{{ __('catalog.movement_types.addition') }}</option>
                            <option value="reduction">{{ __('catalog.movement_types.reduction') }}</option>
                            <option value="correction">{{ __('catalog.movement_types.correction') }}</option>
                        </select>
                    </label>
                    <label>{{ __('catalog.quantity') }}
                        <input type="number" name="quantity" min="0" step="1" required data-modal-qty>
                    </label>
                    <label>{{ __('catalog.reason') }}
                        <input type="text" name="reason" required maxlength="255" data-modal-reason>
                    </label>
                    <div>
                        <small>{{ __('catalog.expected_stock') }}: <strong data-modal-preview>0</strong></small>
                    </div>
                </div>
                <div style="display:flex; gap:.5rem; justify-content:flex-end; margin-block-start:1rem;">
                    <button type="button" class="promo-btn" data-modal-cancel>{{ __('cu04.close') }}</button>
                    <button type="submit" class="promo-btn promo-btn-primary" data-modal-submit>{{ __('catalog.save') }}</button>
                </div>
            </form>
        </dialog>
    </div>

    <script>
    (() => {
        const page = document.querySelector('[data-inv-page]');
        if (!page) return;
        const csrf = page.dataset.csrf;
        const statusBox = page.querySelector('[data-inv-status]');
        const tableWrap = page.querySelector('[data-inv-table-wrap]');
        const filterForm = page.querySelector('[data-inv-filter-form]');
        const searchInput = page.querySelector('[data-inv-search]');
        const modal = page.querySelector('[data-inv-modal]');
        const modalForm = page.querySelector('[data-inv-modal-form]');
        const modalErr = page.querySelector('[data-modal-err]');
        const modalSubmit = page.querySelector('[data-modal-submit]');

        let activeBtn = null;
        let currentUrl = '';
        let currentStock = 0;
        let busy = false;
        let idempotencyKey = '';

        const newUuid = () => (crypto?.randomUUID ? crypto.randomUUID() : String(Date.now()) + '-' + Math.random().toString(16).slice(2));

        const updatePreview = () => {
            const type = modalForm.querySelector('[data-modal-type]').value;
            const qty = parseInt(modalForm.querySelector('[data-modal-qty]').value || '0', 10) || 0;
            let next = currentStock;
            if (type === 'addition') next = currentStock + qty;
            else if (type === 'reduction') next = currentStock - qty;
            else if (type === 'correction') next = qty;
            modalForm.querySelector('[data-modal-preview]').textContent = String(next);
        };

        page.addEventListener('click', (e) => {
            const openBtn = e.target.closest('[data-inv-open]');
            if (!openBtn) return;
            const row = openBtn.closest('tr[data-inv-row]');
            const trigger = row?.querySelector('button[data-url]') || openBtn;
            if (!trigger?.dataset.url) return;

            activeBtn = trigger;
            currentUrl = trigger.dataset.url;
            currentStock = parseInt(trigger.dataset.stock || '0', 10) || 0;
            idempotencyKey = newUuid();

            modalForm.reset();
            modalErr.hidden = true;
            modalForm.querySelector('[data-modal-name]').textContent = trigger.dataset.name || '';
            modalForm.querySelector('[data-modal-sku]').textContent = trigger.dataset.sku || '';
            modalForm.querySelector('[data-modal-stock]').textContent = trigger.dataset.stock || '0';
            modalForm.querySelector('[data-modal-reserved]').textContent = trigger.dataset.reserved || '0';
            modalForm.querySelector('[data-modal-available]').textContent = trigger.dataset.available || '0';
            const thumb = modalForm.querySelector('[data-modal-thumb]');
            if (trigger.dataset.thumb) { thumb.src = trigger.dataset.thumb; thumb.hidden = false; }
            else { thumb.hidden = true; }
            updatePreview();
            modal.showModal();
        });

        modalForm?.querySelector('[data-modal-type]')?.addEventListener('change', updatePreview);
        modalForm?.querySelector('[data-modal-qty]')?.addEventListener('input', updatePreview);
        modalForm?.querySelector('[data-modal-cancel]')?.addEventListener('click', () => modal.close());

        modalForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (busy || !currentUrl) return;
            busy = true;
            modalSubmit.disabled = true;
            modalErr.hidden = true;
            try {
                const payload = {
                    movement_type: modalForm.querySelector('[data-modal-type]').value,
                    quantity: parseInt(modalForm.querySelector('[data-modal-qty]').value || '0', 10),
                    reason: modalForm.querySelector('[data-modal-reason]').value.trim(),
                    idempotency_key: idempotencyKey,
                };
                const res = await fetch(currentUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify(payload),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Error');
                }
                if (data.variant) {
                    const tr = page.querySelector(`tr[data-inv-row="${data.variant.id}"]`);
                    if (tr) {
                        tr.querySelector('[data-col-stock]').textContent = data.variant.stock_quantity;
                        tr.querySelector('[data-col-reserved]').textContent = data.variant.reserved_quantity;
                        tr.querySelector('[data-col-available]').textContent = data.variant.available_quantity;
                        const badge = tr.querySelector('[data-col-badge]');
                        const sk = data.variant.status_key;
                        badge.className = 'cu04-badge ' + (sk === 'out' ? 'cu04-badge--hidden' : (sk === 'low' ? 'cu04-badge--scheduled' : 'cu04-badge--visible'));
                        badge.textContent = page.dataset['label' + sk.charAt(0).toUpperCase() + sk.slice(1)] || sk;
                        if (activeBtn) {
                            activeBtn.dataset.stock = data.variant.stock_quantity;
                            activeBtn.dataset.reserved = data.variant.reserved_quantity;
                            activeBtn.dataset.available = data.variant.available_quantity;
                        }
                    }
                }
                if (data.summary) {
                    Object.entries(data.summary).forEach(([k, v]) => {
                        const el = page.querySelector(`[data-inv-stat="${k}"]`);
                        if (el) el.textContent = String(v);
                    });
                }
                modal.close();
                if (statusBox) {
                    statusBox.className = 'bw-alert bw-alert--success';
                    statusBox.textContent = data.message || 'OK';
                    statusBox.hidden = false;
                }
            } catch (err) {
                modalErr.textContent = err.message;
                modalErr.hidden = false;
            } finally {
                busy = false;
                modalSubmit.disabled = false;
            }
        });

        // AJAX Search & Filter without full page reload
        let timer = null;
        const loadTable = async (url) => {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return;
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nextWrap = doc.querySelector('[data-inv-table-wrap]');
            if (nextWrap) tableWrap.replaceChildren(...nextWrap.children);
            window.history.replaceState({}, '', url);
        };
        const submitFilters = () => {
            const u = new URL(filterForm.action);
            new FormData(filterForm).forEach((v, k) => { if (String(v).trim() !== '') u.searchParams.set(k, String(v)); });
            loadTable(u.toString());
        };
        searchInput?.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(submitFilters, 300); });
        filterForm?.querySelectorAll('select').forEach(s => s.addEventListener('change', submitFilters));
        filterForm?.addEventListener('submit', (e) => { e.preventDefault(); submitFilters(); });
    })();
    </script>
</x-admin-layout>
