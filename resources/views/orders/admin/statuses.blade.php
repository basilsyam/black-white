<x-admin-layout>
    <div data-os-page data-csrf="{{ csrf_token() }}">
        <div class="cu04-header-bar">
            <h2>{{ __('order.workflow.order_statuses') }}</h2>
        </div>

        <div role="status" aria-live="polite" class="bw-alert" data-os-alert hidden style="margin-block-end:.75rem;"></div>

        <section class="cu04-card" style="margin-block-end:1rem;">
            <form method="post" action="{{ route('admin.order-statuses.store') }}" class="cu04-form-grid">
                @csrf
                <label>{{ __('ui.common.semantics') }}
                    <select name="fulfillment_semantics">
                        <option value="follow_up">{{ __('ui.common.follow_up') }}</option>
                        <option value="confirmed">{{ __('ui.common.confirmed') }}</option>
                    </select>
                </label>
                <label>{{ __('order.name_ar') }}
                    <input name="name_ar" dir="rtl" placeholder="{{ __('order.name_ar') }}" required>
                </label>
                <label>{{ __('order.name_en') }}
                    <input name="name_en" dir="ltr" placeholder="{{ __('order.name_en') }}" required>
                </label>
                <label>{{ __('order.name_he') }}
                    <input name="name_he" dir="rtl" placeholder="{{ __('order.name_he') }}" required>
                </label>
                <label>{{ __('catalog.sort_order') }}
                    <input type="number" name="sort_order" value="100">
                </label>
                <div>
                    <button type="submit" class="promo-btn promo-btn-primary">{{ __('order.save') }}</button>
                </div>
            </form>
        </section>

        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.common.code') }}</th>
                        <th>{{ __('ui.common.semantics') }}</th>
                        <th>{{ __('ui.common.core') }}</th>
                        <th>{{ __('ui.common.arabic') }}</th>
                        <th>{{ __('ui.common.english') }}</th>
                        <th>{{ __('ui.common.hebrew') }}</th>
                        <th>{{ __('ui.common.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($statuses as $st)
                        <tr data-os-row="{{ $st->id }}">
                            <td dir="ltr">{{ $st->code }}</td>
                            <td>
                                <span class="cu04-badge">
                                    {{ __('ui.common.'.$st->fulfillment_semantics) !== 'ui.common.'.$st->fulfillment_semantics ? __('ui.common.'.$st->fulfillment_semantics) : $st->fulfillment_semantics }}
                                </span>
                            </td>
                            <td>{{ $st->is_core ? '🔒' : '—' }}</td>
                            <td data-col-ar>{{ $st->name_ar }}</td>
                            <td data-col-en dir="ltr">{{ $st->name_en }}</td>
                            <td data-col-he>{{ $st->name_he }}</td>
                            <td>
                                <div style="display:flex; flex-wrap:wrap; gap:.35rem; align-items:center;">
                                    <button type="button" class="promo-btn"
                                        data-os-edit
                                        data-url="{{ route('admin.order-statuses.update', $st->id) }}"
                                        data-ar="{{ $st->name_ar }}"
                                        data-en="{{ $st->name_en }}"
                                        data-he="{{ $st->name_he }}"
                                        data-order="{{ $st->sort_order }}">
                                        {{ __('catalog.edit') }}
                                    </button>
                                    @if (! $st->is_core)
                                        @if ($st->trashed())
                                            <form method="post" action="{{ route('admin.order-statuses.restore', $st->id) }}" style="display:inline">
                                                @csrf
                                                <button type="submit" class="promo-btn">{{ __('catalog.restore') }}</button>
                                            </form>
                                        @else
                                            <form method="post" action="{{ route('admin.order-statuses.archive', $st->id) }}" style="display:inline">
                                                @csrf
                                                <button type="submit" class="promo-btn">{{ __('ui.common.archive') }}</button>
                                            </form>
                                        @endif
                                        <form method="post" action="{{ route('admin.order-statuses.destroy', $st->id) }}" style="display:inline" data-os-delete data-no-pending data-confirm="{{ __('catalog.confirm_delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="cu04-btn-danger">{{ __('catalog.delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <dialog data-os-modal style="border:1px solid var(--admin-border,#e2e8f0); border-radius:.85rem; padding:1.25rem; max-width:26rem; width:92%;">
            <form data-os-modal-form data-no-pending>
                <div role="alert" class="bw-alert bw-alert--error" data-os-modal-err hidden style="margin-block-end:.75rem;"></div>
                <div style="display:grid; gap:.65rem;">
                    <label>{{ __('order.name_ar') }} <input name="name_ar" dir="rtl" required data-m-ar></label>
                    <label>{{ __('order.name_en') }} <input name="name_en" dir="ltr" required data-m-en></label>
                    <label>{{ __('order.name_he') }} <input name="name_he" dir="rtl" required data-m-he></label>
                    <label>{{ __('catalog.sort_order') }} <input type="number" name="sort_order" data-m-order></label>
                </div>
                <div style="display:flex; gap:.5rem; justify-content:flex-end; margin-block-start:1rem;">
                    <button type="button" class="promo-btn" data-os-close>{{ __('cu04.close') }}</button>
                    <button type="submit" class="promo-btn promo-btn-primary">{{ __('order.save') }}</button>
                </div>
            </form>
        </dialog>
    </div>

    <script>
    (() => {
        const page = document.querySelector('[data-os-page]');
        if (!page) return;
        const csrf = page.dataset.csrf;
        const alertBox = page.querySelector('[data-os-alert]');
        const modal = page.querySelector('[data-os-modal]');
        const modalForm = page.querySelector('[data-os-modal-form]');
        const modalErr = page.querySelector('[data-os-modal-err]');
        let editUrl = '';
        let editRow = null;

        const showAlert = (msg, type = 'success') => {
            if (!alertBox) return;
            alertBox.className = `bw-alert bw-alert--${type}`;
            alertBox.textContent = msg;
            alertBox.hidden = false;
        };

        page.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-os-edit]');
            if (!btn) return;
            editUrl = btn.dataset.url;
            editRow = btn.closest('tr');
            modalErr.hidden = true;
            modalForm.querySelector('[data-m-ar]').value = btn.dataset.ar || '';
            modalForm.querySelector('[data-m-en]').value = btn.dataset.en || '';
            modalForm.querySelector('[data-m-he]').value = btn.dataset.he || '';
            modalForm.querySelector('[data-m-order]').value = btn.dataset.order || '100';
            modal.showModal();
        });
        modalForm.querySelector('[data-os-close]')?.addEventListener('click', () => modal.close());

        modalForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            modalErr.hidden = true;
            const payload = {
                name_ar: modalForm.querySelector('[data-m-ar]').value.trim(),
                name_en: modalForm.querySelector('[data-m-en]').value.trim(),
                name_he: modalForm.querySelector('[data-m-he]').value.trim(),
                sort_order: Number(modalForm.querySelector('[data-m-order]').value || 100),
            };
            const res = await fetch(editUrl, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(payload),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                modalErr.textContent = Object.values(data.errors || {}).flat().join(' ') || data.message || 'Error';
                modalErr.hidden = false;
                return;
            }
            if (editRow) {
                editRow.querySelector('[data-col-ar]').textContent = payload.name_ar;
                editRow.querySelector('[data-col-en]').textContent = payload.name_en;
                editRow.querySelector('[data-col-he]').textContent = payload.name_he;
                const editBtn = editRow.querySelector('[data-os-edit]');
                if (editBtn) {
                    editBtn.dataset.ar = payload.name_ar;
                    editBtn.dataset.en = payload.name_en;
                    editBtn.dataset.he = payload.name_he;
                    editBtn.dataset.order = String(payload.sort_order);
                }
            }
            modal.close();
        });

        page.addEventListener('submit', async (e) => {
            const del = e.target.closest('[data-os-delete]');
            if (!del) return;
            e.preventDefault();
            if (!confirm(del.dataset.confirm || '')) return;
            const res = await fetch(del.action, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                showAlert(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Error', 'error');
                return;
            }
            del.closest('tr')?.remove();
        });
    })();
    </script>
</x-admin-layout>
