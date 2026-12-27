<x-admin-layout>
    <style>
        .products-index-filters { display: grid !important; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; align-items: end; }
        .products-index-filters > * { min-width: 0; width: 100%; }
        .products-index-table { max-width: 100%; overflow-x: auto; border-radius: 12px; }
        .products-index-table table { min-width: 650px; width: 100%; }
        .products-index-table th, .products-index-table td { padding: 14px; vertical-align: middle; }
        .products-index-table td:last-child { min-width: 180px; }
        .products-index-table td:last-child a, .products-index-table td:last-child button { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; margin-block: 4px; }
        @media(max-width: 480px) { .products-index-filters { grid-template-columns: 1fr; } }
    </style>
    <h2>{{ __('catalog.products') }}</h2>
    <p><a href="{{ route('admin.products.create') }}">{{ __('catalog.create') }}</a></p>

    <form class="products-index-filters" method="get" action="{{ route('admin.products.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}">
        <select name="type">
            <option value="">{{ __('catalog.product_type') }}</option>
            @foreach (\App\Models\Product::TYPES as $type)
                <option value="{{ $type }}" @selected(request('type') === $type)>{{ __("catalog.types.{$type}") }}</option>
            @endforeach
        </select>
        <select name="status">
            <option value="">{{ __('catalog.publication_status') }}</option>
            @foreach (\App\Models\Product::PUBLICATION_STATUSES as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ __("catalog.statuses.{$status}") }}</option>
            @endforeach
        </select>
        <select name="gender">
            <option value="">{{ __('f08.perfumes.gender_label') }}</option>
            @foreach (\App\Models\Product::PERFUME_GENDERS as $gender)
                <option value="{{ $gender }}" @selected(request('gender') === $gender)>{{ __("f08.perfumes.genders.{$gender}") }}</option>
            @endforeach
            <option value="uncategorized" @selected(request('gender') === 'uncategorized')>{{ __('f08.perfumes.uncategorized') }}</option>
        </select>
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <div class="products-index-table">
    <table>
        <thead>
            <tr>
                <th>{{ __('catalog.internal_code') }}</th>
                <th>{{ __('catalog.name_ar') }}</th>
                <th>{{ __('catalog.product_type') }}</th>
                <th>{{ __('catalog.brand') }}</th>
                <th>{{ __('catalog.publication_status') }}</th>
                <th>{{ __('catalog.variants') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($products as $product)
                <tr>
                    <td>{{ $product->internal_code }}</td>
                    <td>{{ $product->localized('name') }}</td>
                    <td>{{ __("catalog.types.{$product->product_type}") }}</td>
                    <td>{{ $product->brand?->localized('name') ?? '—' }}</td>
                    <td>{{ __("catalog.statuses.{$product->publication_status}") }}</td>
                    <td>{{ $product->variants->count() }}</td>
                    <td>
                        @if ($product->trashed())
                            @can('catalog.archive_restore')
                                <form method="post" action="{{ route('admin.products.restore', $product->id) }}">
                                    @csrf
                                    <button type="submit">{{ __('catalog.restore') }}</button>
                                </form>
                            @endcan
                        @else
                            <a href="{{ route('admin.products.show', $product) }}">{{ __('catalog.view') }}</a>
                            <a href="{{ route('admin.products.edit', $product) }}">{{ __('catalog.edit') }}</a>
                            @can('settings.manage_home_picks')
                                @php($isPicked = in_array($product->id, $pickedIds ?? [], true))
                                <form method="post" action="{{ route('admin.picks.membership', $product) }}" style="display:inline" data-picks-toggle-form>
                                    @csrf
                                    <input type="hidden" name="selected" value="{{ $isPicked ? '0' : '1' }}">
                                    <button type="submit" data-picks-toggle data-selected="{{ $isPicked ? '1' : '0' }}">{{ $isPicked ? __('f08.picks.remove_action') : __('f08.picks.add_action') }}</button>
                                </form>
                            @endcan
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    {{ $products->links() }}
</x-admin-layout>
