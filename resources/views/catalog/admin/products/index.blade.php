<x-admin-layout>
    <h2>{{ __('catalog.products') }}</h2>
    <p><a href="{{ route('admin.products.create') }}">{{ __('catalog.create') }}</a></p>

    <form method="get" action="{{ route('admin.products.index') }}">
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
                            @can('promotions.manage_discounts')
                                <a href="{{ route('admin.offers.create', ['product_id' => $product->id]) }}" data-quick-offer data-close="{{ __('f01.close') }}" data-error="{{ __('ui.common.error') }}">{{ __('f07.quick') }}</a>
                            @endcan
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

    {{ $products->links() }}
</x-admin-layout>
