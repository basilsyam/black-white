<x-admin-layout>
    @can('promotions.manage_discounts')
        <a href="{{ route('admin.offers.create', ['product_id' => $product->id]) }}" data-quick-offer data-close="{{ __('f01.close') }}" data-error="{{ __('ui.common.error') }}">{{ __('f07.quick') }}</a>
    @endcan
    <h2>{{ $product->localized('name') }} ({{ $product->internal_code }})</h2>
    <p>
        <a href="{{ route('admin.products.edit', $product) }}">{{ __('catalog.edit') }}</a>
        <form method="post" action="{{ route('admin.products.duplicate', $product) }}">
            @csrf
            <button type="submit">{{ __('catalog.duplicate') }}</button>
        </form>
        @can('catalog.archive_restore')
            <form method="post" action="{{ route('admin.products.archive', $product) }}" onsubmit="return confirm('{{ __('catalog.confirm_archive') }}')">
                @csrf
                <button type="submit">{{ __('catalog.archive') }}</button>
            </form>
        @endcan
    </p>

    @can('catalog.publish')
        <section>
            <h3>{{ __('catalog.publication_status') }}: {{ __("catalog.statuses.{$product->publication_status}") }}</h3>
            <form method="post" action="{{ route('admin.products.publish', $product) }}">
                @csrf
                @method('PATCH')
                <select name="publication_status">
                    @foreach (\App\Models\Product::PUBLICATION_STATUSES as $status)
                        <option value="{{ $status }}" @selected($product->publication_status === $status)>{{ __("catalog.statuses.{$status}") }}</option>
                    @endforeach
                </select>
                <input type="datetime-local" name="published_at" value="{{ $product->published_at?->format('Y-m-d\TH:i') }}">
                <button type="submit">{{ __('catalog.publish') }}</button>
            </form>
        </section>
    @endcan

    <section>
        <h3>{{ __('catalog.variants') }}</h3>
        <table>
            <thead>
                <tr>
                    <th>{{ __('catalog.sku') }}</th>
                    <th>{{ __('catalog.label_ar') }}</th>
                    <th>{{ __('catalog.retail_price') }}</th>
                    <th>{{ __('catalog.wholesale_price') }}</th>
                    <th>{{ __('catalog.stock_quantity') }}</th>
                    <th>{{ __('catalog.is_active') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($product->variants as $variant)
                    <tr>
                        <td>{{ $variant->sku }}</td>
                        <td>{{ $variant->localized('label') }}</td>
                        <td>{{ \App\Support\Money::fromAgorot($variant->retail_price_agorot) }}</td>
                        <td>{{ \App\Support\Money::fromAgorot($variant->wholesale_price_agorot) }}</td>
                        <td>{{ $variant->stock_quantity }}</td>
                        <td>{{ $variant->is_active ? '✓' : '—' }}</td>
                        <td>
                            <form method="post" action="{{ route('admin.variants.destroy', $variant) }}" onsubmit="return confirm('{{ __('catalog.confirm_archive') }}')">
                                @csrf
                                @method('DELETE')
                                <button type="submit">{{ __('catalog.archive') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h4>{{ __('catalog.create') }} — {{ __('catalog.variants') }}</h4>
        <form method="post" action="{{ route('admin.products.variants.store', $product) }}">
            @csrf
            <input name="sku" placeholder="{{ __('catalog.sku') }}" required>
            <input name="label_ar" placeholder="{{ __('catalog.label_ar') }}" required>
            <input name="label_en" placeholder="{{ __('catalog.label_en') }}" required>
            <input name="label_he" placeholder="{{ __('catalog.label_he') }}" required>
            <input name="retail_price" placeholder="{{ __('catalog.retail_price') }}" required>
            <input name="wholesale_price" placeholder="{{ __('catalog.wholesale_price') }}" required>
            <input type="hidden" name="is_active" value="1">
            <button type="submit">{{ __('catalog.save') }}</button>
        </form>
    </section>

    @can('catalog.manage_media')
        <section data-product-media-section data-csrf="{{ csrf_token() }}"
            data-primary-label="{{ __('media.primary') }}"
            data-set-primary-label="{{ __('media.set_primary') }}"
            data-delete-label="{{ __('media.delete') }}"
            data-confirm-delete="{{ __('catalog.confirm_delete') }}">
            <h3>{{ __('media.product_images') }}</h3>
            <div role="status" aria-live="polite" class="bw-alert" data-media-status hidden style="margin-block-end:.75rem;"></div>
            <x-admin-image-uploader :action="route('admin.products.images.store', $product)" :variants="$product->variants" :show-alts="true" />

            <ul class="admin-media-grid" data-admin-media-order>
                @foreach ($product->images as $img)
                    <li draggable="true" data-image-id="{{ $img->id }}" class="bw-media-card">
                        @if ($img->url('card'))
                            <div class="admin-media-preview">
                                <img src="{{ $img->url('card') }}" srcset="{{ $img->srcset() }}"
                                    sizes="(max-width: 640px) 50vw, 12rem"
                                    alt="{{ $img->localized('alt') ?? $product->localized('name') }}" width="120" height="120" loading="lazy" decoding="async">
                            </div>
                        @endif
                        <div class="bw-media-card__actions">
                            <span class="cu04-badge cu04-badge--visible" data-primary-badge @if(! $img->is_primary) hidden @endif>{{ __('media.primary') }}</span>
                            <form method="post" action="{{ route('admin.products.images.primary', [$product, $img]) }}" data-media-primary-form data-no-pending @if($img->is_primary) hidden @endif>
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="promo-btn">{{ __('media.set_primary') }}</button>
                            </form>
                            <form method="post" action="{{ route('admin.images.destroy', $img) }}" data-media-delete-form data-no-pending>
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="cu04-btn-danger">{{ __('media.delete') }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            <form method="post" action="{{ route('admin.products.images.reorder', $product) }}" data-admin-media-order-form data-no-pending>
                @csrf
                @method('PATCH')
                <div data-admin-media-order-inputs></div>
                <button type="submit" class="promo-btn" data-save-order-btn disabled>{{ __('media.save_order') }}</button>
            </form>
        </section>
        <script>
        (() => {
            const sec = document.querySelector('[data-product-media-section]');
            if (!sec) return;
            const csrf = sec.dataset.csrf;
            const grid = sec.querySelector('[data-admin-media-order]');
            const orderForm = sec.querySelector('[data-admin-media-order-form]');
            const saveOrderBtn = sec.querySelector('[data-save-order-btn]');
            const statusBox = sec.querySelector('[data-media-status]');
            const uploader = sec.querySelector('[data-bw-uploader]');

            const notify = (msg, type = 'success') => {
                if (!statusBox) return;
                statusBox.className = `bw-alert bw-alert--${type}`;
                statusBox.textContent = msg;
                statusBox.hidden = false;
            };

            let initialOrder = [...grid.querySelectorAll('[data-image-id]')].map(li => li.dataset.imageId).join(',');
            const syncOrderState = () => {
                const items = [...grid.querySelectorAll('[data-image-id]')];
                const cur = items.map(li => li.dataset.imageId).join(',');
                if (saveOrderBtn) saveOrderBtn.disabled = (items.length === 0 || items.length === 1 || cur === initialOrder);
            };
            syncOrderState();

            // Uploader preview & AJAX upload
            if (uploader) {
                const input = uploader.querySelector('[data-uploader-input]');
                const previews = uploader.querySelector('[data-uploader-previews]');
                const submitBtn = uploader.querySelector('[data-uploader-submit]');
                let filesList = [];
                let busy = false;
                const renderPreviews = () => {
                    previews.replaceChildren();
                    previews.hidden = filesList.length === 0;
                    filesList.forEach((f, idx) => {
                        const d = document.createElement('div');
                        d.className = 'bw-uploader__thumb';
                        const img = document.createElement('img');
                        img.src = URL.createObjectURL(f); img.alt = ''; img.width = 64; img.height = 64;
                        const rm = document.createElement('button');
                        rm.type = 'button'; rm.textContent = '×';
                        rm.onclick = () => {
                            filesList.splice(idx, 1);
                            const dt = new DataTransfer();
                            filesList.forEach(x => dt.items.add(x));
                            input.files = dt.files;
                            renderPreviews();
                        };
                        d.append(img, rm); previews.append(d);
                    });
                };
                input?.addEventListener('change', () => { filesList = Array.from(input.files || []); renderPreviews(); });
                uploader.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    if (busy || filesList.length === 0) return;
                    busy = true; submitBtn.disabled = true;
                    try {
                        const fd = new FormData(uploader);
                        fd.delete('images[]');
                        filesList.forEach(f => fd.append('images[]', f));
                        const res = await fetch(uploader.action, { method: 'POST', headers: { 'Accept': 'application/json' }, body: fd });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Error');
                        (data.images || []).forEach(img => {
                            const li = document.createElement('li');
                            li.draggable = true; li.dataset.imageId = img.id; li.className = 'bw-media-card';
                            li.innerHTML = `<div class="admin-media-preview"><img src="${img.url}" width="120" height="120" loading="lazy" alt=""></div>
                                <div class="bw-media-card__actions">
                                    <span class="cu04-badge cu04-badge--visible" data-primary-badge ${img.is_primary ? '' : 'hidden'}>${sec.dataset.primaryLabel}</span>
                                    <form method="post" action="${img.primary_url}" data-media-primary-form data-no-pending ${img.is_primary ? 'hidden' : ''}>
                                        <button type="submit" class="promo-btn">${sec.dataset.setPrimaryLabel}</button>
                                    </form>
                                    <form method="post" action="${img.destroy_url}" data-media-delete-form data-no-pending>
                                        <button type="submit" class="cu04-btn-danger">${sec.dataset.deleteLabel}</button>
                                    </form>
                                </div>`;
                            grid.append(li);
                        });
                        filesList = []; input.value = ''; renderPreviews();
                        initialOrder = [...grid.querySelectorAll('[data-image-id]')].map(li => li.dataset.imageId).join(',');
                        syncOrderState();
                        notify(data.message || 'OK', 'success');
                    } catch (err) { notify(err.message, 'error'); }
                    finally { busy = false; submitBtn.disabled = false; }
                });
            }

            // Set primary & Delete via AJAX without reload
            sec.addEventListener('submit', async (e) => {
                const pForm = e.target.closest('[data-media-primary-form]');
                if (pForm) {
                    e.preventDefault();
                    const res = await fetch(pForm.action, { method: 'PATCH', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
                    if (res.ok) {
                        grid.querySelectorAll('[data-image-id]').forEach(li => {
                            const isThis = li.contains(pForm);
                            li.querySelector('[data-primary-badge]').hidden = !isThis;
                            li.querySelector('[data-media-primary-form]').hidden = isThis;
                        });
                    }
                    return;
                }
                const dForm = e.target.closest('[data-media-delete-form]');
                if (dForm) {
                    e.preventDefault();
                    if (!confirm(sec.dataset.confirmDelete || '')) return;
                    const res = await fetch(dForm.action, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok) {
                        dForm.closest('[data-image-id]')?.remove();
                        if (data.primary_id) {
                            const pLi = grid.querySelector(`[data-image-id="${data.primary_id}"]`);
                            if (pLi) {
                                pLi.querySelector('[data-primary-badge]').hidden = false;
                                pLi.querySelector('[data-media-primary-form]').hidden = true;
                            }
                        }
                        initialOrder = [...grid.querySelectorAll('[data-image-id]')].map(li => li.dataset.imageId).join(',');
                        syncOrderState();
                        notify(data.message || 'OK', 'success');
                    }
                }
            });

            grid?.addEventListener('drop', () => setTimeout(syncOrderState, 0));
            orderForm?.addEventListener('submit', async (e) => {
                e.preventDefault();
                const order = [...grid.querySelectorAll('[data-image-id]')].map(li => Number(li.dataset.imageId));
                saveOrderBtn.disabled = true;
                const res = await fetch(orderForm.action, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ order }),
                });
                if (res.ok) {
                    initialOrder = order.join(',');
                    syncOrderState();
                } else {
                    saveOrderBtn.disabled = false;
                }
            });
        })();
        </script>
    @endcan
</x-admin-layout>
