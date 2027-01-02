<x-admin-layout>
    <div class="cu03-review-page">
        <div class="cu04-header-bar">
            <h2>{{ __('cu03.import.title') }} — #{{ $operation->id }}</h2>
            <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                <a class="promo-btn" href="{{ route('admin.products.index') }}">{{ __('cu03.import.go_products') }}</a>
                <a class="promo-btn" href="{{ route('admin.products.missing-images') }}">{{ __('cu03.import.go_missing_images') }}</a>
            </div>
        </div>

        <div class="cu04-card" style="margin-block-end:1rem;">
            <p id="cu03-op-summary" style="margin:0; display:flex; flex-wrap:wrap; gap:.65rem; align-items:center;">
                <strong>{{ $operation->original_filename }}</strong>
                <span class="cu04-badge" data-op-status>{{ __("cu03.import.statuses.{$operation->status}") }}</span>
                <span class="cu04-badge">{{ __('ui.common.total') }}: <b data-stat-total>{{ $operation->total_rows }}</b></span>
                <span class="cu04-badge cu04-badge--visible">{{ __('cu03.import.statuses.valid') }}: <b data-stat-valid>{{ $operation->valid_rows }}</b></span>
                <span class="cu04-badge cu04-badge--hidden">{{ __('cu03.import.statuses.invalid') }}: <b data-stat-invalid>{{ $operation->invalid_rows }}</b></span>
                <span class="cu04-badge">{{ __('cu03.import.statuses.approved') }}: <b data-stat-approved>{{ $operation->approved_rows }}</b></span>
                <span class="cu04-badge">{{ __('cu03.import.filter_new') }}: <b>{{ (int) ($allStats->new_count ?? 0) }}</b></span>
                <span class="cu04-badge">{{ __('cu03.import.filter_update') }}: <b>{{ (int) ($allStats->update_count ?? 0) }}</b></span>
                <span class="cu04-badge">{{ __('cu03.import.groups_count') }}: <b>{{ (int) ($allStats->groups_count ?? 0) }}</b></span>
            </p>
        </div>

        <div style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center; justify-content:space-between; margin-block-end:1rem;">
            <form method="get" action="{{ route('admin.products.import-export.show', $operation) }}" style="display:flex; gap:.5rem; flex-wrap:wrap; align-items:center;">
                <select name="filter">
                    @foreach(['all', 'valid', 'invalid', 'new', 'update'] as $f)
                        <option value="{{ $f }}" @selected(($filter ?? 'all') === $f)>{{ __("cu03.import.filter_{$f}") }}</option>
                    @endforeach
                </select>
                <input type="search" name="q" value="{{ $q ?? '' }}" placeholder="{{ __('cu04.search') }}">
                <button type="submit" class="promo-btn">{{ __('ui.common.filter') }}</button>
            </form>

            <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                @can('catalog.approve_imports')
                    <form method="post" action="{{ route('admin.products.import-export.approve', $operation) }}" data-cu03-approve-form data-no-pending data-confirm="{{ __('cu03.import.confirm_approve') }}">
                        @csrf
                        <button type="submit" class="promo-btn promo-btn-primary" data-cu03-approve-btn>{{ __('cu03.import.approve_valid') }}</button>
                    </form>
                @endcan
                @can('catalog.export_products')
                    <a class="promo-btn" href="{{ route('admin.products.import-export.unresolved', $operation) }}">{{ __('cu03.import.export_unresolved') }}</a>
                @endcan
            </div>
        </div>

        <div role="status" aria-live="polite" class="bw-alert" data-cu03-review-status hidden></div>

        <div style="overflow-x:auto;">
            <table data-cu03-preview-table data-csrf="{{ csrf_token() }}"
                data-status-valid="{{ __('cu03.import.statuses.valid') }}"
                data-status-invalid="{{ __('cu03.import.statuses.invalid') }}"
                data-status-approved="{{ __('cu03.import.statuses.approved') }}">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('catalog.sku') }}</th>
                        <th>{{ __('catalog.name_en') }}</th>
                        <th>{{ __('cu03.import.fields.product_type') }}</th>
                        <th>{{ __('catalog.retail_price') }}</th>
                        <th>{{ __('catalog.wholesale_price') }}</th>
                        <th>{{ __('catalog.quantity') }}</th>
                        <th>{{ __('ui.common.status') }}</th>
                        <th>{{ __('ui.common.details') }}</th>
                        <th>{{ __('ui.common.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php($eff = $row->effectiveValues())
                        <tr data-import-row="{{ $row->id }}" data-url="{{ route('admin.products.import-export.rows.update', [$operation, $row]) }}">
                            <td>{{ $row->row_number }}</td>
                            <td><input type="text" data-field="sku" value="{{ $eff['sku'] ?? '' }}" @disabled($row->status === 'approved') dir="ltr" style="width:7.5rem;"></td>
                            <td><input type="text" data-field="name_en" value="{{ $eff['name_en'] ?? '' }}" @disabled($row->status === 'approved') style="width:10rem;"></td>
                            <td>
                                @php($resolvedType = \App\Support\Cu03ExcelContract::resolveProductType($eff['product_type'] ?? ''))
                                <select data-field="product_type" @disabled($row->status === 'approved') style="min-width:7rem;">
                                    <option value="">—</option>
                                    @foreach(\App\Models\Product::TYPES as $ptype)
                                        <option value="{{ \App\Support\Cu03ExcelContract::exportProductType($ptype) }}" @selected($resolvedType === $ptype)>{{ __("cu04.type_{$ptype}") }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td><input type="text" data-field="retail_price" value="{{ $eff['retail_price'] ?? '' }}" @disabled($row->status === 'approved') dir="ltr" style="width:5.5rem;"></td>
                            <td><input type="text" data-field="wholesale_price" value="{{ $eff['wholesale_price'] ?? '' }}" @disabled($row->status === 'approved') dir="ltr" style="width:5.5rem;"></td>
                            <td><input type="text" data-field="added_quantity" value="{{ $eff['added_quantity'] ?? '' }}" @disabled($row->status === 'approved') dir="ltr" style="width:4.5rem;"></td>
                            <td data-row-status>{{ __("cu03.import.statuses.{$row->status}") }}@if($row->is_corrected) * @endif</td>
                            <td>
                                <div data-row-errors>
                                    @foreach ((array) $row->errors as $err)
                                        <div style="color:#b91c1c;">{{ $err }}</div>
                                    @endforeach
                                    @foreach ((array) $row->warnings as $warn)
                                        <div><small>{{ $warn }}</small></div>
                                    @endforeach
                                </div>
                                <details style="margin-top:.35rem;">
                                    <summary style="cursor:pointer; font-size:.82rem;">{{ __('cu03.import.more_fields') }}</summary>
                                    <div class="cu04-form-grid" style="margin-top:.4rem; min-width:26rem;">
                                        <label>{{ __('catalog.brand') }} <input type="text" data-field="brand" value="{{ $eff['brand'] ?? '' }}" @disabled($row->status === 'approved')></label>
                                        <label>{{ __('catalog.categories') }} <input type="text" data-field="main_category" value="{{ $eff['main_category'] ?? '' }}" @disabled($row->status === 'approved')></label>
                                        <label>{{ __('cu03.import.fields.classification_1') }} <input type="text" data-field="classification_1" value="{{ $eff['classification_1'] ?? '' }}" @disabled($row->status === 'approved') style="min-width:12rem;"></label>
                                        <label>{{ __('cu03.import.fields.classification_2') }} <input type="text" data-field="classification_2" value="{{ $eff['classification_2'] ?? '' }}" @disabled($row->status === 'approved') style="min-width:12rem;"></label>
                                        <label>{{ __('cu03.import.fields.classification_3') }} <input type="text" data-field="classification_3" value="{{ $eff['classification_3'] ?? '' }}" @disabled($row->status === 'approved') style="min-width:12rem;"></label>
                                        <label>{{ __('cu03.import.fields.classification_4') }} <input type="text" data-field="classification_4" value="{{ $eff['classification_4'] ?? '' }}" @disabled($row->status === 'approved') style="min-width:12rem;"></label>
                                        <label>{{ __('cu03.import.fields.home_sections') }} <input type="text" data-field="home_sections" value="{{ $eff['home_sections'] ?? '' }}" @disabled($row->status === 'approved') style="min-width:12rem;"></label>
                                        <label>{{ __('cu03.import.fields.barcode') }} <input type="text" data-field="barcode" value="{{ $eff['barcode'] ?? '' }}" @disabled($row->status === 'approved') dir="ltr"></label>
                                    </div>
                                </details>
                            </td>
                            <td>
                                @if ($row->status !== 'approved')
                                    <button type="button" class="promo-btn" data-save-row>{{ __('catalog.save') }}</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    </div>

    <script>
        (function () {
            const table = document.querySelector('[data-cu03-preview-table]');
            const statusMsg = document.querySelector('[data-cu03-review-status]');
            if (!table) return;
            const csrf = table.dataset.csrf;
            const statusLabel = (s) => table.dataset['status' + s.charAt(0).toUpperCase() + s.slice(1)] || s;

            table.addEventListener('click', async function (e) {
                const btn = e.target.closest('[data-save-row]');
                if (!btn) return;
                const tr = btn.closest('tr[data-import-row]');
                const values = {};
                tr.querySelectorAll('[data-field]').forEach(el => { values[el.dataset.field] = el.value; });
                btn.disabled = true;
                try {
                    const res = await fetch(tr.dataset.url, {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ values }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.row) {
                        tr.querySelector('[data-row-status]').textContent = statusLabel(data.row.status) + ' *';
                        const errCell = tr.querySelector('[data-row-errors]');
                        errCell.innerHTML = '';
                        (data.row.errors || []).forEach(msg => {
                            const d = document.createElement('div'); d.style.color = '#b91c1c'; d.textContent = msg; errCell.appendChild(d);
                        });
                        if (data.operation) {
                            const op = data.operation;
                            document.querySelector('[data-stat-total]').textContent = op.total_rows;
                            document.querySelector('[data-stat-valid]').textContent = op.valid_rows;
                            document.querySelector('[data-stat-invalid]').textContent = op.invalid_rows;
                            document.querySelector('[data-stat-approved]').textContent = op.approved_rows;
                        }
                    }
                } finally { btn.disabled = false; }
            });

            const approveForm = document.querySelector('[data-cu03-approve-form]');
            const approveBtn = document.querySelector('[data-cu03-approve-btn]');
            let approving = false;
            if (approveForm && approveBtn) {
                approveForm.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    if (approving || !confirm(approveForm.dataset.confirm || '')) return;
                    approving = true;
                    approveBtn.disabled = true;
                    try {
                        const res = await fetch(approveForm.action, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) throw new Error(data.message || 'Error');
                        if (data.result && statusMsg) {
                            const r = data.result;
                            statusMsg.className = 'bw-alert bw-alert--success';
                            statusMsg.textContent = `${statusLabel('approved')}: ${r.approved} | ${statusLabel('invalid')}: ${r.failed} (${r.skipped})`;
                            statusMsg.hidden = false;
                        }
                        if (data.operation) {
                            const op = data.operation;
                            document.querySelector('[data-stat-valid]').textContent = op.valid_rows;
                            document.querySelector('[data-stat-invalid]').textContent = op.invalid_rows;
                            document.querySelector('[data-stat-approved]').textContent = op.approved_rows;
                        }
                    } catch (err) {
                        if (statusMsg) {
                            statusMsg.className = 'bw-alert bw-alert--error';
                            statusMsg.textContent = err.message;
                            statusMsg.hidden = false;
                        }
                    } finally {
                        approving = false;
                        approveBtn.disabled = false;
                    }
                });
            }
        })();
    </script>
</x-admin-layout>
