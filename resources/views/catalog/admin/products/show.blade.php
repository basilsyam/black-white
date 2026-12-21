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
        <section>
            <h3>{{ __('media.product_images') }}</h3>
            <form method="post" action="{{ route('admin.products.images.store', $product) }}" enctype="multipart/form-data">
                @csrf
                <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp" required>
                <select name="variant_id">
                    <option value="">—</option>
                    @foreach ($product->variants as $variant)
                        <option value="{{ $variant->id }}">{{ $variant->localized('label') }}</option>
                    @endforeach
                </select>
                <input name="alt_ar" placeholder="{{ __('ui.common.alt') }} (AR)">
                <input name="alt_en" placeholder="{{ __('ui.common.alt') }} (EN)">
                <input name="alt_he" placeholder="{{ __('ui.common.alt') }} (HE)">
                <button type="submit">{{ __('media.upload_images') }}</button>
            </form>

            <ul class="admin-media-grid" data-admin-media-order>
                @foreach ($product->images as $img)
                    <li draggable="true" data-image-id="{{ $img->id }}">
                        @if ($img->url('card'))
                            <div class="admin-media-preview" data-preview-theme="light">
                                <img src="{{ $img->url('card') }}" srcset="{{ $img->srcset() }}"
                                    sizes="(max-width: 640px) 50vw, 12rem"
                                    alt="{{ $img->localized('alt') ?? $product->localized('name') }}" width="100" height="100">
                            </div>
                            <div class="admin-media-preview" data-preview-theme="dark">
                                <img src="{{ $img->url('card') }}" srcset="{{ $img->srcset() }}"
                                    sizes="(max-width: 640px) 50vw, 12rem"
                                    alt="" width="100" height="100">
                            </div>
                        @endif
                        @if ($img->is_primary)
                            <span>[{{ __('media.primary') }}]</span>
                        @else
                            <form method="post" action="{{ route('admin.products.images.primary', [$product, $img]) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit">{{ __('media.set_primary') }}</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('admin.images.destroy', $img) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit">{{ __('media.delete') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <form method="post" action="{{ route('admin.products.images.reorder', $product) }}" data-admin-media-order-form>
                @csrf
                @method('PATCH')
                <div data-admin-media-order-inputs></div>
                <button type="submit">{{ __('media.save_order') }}</button>
            </form>
        </section>
    @endcan
</x-admin-layout>
