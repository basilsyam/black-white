<x-admin-layout :title="__('order.delivery_regions')">
    <h2>{{ __('order.delivery_regions') }}</h2>

    <div data-region-feedback hidden></div>

    <fieldset style="margin-block:1rem;padding:1rem;border:1px solid var(--admin-border,#e2ddd5);border-radius:.75rem;">
        <legend><strong>+ {{ __('catalog.create') }}</strong></legend>
        <form method="post" action="{{ route('admin.delivery-regions.store') }}" class="cu03-form-grid" data-region-form data-region-create>
            @csrf
            @foreach (['ar', 'en', 'he'] as $loc)
                <label>
                    <span>{{ __("order.name_$loc") }} *</span>
                    <input name="name_{{ $loc }}" required>
                </label>
            @endforeach
            <label>
                <span>{{ __('order.delivery_fee') }} *</span>
                <input name="delivery_fee" value="0.00" required>
            </label>
            <label>
                <span>{{ __('order.sort_order') }}</span>
                <input type="number" name="sort_order" value="0" min="0">
            </label>
            <label style="align-self:end;">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" checked>
                <span>{{ __('order.active') }}</span>
            </label>
            <div style="align-self:end;">
                <button type="submit">{{ __('order.save') }}</button>
            </div>
        </form>
    </fieldset>

    <div style="display:grid;gap:.85rem;" data-regions-list>
        @foreach ($regions as $region)
            <form method="post" action="{{ route('admin.delivery-regions.update', $region) }}" class="cu03-variant-card" data-region-form>
                @csrf
                @method('PATCH')
                <div class="cu03-variant-head">
                    <strong>{{ $region->localized('name') }}</strong>
                    <span class="cu03-stock-badge">{{ $region->is_active ? __('accounts.active') : __('accounts.inactive') }}</span>
                </div>
                <div class="cu03-form-grid">
                    @foreach (['ar', 'en', 'he'] as $loc)
                        <label>
                            <span>{{ __("order.name_$loc") }} *</span>
                            <input name="name_{{ $loc }}" value="{{ $region->{"name_$loc"} }}" required>
                        </label>
                    @endforeach
                    <label>
                        <span>{{ __('order.delivery_fee') }} *</span>
                        <input name="delivery_fee" value="{{ \App\Support\Money::fromAgorot($region->delivery_fee_agorot) }}" required>
                    </label>
                    <label>
                        <span>{{ __('order.sort_order') }}</span>
                        <input type="number" name="sort_order" value="{{ $region->sort_order }}" min="0">
                    </label>
                    <label style="align-self:end;">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked($region->is_active)>
                        <span>{{ __('order.active') }}</span>
                    </label>
                    <div style="align-self:end;">
                        <button type="submit">{{ __('order.save') }}</button>
                    </div>
                </div>
            </form>
        @endforeach
    </div>

    <script>
        (function () {
            const feedback = document.querySelector('[data-region-feedback]');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            document.querySelectorAll('[data-region-form]').forEach((form) => {
                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const btn = form.querySelector('button[type="submit"]');
                    if (btn) btn.disabled = true;
                    try {
                        const res = await fetch(form.action, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: new FormData(form),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && feedback) {
                            feedback.className = 'cu03-alert-ok';
                            feedback.textContent = data.message || '';
                            feedback.hidden = false;
                            if (form.hasAttribute('data-region-create')) {
                                window.location.reload();
                            }
                        } else if (feedback) {
                            const err = data?.errors ? Object.values(data.errors).flat()[0] : (data?.message || 'Error');
                            feedback.className = 'cu03-alert-warn';
                            feedback.textContent = String(err);
                            feedback.hidden = false;
                        }
                    } finally {
                        if (btn) btn.disabled = false;
                    }
                });
            });
        })();
    </script>
</x-admin-layout>
