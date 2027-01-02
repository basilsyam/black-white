<x-admin-layout>
    <div class="cu03-ie-page">
        <div class="cu04-header-bar">
            <h2>{{ __('cu03.import.title') }}</h2>
            @can('catalog.manage_media')
                <a class="promo-btn" href="{{ route('admin.products.missing-images') }}">{{ __('cu03.missing_images.title') }}</a>
            @endcan
        </div>

        <div role="status" aria-live="polite" class="bw-alert" data-ie-status hidden></div>

        <div class="cu04-cards-grid">
            @can('catalog.export_products')
                <section class="cu04-card">
                    <h3 class="cu04-card-title">{{ __('ui.common.export') ?? 'تصدير المنتجات' }}</h3>
                    <div>
                        <a class="promo-btn" href="{{ route('admin.products.import-export.template') }}" data-ie-download>{{ __('cu03.import.download_template') }}</a>
                    </div>
                    <form method="post" action="{{ route('admin.products.import-export.export') }}" data-ie-export-form data-no-pending class="cu04-form-grid">
                        @csrf
                        <label>{{ __('cu03.import.export_mode') ?? 'نوع التصدير' }}
                            <select name="mode">
                                <option value="zero_stock" selected>{{ __('cu03.import.export_zero') }}</option>
                                <option value="actual_stock">{{ __('cu03.import.export_actual') }}</option>
                            </select>
                        </label>
                        <label>{{ __('catalog.audience') ?? 'جمهور المنتجات' }}
                            <select name="audience">
                                <option value="">{{ __('ui.common.all') }}</option>
                                <option value="retail">{{ __('cu03.retail') }}</option>
                                <option value="wholesale">{{ __('cu03.wholesale') }}</option>
                                <option value="both">{{ __('cu03.both') }}</option>
                            </select>
                        </label>
                        <label>{{ __('ui.common.status') }}
                            <select name="status">
                                <option value="">{{ __('ui.common.all') }}</option>
                                <option value="draft">{{ __('catalog.statuses.draft') }}</option>
                                <option value="published">{{ __('catalog.statuses.published') }}</option>
                            </select>
                        </label>
                        <label>{{ __('cu04.type') }}
                            <select name="product_type">
                                <option value="">{{ __('ui.common.all') }}</option>
                                @foreach(\App\Models\Product::TYPES as $type)
                                    <option value="{{ $type }}">{{ __("cu04.type_{$type}") }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div>
                            <button type="submit" class="promo-btn promo-btn-primary" data-ie-export-btn>{{ __('ui.common.download') }}</button>
                        </div>
                    </form>
                    <small class="admin-note">
                        {{ __('cu03.import.export_zero') }}: آمن للتعديل وإعادة الاستيراد دون زيادة المخزون. |
                        {{ __('cu03.import.export_actual') }}: لأغراض الجرد فقط — إعادة استيراده تضيف الكميات للمخزون الحالي.
                    </small>
                </section>
            @endcan

            @can('catalog.import_products')
                <section class="cu04-card">
                    <h3 class="cu04-card-title">{{ __('cu03.import.upload_xlsx') }}</h3>
                    <form method="post" action="{{ route('admin.products.import-export.upload') }}" enctype="multipart/form-data" data-ie-upload-form>
                        @csrf
                        <div class="cu04-form-grid cu04-form-grid--2" style="align-items:center;">
                            <label style="min-width:0; overflow:hidden;">
                                <input type="file" name="file" accept=".xlsx" required data-ie-file style="max-width:100%;">
                            </label>
                            <div data-ie-file-info hidden class="cu04-selected-item">
                                <span data-ie-file-name></span>
                                <button type="button" data-ie-file-clear>×</button>
                            </div>
                        </div>
                        <label class="cu04-check" data-ie-reimport-wrap hidden style="margin-block:.65rem;">
                            <input type="checkbox" name="confirm_reimport" value="1">
                            <span>تأكيد إعادة الاستيراد (تحذير: إذا كان الملف يحتوي على مخزون فعلي، ستُضاف الكميات للمخزون الحالي)</span>
                        </label>
                        <button type="submit" class="promo-btn promo-btn-primary" data-ie-upload-btn>{{ __('cu03.import.upload_xlsx') }}</button>
                    </form>
                </section>
            @endcan
        </div>

        @if ($operations instanceof \Illuminate\Contracts\Pagination\Paginator && $operations->count() > 0)
            <table style="margin-block-start:1.25rem;">
                <thead>
                    <tr>
                        <th>{{ __('ui.common.id') }}</th>
                        <th>{{ __('ui.common.name') }}</th>
                        <th>{{ __('ui.common.status') }}</th>
                        <th>{{ __('ui.common.total') }}</th>
                        <th>{{ __('ui.common.created_at') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($operations as $op)
                        <tr>
                            <td><a href="{{ route('admin.products.import-export.show', $op) }}">#{{ $op->id }}</a></td>
                            <td>{{ $op->original_filename }}</td>
                            <td>{{ $op->status }}</td>
                            <td>{{ $op->approved_rows }} / {{ $op->valid_rows }} / {{ $op->invalid_rows }} ({{ $op->total_rows }})</td>
                            <td><bdi dir="ltr">{{ $op->created_at }}</bdi></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $operations->links() }}
        @endif
    </div>

    <script>
    (() => {
        const statusEl = document.querySelector('[data-ie-status]');
        const setStatus = (msg, type = 'success') => {
            if (!statusEl) return;
            if (!msg) { statusEl.hidden = true; statusEl.textContent = ''; statusEl.className = 'bw-alert'; return; }
            statusEl.className = `bw-alert bw-alert--${type}`;
            statusEl.textContent = msg;
            statusEl.hidden = false;
        };

        const exportForm = document.querySelector('[data-ie-export-form]');
        const exportBtn = document.querySelector('[data-ie-export-btn]');
        let exporting = false;

        if (exportForm && exportBtn) {
            exportForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (exporting) return;
                exporting = true;
                const origText = exportBtn.textContent;
                exportBtn.disabled = true;
                exportBtn.textContent = '...';
                setStatus('');
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 45000);
                try {
                    const res = await fetch(exportForm.action, {
                        method: 'POST',
                        body: new FormData(exportForm),
                        signal: controller.signal,
                    });
                    if (!res.ok) {
                        throw new Error('تعذر تنزيل الملف. يرجى المحاولة مرة أخرى.');
                    }
                    const blob = await res.blob();
                    const cd = res.headers.get('Content-Disposition') || '';
                    const match = cd.match(/filename="?([^";]+)"?/i);
                    const filename = match ? match[1] : 'bw-products-export.xlsx';
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = filename;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                    setStatus('تم تنزيل الملف بنجاح.');
                } catch (err) {
                    setStatus(err.name === 'AbortError' ? 'انتهت مهلة التنزيل.' : (err.message || 'حدث خطأ أثناء التنزيل.'), 'error');
                } finally {
                    clearTimeout(timer);
                    exporting = false;
                    delete exportForm.dataset.submitting;
                    exportBtn.disabled = false;
                    exportBtn.classList.remove('is-pending');
                    exportBtn.removeAttribute('aria-busy');
                    exportBtn.textContent = origText;
                }
            });
        }

        const fileInput = document.querySelector('[data-ie-file]');
        const fileInfo = document.querySelector('[data-ie-file-info]');
        const fileNameEl = document.querySelector('[data-ie-file-name]');
        const fileClear = document.querySelector('[data-ie-file-clear]');
        const reimportWrap = document.querySelector('[data-ie-reimport-wrap]');
        const uploadForm = document.querySelector('[data-ie-upload-form]');
        const uploadBtn = document.querySelector('[data-ie-upload-btn]');

        if (fileInput && fileInfo && fileNameEl) {
            fileInput.addEventListener('change', () => {
                const f = fileInput.files?.[0];
                if (!f) {
                    fileInfo.hidden = true;
                    if (reimportWrap) reimportWrap.hidden = true;
                    return;
                }
                const kb = (f.size / 1024).toFixed(1);
                fileNameEl.textContent = `${f.name} (${kb} KB)`;
                fileInfo.hidden = false;
                if (reimportWrap) reimportWrap.hidden = false;
            });
            fileClear?.addEventListener('click', () => {
                fileInput.value = '';
                fileInfo.hidden = true;
                if (reimportWrap) reimportWrap.hidden = true;
            });
        }
        if (uploadForm && uploadBtn) {
            let uploading = false;
            uploadForm.addEventListener('submit', (e) => {
                if (!fileInput?.files?.length) {
                    e.preventDefault();
                    setStatus('يرجى اختيار ملف XLSX أولاً.', 'warning');
                    return;
                }
                if (uploading) { e.preventDefault(); return; }
                uploading = true;
                uploadBtn.disabled = true;
            });
        }
    })();
    </script>
</x-admin-layout>
