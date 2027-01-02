<x-admin-layout>
    <h2>{{ __('catalog.brands') }}</h2>
    <p><a href="{{ route('admin.brands.create') }}">{{ __('catalog.create') }}</a></p>

    <form method="get" action="{{ route('admin.brands.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}">
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>{{ __('catalog.internal_code') }}</th>
                <th>{{ __('catalog.name_ar') }}</th>
                <th>{{ __('catalog.name_en') }}</th>
                <th>{{ __('catalog.name_he') }}</th>
                <th>{{ __('catalog.sort_order') }}</th>
                <th>{{ __('catalog.is_visible') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($brands as $brand)
                <tr>
                    <td>{{ $brand->internal_code }}</td>
                    <td>{{ $brand->name_ar }}</td>
                    <td>{{ $brand->name_en }}</td>
                    <td><bdi dir="auto">{{ $brand->name_he }}</bdi></td>
                    <td>{{ $brand->sort_order }}</td>
                    <td>{{ $brand->is_visible ? '✓' : '—' }}</td>
                    <td>
                        @if ($brand->trashed())
                            @can('catalog.archive_restore')
                                <form method="post" action="{{ route('admin.brands.restore', $brand->id) }}">
                                    @csrf
                                    <button type="submit">{{ __('catalog.restore') }}</button>
                                </form>
                            @endcan
                        @else
                            <a href="{{ route('admin.brands.edit', $brand) }}">{{ __('catalog.edit') }}</a>
                            @can('catalog.archive_restore')
                                <form method="post" action="{{ route('admin.brands.archive', $brand) }}" onsubmit="return confirm('{{ __('catalog.confirm_archive') }}')">
                                    @csrf
                                    <button type="submit">{{ __('catalog.archive') }}</button>
                                </form>
                                <form method="post" action="{{ route('admin.brands.destroy', $brand) }}" data-brand-delete data-confirm="{{ __('catalog.confirm_delete') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-danger">{{ __('catalog.delete') }}</button>
                                </form>
                            @endcan
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $brands->links() }}
</x-admin-layout>
<div role="alert" class="bw-alert bw-alert--error" data-brand-alert hidden style="margin-block-end:.75rem;"></div>
<script>
document.querySelectorAll('[data-brand-delete]').forEach((form) => {
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!confirm(form.dataset.confirm || '')) return;
        const alertBox = document.querySelector('[data-brand-alert]');
        if (alertBox) { alertBox.hidden = true; alertBox.textContent = ''; }
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch(form.action, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = Object.values(data.errors || {}).flat().join(' ') || data.message || 'Error';
                if (alertBox) { alertBox.textContent = msg; alertBox.hidden = false; }
                return;
            }
            form.closest('tr')?.remove();
        } finally {
            if (btn) btn.disabled = false;
        }
    });
});
</script>
