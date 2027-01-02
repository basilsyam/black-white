<x-admin-layout :title="__('f18.settings.title')">
    <section class="f16-staff-page">
        <header class="f16-staff-header">
            <div>
                <h1>{{ __('f18.settings.title') }}</h1>
                <p class="f16-staff-sub">{{ __('f18.settings.subtitle') }}</p>
            </div>
        </header>

        <section class="f16-staff-list-pane">
            <div class="bw-alert" data-ws-feedback hidden role="status" aria-live="polite" style="margin-bottom:.75rem;"></div>
            <form class="f16-staff-form" method="post" action="{{ route('admin.wholesale-settings.update') }}" data-wholesale-settings-form data-no-pending data-error="{{ __('ui.common.error') }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="version" value="{{ $setting->version }}">

                <label class="f15-checkbox">
                    <input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $setting->is_enabled))>
                    <span>{{ __('f18.settings.enable_label') }}</span>
                </label>

                <label>
                    <span>{{ __('f18.settings.min_amount_label') }}</span>
                    <input type="text" name="min_order_ils" dir="ltr" inputmode="decimal"
                        value="{{ old('min_order_ils', \App\Support\Money::fromAgorot($setting->min_order_agorot)) }}" required>
                    <small class="f15-error" data-ws-error="min_order_ils" style="color:#dc2626;" hidden></small>
                </label>

                <p class="f15-hint">{{ __('f18.minimum.basis_note') }}</p>

                <label>
                    <span>{{ __('promotional_offers.retail_perfume_limit_label') }}</span>
                    <input type="number" name="retail_perfume_limit" min="1" max="100" dir="ltr"
                        value="{{ old('retail_perfume_limit', ($storeSetting ?? \App\Models\StoreSetting::current())->effectiveRetailPerfumeLimit()) }}">
                    <small class="f15-error" data-ws-error="retail_perfume_limit" style="color:#dc2626;" hidden></small>
                </label>

                <label>
                    <span>{{ __('f16.staff.staff_password') }}</span>
                    <input type="password" name="staff_password" autocomplete="current-password" required>
                    <small class="f15-error" data-ws-error="staff_password" style="color:#dc2626;" hidden></small>
                </label>

                <button type="submit" class="f16-staff-btn-primary">{{ __('f18.settings.save_btn') }}</button>
            </form>
        </section>

        <section class="f16-staff-list-pane">
            <h2>{{ __('f18.settings.unpriced_title') }}</h2>
            @if ($unpricedVariants->isEmpty())
                <p class="f15-muted">{{ __('f18.settings.unpriced_empty') }}</p>
            @else
                <div class="f16-staff-table-wrap">
                    <table class="f16-staff-table">
                        <thead>
                            <tr>
                                <th>{{ __('catalog.products') }}</th>
                                <th>{{ __('catalog.sku') }}</th>
                                <th>{{ __('catalog.variant_label') }}</th>
                                <th>{{ __('f16.staff.col_actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($unpricedVariants as $variant)
                                <tr>
                                    <td>{{ $variant->product?->localized('name') ?? '—' }}</td>
                                    <td><bdi dir="ltr">{{ $variant->sku }}</bdi></td>
                                    <td>{{ $variant->localized('label') }}</td>
                                    <td>
                                        @if ($variant->product_id)
                                            <a class="f16-staff-btn-secondary" href="{{ route('admin.products.edit', $variant->product_id) }}">
                                                {{ __('f18.settings.edit_product') }}
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $unpricedVariants->links() }}
            @endif
        </section>
    </section>
</x-admin-layout>
